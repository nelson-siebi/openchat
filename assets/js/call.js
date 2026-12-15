/**
 * OpenChat — Group Voice Calls (WebRTC Mesh Audio + Speaking Detection + Host Control)
 */
(function () {
    'use strict';

    const OC = (window.OC = window.OC || {});
    const { $, U, api, toast, icon } = OC;

    const ICE_SERVERS = [
        { urls: 'stun:stun.l.google.com:19302' },
        { urls: 'stun:stun1.l.google.com:19302' },
        { urls: 'stun:stun2.l.google.com:19302' }
    ];

    class VoiceCallManager {
        constructor(app) {
            this.app = app;
            this.active = false;
            this.minimized = false;
            this.muted = false;
            this.isHost = false;
            this.peerId = 'p_' + U.uid();
            this.room = null;
            this.localStream = null;
            this.peers = new Map();       // peerId -> { pc, audioEl, analyser, data, speaking, pendingIce }
            this.knownPeers = new Map();  // peerId -> username (for join/leave notifications)
            this.participants = [];
            this.lastSignalId = 0;
            this.pollTimer = null;
            this.clockTimer = null;
            this.vadRaf = null;
            this.startedAt = 0;
            this.audioCtx = null;
            this.localAnalyser = null;
            this.localSpeaking = false;

            this.bindUI();
        }

        bindUI() {
            const btnStart = $('#btnStartCall');
            const btnJoinBanner = $('#btnJoinCallBanner');
            const btnHangup = $('#btnCallHangup');
            const btnMute = $('#btnCallMute');
            const btnMin = $('#btnCallMinimize');
            const miniPill = $('#callMiniPill');

            if (btnStart) btnStart.addEventListener('click', () => this.join());
            if (btnJoinBanner) btnJoinBanner.addEventListener('click', () => this.join());
            if (btnHangup) btnHangup.addEventListener('click', () => this.leave(false));
            if (btnMute) btnMute.addEventListener('click', () => this.toggleMute());
            if (btnMin) btnMin.addEventListener('click', () => this.setMinimized(true));
            if (miniPill) miniPill.addEventListener('click', () => this.setMinimized(false));

            window.addEventListener('beforeunload', () => {
                if (this.active && this.room) {
                    const body = JSON.stringify({ action: 'leave', room_code: this.room, peer_id: this.peerId });
                    try { navigator.sendBeacon('api/call.php', new Blob([body], { type: 'application/json' })); } catch (e) { /* ignore */ }
                }
            });
        }

        updateBanner(count) {
            const banner = $('#callBanner');
            const text = $('#callBannerText');
            if (!banner) return;
            const prevVisible = !banner.hidden;
            if (count > 0 && !this.active) {
                if (text) text.textContent = count === 1 ? 'Appel vocal en cours · 1 participant' : `Appel vocal en cours · ${count} participants`;
                banner.hidden = false;
                if (!prevVisible && this.app.soundOn) OC.sound.incoming();
            } else {
                banner.hidden = true;
            }
        }

        async refreshBanner() {
            if (this.app.isHomeList || !this.app.room) return;
            try {
                const res = await api.call.status(this.app.room);
                if (res && res.success) this.updateBanner(res.active_count || 0);
            } catch (e) { /* ignore */ }
        }

        async join() {
            if (this.active) {
                this.setMinimized(false);
                return;
            }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                toast('Votre navigateur ne supporte pas les appels vocaux (HTTPS requis).', { type: 'err', duration: 4500 });
                return;
            }
            try {
                this.localStream = await navigator.mediaDevices.getUserMedia({
                    audio: { echoCancellation: true, noiseSuppression: true, autoGainControl: true },
                    video: false
                });
            } catch (err) {
                toast('Accès au microphone refusé. Autorisez le micro pour rejoindre l\'appel.', { type: 'err', duration: 4500 });
                return;
            }

            this.active = true;
            this.minimized = false;
            this.muted = false;
            this.isHost = false;
            this.room = this.app.room;
            this.lastSignalId = 0;
            this.startedAt = Date.now();
            this.knownPeers.clear();

            this.setupLocalAnalyser();
            this.showOverlay();
            this.updateBanner(0);

            try {
                const res = await api.call.join({
                    room_code: this.room,
                    peer_id: this.peerId,
                    username: this.app.username,
                    avatar_color: this.app.avatarColor,
                    avatar_url: this.app.avatarUrl || ''
                });
                const list = res.participants || [];
                list.forEach((p) => {
                    if (p.peer_id !== this.peerId) this.knownPeers.set(p.peer_id, p.username);
                });
                this.syncParticipants(list, true);
            } catch (e) {
                toast('Impossible de rejoindre l\'appel vocal.', { type: 'err' });
                this.leave(true);
                return;
            }

            this.startClock();
            this.startPolling();
            this.startVAD();
            if (this.app.soundOn) OC.sound.success();
        }

        async leave(endedByHost = false) {
            if (!this.active) return;
            const room = this.room;
            const wasHost = this.isHost;
            this.active = false;
            this.isHost = false;
            clearInterval(this.pollTimer);
            clearInterval(this.clockTimer);
            cancelAnimationFrame(this.vadRaf);
            this.pollTimer = null;
            this.clockTimer = null;

            this.peers.forEach((p) => {
                try { p.pc.close(); } catch (e) { /* ignore */ }
                if (p.audioEl) p.audioEl.remove();
            });
            this.peers.clear();
            this.knownPeers.clear();

            if (this.localStream) {
                this.localStream.getTracks().forEach((t) => t.stop());
                this.localStream = null;
            }
            if (this.audioCtx) {
                try { this.audioCtx.close(); } catch (e) { /* ignore */ }
                this.audioCtx = null;
            }

            $('#callOverlay').hidden = true;
            $('#callMiniPill').hidden = true;
            this.participants = [];

            if (room && !endedByHost) {
                api.call.leave(room, this.peerId).catch(() => {});
            }
            this.refreshBanner();
            if (this.app.soundOn) OC.sound.cancel();
            if (endedByHost) {
                toast('L\'appel a été terminé par l\'hôte', { duration: 4000 });
            } else if (wasHost) {
                toast('Appel terminé pour tous les participants');
            } else {
                toast('Vous avez quitté l\'appel');
            }
        }

        toggleMute() {
            if (!this.localStream) return;
            this.muted = !this.muted;
            this.localStream.getAudioTracks().forEach((t) => { t.enabled = !this.muted; });
            const btn = $('#btnCallMute');
            const ic = $('#iconCallMic');
            const lbl = $('#labelCallMic');
            if (btn) {
                btn.classList.toggle('is-muted', this.muted);
                btn.setAttribute('aria-pressed', this.muted ? 'true' : 'false');
            }
            if (ic) ic.innerHTML = `<use href="#${this.muted ? 'i-mic-off' : 'i-mic'}"/>`;
            if (lbl) lbl.textContent = this.muted ? 'Muet' : 'Micro';
            this.renderGrid();
        }

        setMinimized(min) {
            this.minimized = !!min;
            $('#callOverlay').hidden = this.minimized;
            $('#callMiniPill').hidden = !this.minimized;
        }

        showOverlay() {
            $('#callRoomName').textContent = this.app.roomTitle || 'Appel vocal';
            $('#callOverlay').hidden = false;
            $('#callMiniPill').hidden = true;
            const btn = $('#btnCallMute');
            if (btn) btn.classList.remove('is-muted');
            const ic = $('#iconCallMic');
            if (ic) ic.innerHTML = '<use href="#i-mic"/>';
            const lbl = $('#labelCallMic');
            if (lbl) lbl.textContent = 'Micro';
            this.renderGrid();
        }

        startClock() {
            const tick = () => {
                const sec = Math.floor((Date.now() - this.startedAt) / 1000);
                const t = U.duration(sec);
                const n = Math.max(1, this.participants.length);
                const el = $('#callTimer');
                const mini = $('#callMiniText');
                if (el) el.textContent = n > 1 ? `${t} · ${n} connectés` : `${t} · En attente de participants…`;
                if (mini) mini.textContent = `Appel · ${t}`;
            };
            tick();
            this.clockTimer = setInterval(tick, 1000);
        }

        startPolling() {
            const run = async () => {
                if (!this.active) return;
                try {
                    const res = await api.call.poll(this.room, this.peerId, this.lastSignalId, this.muted);
                    if (!this.active) return;
                    if (res.call_ended) {
                        this.leave(true);
                        return;
                    }
                    if (res.last_signal_id) this.lastSignalId = Math.max(this.lastSignalId, Number(res.last_signal_id));
                    this.syncParticipants(res.participants || [], false);
                    for (const sig of (res.signals || [])) {
                        await this.handleSignal(sig);
                    }
                } catch (e) { /* transient network error */ }
            };
            this.pollTimer = setInterval(run, 1000);
            run();
        }

        syncParticipants(list, isInitial = false) {
            this.participants = list;
            const activeMap = new Map(list.map((p) => [p.peer_id, p]));

            // Check if I am the host
            const me = activeMap.get(this.peerId);
            this.isHost = !!(me && Number(me.is_host) === 1);
            const hangupSpan = $('#btnCallHangup span');
            if (hangupSpan) hangupSpan.textContent = this.isHost ? 'Terminer' : 'Quitter';

            // Notify for participants who left
            if (!isInitial) {
                this.knownPeers.forEach((name, id) => {
                    if (!activeMap.has(id)) {
                        this.knownPeers.delete(id);
                        if (this.app.soundOn) OC.sound.cancel();
                        toast(`${name} a quitté l'appel`, { duration: 3000 });
                    }
                });
            }

            // Close peers who left
            this.peers.forEach((p, id) => {
                if (!activeMap.has(id)) {
                    try { p.pc.close(); } catch (e) { /* ignore */ }
                    if (p.audioEl) p.audioEl.remove();
                    this.peers.delete(id);
                }
            });

            // Notify for newly joined participants & establish WebRTC mesh
            list.forEach((p) => {
                if (p.peer_id === this.peerId) return;
                if (!this.knownPeers.has(p.peer_id)) {
                    this.knownPeers.set(p.peer_id, p.username);
                    if (!isInitial) {
                        if (this.app.soundOn) OC.sound.incoming();
                        toast(`${p.username} a rejoint l'appel`, { type: 'ok', duration: 3500 });
                    }
                }
                if (!this.peers.has(p.peer_id)) {
                    const shouldOffer = this.peerId < p.peer_id;
                    this.createPeer(p.peer_id, shouldOffer);
                }
            });

            const countEl = $('#callParticipantCount');
            if (countEl) countEl.textContent = String(Math.max(1, list.length));
            this.renderGrid();
        }

        async createPeer(remoteId, initiator) {
            const pc = new RTCPeerConnection({ iceServers: ICE_SERVERS });
            const entry = { pc, audioEl: null, analyser: null, data: null, speaking: false, pendingIce: [] };
            this.peers.set(remoteId, entry);

            if (this.localStream) {
                this.localStream.getTracks().forEach((track) => pc.addTrack(track, this.localStream));
            }

            pc.onicecandidate = (e) => {
                if (e.candidate && this.active) {
                    api.call.signal(this.room, this.peerId, remoteId, 'ice', e.candidate).catch(() => {});
                }
            };

            pc.ontrack = (e) => {
                const stream = e.streams && e.streams[0];
                if (!stream) return;
                if (!entry.audioEl) {
                    const audio = document.createElement('audio');
                    audio.autoplay = true;
                    audio.playsInline = true;
                    audio.srcObject = stream;
                    const sink = $('#callAudioSink');
                    if (sink) sink.appendChild(audio);
                    entry.audioEl = audio;
                    audio.play().catch(() => {});
                }
                this.attachRemoteAnalyser(entry, stream);
            };

            pc.onconnectionstatechange = () => {
                if (pc.connectionState === 'failed' || pc.connectionState === 'closed') {
                    if (entry.audioEl) entry.audioEl.remove();
                    this.peers.delete(remoteId);
                }
            };

            if (initiator) {
                try {
                    const offer = await pc.createOffer();
                    await pc.setLocalDescription(offer);
                    await api.call.signal(this.room, this.peerId, remoteId, 'offer', offer);
                } catch (e) { /* ignore */ }
            }
            return entry;
        }

        async flushPendingIce(entry) {
            if (!entry || !entry.pendingIce.length || !entry.pc.remoteDescription) return;
            const list = entry.pendingIce.splice(0);
            for (const cand of list) {
                try { await entry.pc.addIceCandidate(new RTCIceCandidate(cand)); } catch (e) { /* ignore */ }
            }
        }

        async handleSignal(sig) {
            const from = sig.from_peer;
            if (!from || from === this.peerId) return;
            let payload = null;
            try { payload = typeof sig.payload === 'string' ? JSON.parse(sig.payload) : sig.payload; } catch (e) { return; }

            let entry = this.peers.get(from);
            if (!entry && (sig.type === 'offer' || sig.type === 'ice')) {
                entry = await this.createPeer(from, false);
            }
            if (!entry) return;

            try {
                if (sig.type === 'offer') {
                    await entry.pc.setRemoteDescription(new RTCSessionDescription(payload));
                    await this.flushPendingIce(entry);
                    const answer = await entry.pc.createAnswer();
                    await entry.pc.setLocalDescription(answer);
                    await api.call.signal(this.room, this.peerId, from, 'answer', answer);
                } else if (sig.type === 'answer') {
                    if (entry.pc.signalingState === 'have-local-offer') {
                        await entry.pc.setRemoteDescription(new RTCSessionDescription(payload));
                        await this.flushPendingIce(entry);
                    }
                } else if (sig.type === 'ice') {
                    if (entry.pc.remoteDescription) {
                        await entry.pc.addIceCandidate(new RTCIceCandidate(payload));
                    } else {
                        entry.pendingIce.push(payload);
                    }
                }
            } catch (e) { /* ignore out-of-order signaling */ }
        }

        setupLocalAnalyser() {
            try {
                const AC = window.AudioContext || window.webkitAudioContext;
                if (!AC) return;
                this.audioCtx = new AC();
                const src = this.audioCtx.createMediaStreamSource(this.localStream);
                const an = this.audioCtx.createAnalyser();
                an.fftSize = 256;
                src.connect(an);
                this.localAnalyser = { an, data: new Uint8Array(an.frequencyBinCount) };
            } catch (e) { /* ignore */ }
        }

        attachRemoteAnalyser(entry, stream) {
            try {
                if (!this.audioCtx) return;
                const src = this.audioCtx.createMediaStreamSource(stream);
                const an = this.audioCtx.createAnalyser();
                an.fftSize = 256;
                src.connect(an);
                entry.analyser = an;
                entry.data = new Uint8Array(an.frequencyBinCount);
            } catch (e) { /* ignore */ }
        }

        startVAD() {
            const levelOf = (an, buf) => {
                if (!an || !buf) return 0;
                an.getByteTimeDomainData(buf);
                let sum = 0;
                for (let i = 0; i < buf.length; i++) {
                    const v = (buf[i] - 128) / 128;
                    sum += v * v;
                }
                return Math.sqrt(sum / buf.length);
            };
            const loop = () => {
                if (!this.active) return;
                const localSpk = !this.muted && this.localAnalyser && levelOf(this.localAnalyser.an, this.localAnalyser.data) > 0.035;
                if (localSpk !== this.localSpeaking) {
                    this.localSpeaking = localSpk;
                    const tile = $(`.call-tile[data-peer="${this.peerId}"]`);
                    if (tile) tile.classList.toggle('is-speaking', localSpk);
                }
                this.peers.forEach((entry, id) => {
                    const spk = entry.analyser && levelOf(entry.analyser, entry.data) > 0.035;
                    if (spk !== entry.speaking) {
                        entry.speaking = spk;
                        const tile = $(`.call-tile[data-peer="${id}"]`);
                        if (tile) tile.classList.toggle('is-speaking', spk);
                    }
                });
                this.vadRaf = requestAnimationFrame(loop);
            };
            this.vadRaf = requestAnimationFrame(loop);
        }

        renderGrid() {
            const grid = $('#callGrid');
            if (!grid) return;
            const list = this.participants.length ? this.participants : [{
                peer_id: this.peerId,
                username: this.app.username,
                avatar_color: this.app.avatarColor,
                avatar_url: this.app.avatarUrl || '',
                muted: this.muted ? 1 : 0,
                is_host: this.isHost ? 1 : 0
            }];
            grid.innerHTML = list.map((p) => {
                const isMe = p.peer_id === this.peerId;
                const muted = isMe ? this.muted : Number(p.muted) === 1;
                const host = Number(p.is_host) === 1;
                const spk = isMe ? this.localSpeaking : (this.peers.get(p.peer_id)?.speaking || false);
                const avHtml = p.avatar_url
                    ? `<img src="${U.esc(p.avatar_url)}" alt="" class="avatar-img">`
                    : U.esc(U.initials(p.username));
                return `
                    <div class="call-tile ${spk ? 'is-speaking' : ''}" data-peer="${U.esc(p.peer_id)}">
                        <span class="avatar call-tile-avatar" style="--c:${U.esc(p.avatar_color || '#10b981')}">${avHtml}</span>
                        <span class="call-tile-name">${U.esc(p.username)}${isMe ? ' (Vous)' : ''}</span>
                        ${host ? '<span class="call-host-badge">Hôte</span>' : ''}
                        ${muted ? `<span class="call-tile-muted" title="Micro coupé">${icon('mic-off', 'ic-xs')}</span>` : ''}
                    </div>
                `;
            }).join('');
        }
    }

    OC.VoiceCallManager = VoiceCallManager;
})();
