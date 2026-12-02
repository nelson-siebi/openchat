<?php
/**
 * OpenChat - Tableau de bord Administrateur (Nelson Pro)
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/Database.php';

$authUser = Database::getAuthUser();
$isNelsonAdmin = Database::isNelsonAdmin($authUser);
$e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="fr" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>Administration — OpenChat</title>
    <link rel="icon" type="image/svg+xml" href="assets/icons/icon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
    <script>
        (function () {
            try {
                var pref = localStorage.getItem('openchat_theme') || 'auto';
                var dark = pref === 'dark' || (pref === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
            } catch (e) {}
        })();
    </script>
    <style>
        :root {
            --font: 'Plus Jakarta Sans', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            --brand: #10b981;
            --brand-600: #059669;
            --brand-soft: rgba(16, 185, 129, 0.14);
            --amber: #f59e0b;
            --amber-soft: rgba(245, 158, 11, 0.14);
            --blue: #38bdf8;
            --blue-soft: rgba(56, 189, 248, 0.14);
            --danger: #ef4444;
            --danger-soft: rgba(239, 68, 68, 0.14);
            --r: 14px;
            --r-lg: 18px;
        }
        [data-theme="dark"] {
            --bg: #0b1014;
            --bg-elev: #121b21;
            --bg-elev-2: #19242c;
            --text: #eef3f6;
            --text-2: #9fb0bc;
            --text-3: #6c7f8e;
            --border: rgba(255, 255, 255, 0.08);
            --border-strong: rgba(255, 255, 255, 0.16);
            --shadow: 0 12px 32px -12px rgba(0, 0, 0, 0.55);
        }
        [data-theme="light"] {
            --bg: #f4f6f8;
            --bg-elev: #ffffff;
            --bg-elev-2: #eef2f5;
            --text: #0f1a20;
            --text-2: #4b5c69;
            --text-3: #768896;
            --border: rgba(15, 26, 32, 0.09);
            --border-strong: rgba(15, 26, 32, 0.18);
            --shadow: 0 12px 28px -12px rgba(15, 26, 32, 0.14);
        }
        *, *::before, *::after { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: var(--font);
            background: var(--bg);
            color: var(--text);
            min-height: 100vh;
            -webkit-font-smoothing: antialiased;
        }
        a { color: inherit; text-decoration: none; }
        button { font: inherit; cursor: pointer; border: 0; background: none; color: inherit; }
        input { font: inherit; color: inherit; }

        /* Topbar */
        .topbar {
            position: sticky;
            top: 0;
            z-index: 30;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 20px;
            background: color-mix(in srgb, var(--bg-elev) 88%, transparent);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border-bottom: 1px solid var(--border);
        }
        .brand {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }
        .brand img { width: 32px; height: 32px; border-radius: 10px; }
        .brand-title { font-weight: 800; font-size: 17px; letter-spacing: -0.02em; }
        .admin-pill {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--brand);
            background: var(--brand-soft);
            padding: 3px 9px;
            border-radius: 999px;
        }
        .topbar-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            height: 38px;
            padding: 0 14px;
            border-radius: 11px;
            font-size: 13.5px;
            font-weight: 650;
            transition: background 0.15s, transform 0.12s, border-color 0.15s;
            white-space: nowrap;
        }
        .btn:active { transform: scale(0.97); }
        .btn-primary { background: var(--brand); color: #fff; }
        .btn-primary:hover { background: var(--brand-600); }
        .btn-soft { background: var(--bg-elev-2); color: var(--text); border: 1px solid var(--border); }
        .btn-soft:hover { border-color: var(--border-strong); }
        .btn-danger { background: var(--danger-soft); color: var(--danger); }
        .btn-danger:hover { background: rgba(239, 68, 68, 0.24); }
        .btn-xs { height: 30px; padding: 0 10px; font-size: 12px; border-radius: 8px; }

        /* Main container */
        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 24px 18px 64px;
            display: flex;
            flex-direction: column;
            gap: 22px;
        }

        /* KPI Grid */
        .kpi-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 14px;
        }
        .kpi-card {
            background: var(--bg-elev);
            border: 1px solid var(--border);
            border-radius: var(--r-lg);
            padding: 18px;
            display: flex;
            flex-direction: column;
            gap: 6px;
            box-shadow: var(--shadow);
        }
        .kpi-label {
            font-size: 12px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-3);
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .kpi-val {
            font-size: 30px;
            font-weight: 800;
            letter-spacing: -0.03em;
            font-variant-numeric: tabular-nums;
            line-height: 1.1;
        }
        .kpi-sub { font-size: 12.5px; color: var(--text-2); }
        .dot-live {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--brand);
            box-shadow: 0 0 0 4px var(--brand-soft);
            display: inline-block;
        }

        /* Tabs */
        .tabs-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .tabs {
            display: inline-flex;
            gap: 4px;
            padding: 4px;
            border-radius: 14px;
            background: var(--bg-elev);
            border: 1px solid var(--border);
            overflow-x: auto;
            max-width: 100%;
        }
        .tab-btn {
            padding: 8px 14px;
            border-radius: 10px;
            font-size: 13.5px;
            font-weight: 650;
            color: var(--text-2);
            transition: background 0.15s, color 0.15s;
            white-space: nowrap;
        }
        .tab-btn.active {
            background: var(--brand);
            color: #fff;
        }
        .tab-btn:not(.active):hover { color: var(--text); background: var(--bg-elev-2); }

        /* Panels & Cards */
        .panel { display: none; flex-direction: column; gap: 18px; }
        .panel.active { display: flex; }
        .grid-2 { display: grid; grid-template-columns: 360px 1fr; gap: 18px; align-items: start; }
        .card {
            background: var(--bg-elev);
            border: 1px solid var(--border);
            border-radius: var(--r-lg);
            overflow: hidden;
            box-shadow: var(--shadow);
        }
        .card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 15px 18px;
            border-bottom: 1px solid var(--border);
            flex-wrap: wrap;
        }
        .card-title { margin: 0; font-size: 15.5px; font-weight: 750; }
        .card-body { padding: 16px 18px; }

        /* Search / Filters */
        .input {
            height: 38px;
            padding: 0 13px;
            border-radius: 10px;
            background: var(--bg-elev-2);
            border: 1px solid var(--border);
            font-size: 13.5px;
            outline: none;
            min-width: 220px;
        }
        .input:focus { border-color: var(--brand); }

        /* Table */
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
        th {
            text-align: left;
            padding: 11px 14px;
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--text-3);
            border-bottom: 1px solid var(--border);
            white-space: nowrap;
        }
        td {
            padding: 12px 14px;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
        }
        tr:last-child td { border-bottom: 0; }
        tr:hover td { background: color-mix(in srgb, var(--bg-elev-2) 55%, transparent); }

        .user-cell { display: flex; align-items: center; gap: 10px; }
        .avatar {
            width: 34px;
            height: 34px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            color: #fff;
            font-weight: 750;
            font-size: 12.5px;
            flex: none;
            text-transform: uppercase;
        }
        .badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 11.5px;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 999px;
            white-space: nowrap;
        }
        .badge-green { background: var(--brand-soft); color: var(--brand); }
        .badge-amber { background: var(--amber-soft); color: var(--amber); }
        .badge-blue { background: var(--blue-soft); color: var(--blue); }
        .badge-muted { background: var(--bg-elev-2); color: var(--text-2); }

        /* Feed list */
        .feed-list { display: flex; flex-direction: column; }
        .feed-item {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding: 12px 16px;
            border-bottom: 1px solid var(--border);
        }
        .feed-item:last-child { border-bottom: 0; }
        .feed-meta { font-size: 12px; color: var(--text-3); display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
        .feed-text { font-size: 13.5px; color: var(--text); margin-top: 4px; word-break: break-word; line-height: 1.4; }
        .muted { color: var(--text-3); }
        .empty { padding: 28px 16px; text-align: center; color: var(--text-3); font-size: 13.5px; }

        /* Security form */
        .switch-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            padding: 14px 16px;
            border-radius: 14px;
            background: var(--bg-elev-2);
            border: 1px solid var(--border);
        }
        .switch {
            width: 44px;
            height: 24px;
            appearance: none;
            background: var(--text-3);
            border-radius: 999px;
            position: relative;
            cursor: pointer;
            transition: background 0.2s;
            flex: none;
        }
        .switch::after {
            content: '';
            position: absolute;
            top: 3px;
            left: 3px;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: #fff;
            transition: transform 0.2s;
        }
        .switch:checked { background: var(--brand); }
        .switch:checked::after { transform: translateX(20px); }

        /* Auth gate */
        .gate-wrap {
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 20px;
        }
        .gate-card {
            width: min(420px, 100%);
            background: var(--bg-elev);
            border: 1px solid var(--border);
            border-radius: 22px;
            padding: 28px 24px;
            box-shadow: var(--shadow);
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        .gate-card h1 { margin: 0; font-size: 21px; font-weight: 800; }
        .gate-card p { margin: 0; font-size: 14px; color: var(--text-2); line-height: 1.5; }
        .field { display: flex; flex-direction: column; gap: 6px; }
        .field label { font-size: 12.5px; font-weight: 700; color: var(--text-2); }
        .err-box {
            padding: 10px 12px;
            border-radius: 10px;
            background: var(--danger-soft);
            color: var(--danger);
            font-size: 13px;
            font-weight: 600;
            display: none;
        }

        /* Toast */
        .toast {
            position: fixed;
            bottom: 20px;
            right: 20px;
            z-index: 99;
            padding: 11px 16px;
            border-radius: 12px;
            background: var(--bg-elev);
            border: 1px solid var(--brand);
            color: var(--text);
            font-size: 13.5px;
            font-weight: 600;
            box-shadow: var(--shadow);
            opacity: 0;
            transform: translateY(10px);
            pointer-events: none;
            transition: opacity 0.2s, transform 0.2s;
        }
        .toast.show { opacity: 1; transform: none; }

        @media (max-width: 960px) {
            .kpi-grid { grid-template-columns: repeat(2, 1fr); }
            .grid-2 { grid-template-columns: 1fr; }
        }
        @media (max-width: 560px) {
            .kpi-grid { grid-template-columns: 1fr 1fr; gap: 10px; }
            .kpi-val { font-size: 24px; }
            .topbar { padding: 10px 14px; }
            .container { padding: 16px 12px 48px; }
            .input { min-width: 0; width: 100%; }
        }
    </style>
</head>
<body>

<?php if (!$isNelsonAdmin): ?>
<div class="gate-wrap">
    <div class="gate-card">
        <div style="display:flex; align-items:center; gap:10px;">
            <img src="assets/icons/icon.svg" alt="OpenChat" width="38" height="38" style="border-radius:11px;">
            <div>
                <div class="admin-pill">Espace Administrateur</div>
                <h1 style="margin-top:4px;">OpenChat Admin</h1>
            </div>
        </div>
        <?php if ($authUser): ?>
            <p>Connecté en tant que <strong><?= $e((string)$authUser['username']) ?></strong>. Cette page est réservée exclusivement à l'administrateur <strong>Nelson Pro</strong>.</p>
            <a href="index.php" class="btn btn-primary">Retour au chat</a>
        <?php else: ?>
            <p>Connectez-vous avec votre compte administrateur <strong>Nelson Pro</strong> pour accéder au tableau de bord.</p>
            <form id="adminLoginForm" style="display:flex; flex-direction:column; gap:12px;">
                <div class="field">
                    <label for="adminUser">Nom d'utilisateur</label>
                    <input type="text" id="adminUser" class="input" placeholder="nelson pro" required autocomplete="username">
                </div>
                <div class="field">
                    <label for="adminPass">Mot de passe</label>
                    <input type="password" id="adminPass" class="input" placeholder="••••••••" required autocomplete="current-password">
                </div>
                <div class="err-box" id="adminLoginErr"></div>
                <button type="submit" class="btn btn-primary" id="btnAdminLogin">Se connecter</button>
                <a href="index.php" class="btn btn-soft">Retour au chat</a>
            </form>
            <script>
                document.getElementById('adminLoginForm').addEventListener('submit', async function (e) {
                    e.preventDefault();
                    var err = document.getElementById('adminLoginErr');
                    var btn = document.getElementById('btnAdminLogin');
                    err.style.display = 'none';
                    btn.disabled = true;
                    btn.textContent = 'Connexion…';
                    try {
                        var res = await fetch('api/auth.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({
                                action: 'login',
                                username: document.getElementById('adminUser').value.trim(),
                                password: document.getElementById('adminPass').value
                            })
                        });
                        var data = await res.json();
                        if (!res.ok || !data.success) throw new Error(data.error || 'Identifiants incorrects');
                        location.reload();
                    } catch (ex) {
                        err.textContent = ex.message || 'Erreur de connexion';
                        err.style.display = 'block';
                        btn.disabled = false;
                        btn.textContent = 'Se connecter';
                    }
                });
            </script>
        <?php endif; ?>
    </div>
</div>
<?php else: ?>

<header class="topbar">
    <div class="brand">
        <img src="assets/icons/icon.svg" alt="OpenChat">
        <span class="brand-title">OpenChat</span>
        <span class="admin-pill">Admin · <?= $e((string)$authUser['username']) ?></span>
    </div>
    <div class="topbar-actions">
        <button type="button" class="btn btn-soft" id="btnRefresh">↻ Actualiser</button>
        <button type="button" class="btn btn-soft" id="btnPurgeNow" title="Vider les salons invités sans compte de plus de 24h">🧹 Nettoyage 24h</button>
        <a href="index.php" class="btn btn-primary">← Retour au chat</a>
    </div>
</header>

<main class="container">
    <!-- KPIs -->
    <section class="kpi-grid">
        <div class="kpi-card">
            <div class="kpi-label"><span>En ligne maintenant</span><span class="dot-live"></span></div>
            <div class="kpi-val" id="kpiOnline">—</div>
            <div class="kpi-sub">Actifs sur les 5 dernières min</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><span>Membres inscrits</span></div>
            <div class="kpi-val" id="kpiUsers">—</div>
            <div class="kpi-sub" id="kpiUsersSub">+0 sur les dernières 24h</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><span>Salons actifs</span></div>
            <div class="kpi-val" id="kpiRooms">—</div>
            <div class="kpi-sub" id="kpiRoomsSub">0 permanents · 0 éphémères</div>
        </div>
        <div class="kpi-card">
            <div class="kpi-label"><span>Messages</span></div>
            <div class="kpi-val" id="kpiMessages">—</div>
            <div class="kpi-sub" id="kpiMessagesSub">0 ces 24h · 0 médias</div>
        </div>
    </section>

    <!-- Tabs -->
    <div class="tabs-bar">
        <nav class="tabs" role="tablist">
            <button type="button" class="tab-btn active" data-tab="live">Activité en direct</button>
            <button type="button" class="tab-btn" data-tab="members">Membres inscrits</button>
            <button type="button" class="tab-btn" data-tab="rooms">Salons & Rétention</button>
            <button type="button" class="tab-btn" data-tab="security">Sécurité & Système</button>
        </nav>
        <span class="muted" style="font-size:12.5px;" id="lastUpdated">Chargement…</span>
    </div>

    <!-- TAB 1: LIVE ACTIVITY -->
    <section class="panel active" data-panel="live">
        <div class="grid-2">
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">Utilisateurs en ligne</h2>
                    <span class="badge badge-green" id="badgeOnlineCount">0</span>
                </div>
                <div class="feed-list" id="onlineList">
                    <div class="empty">Chargement…</div>
                </div>
            </div>

            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">Derniers messages sur la plateforme</h2>
                    <span class="badge badge-muted" id="badgeMsgCount">0</span>
                </div>
                <div class="feed-list" id="recentMsgList">
                    <div class="empty">Chargement…</div>
                </div>
            </div>
        </div>
    </section>

    <!-- TAB 2: MEMBERS -->
    <section class="panel" data-panel="members">
        <div class="card">
            <div class="card-head">
                <h2 class="card-title">Comptes membres inscrits</h2>
                <input type="search" class="input" id="memberSearch" placeholder="Rechercher un membre ou email…">
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Membre</th>
                            <th>Statut</th>
                            <th>Messages</th>
                            <th>Inscription</th>
                            <th>Dernière connexion</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="membersTableBody">
                        <tr><td colspan="6" class="empty">Chargement…</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- TAB 3: ROOMS -->
    <section class="panel" data-panel="rooms">
        <div class="card">
            <div class="card-head">
                <h2 class="card-title">Tous les salons & politique de rétention</h2>
                <div style="display:flex; gap:6px; flex-wrap:wrap;" id="roomFilterBtns">
                    <button type="button" class="btn btn-xs btn-primary" data-filter="all">Tous</button>
                    <button type="button" class="btn btn-xs btn-soft" data-filter="protected">Permanents</button>
                    <button type="button" class="btn btn-xs btn-soft" data-filter="ephemeral">Invités 24h</button>
                    <button type="button" class="btn btn-xs btn-soft" data-filter="dm">Privés (DM)</button>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Salon</th>
                            <th>Rétention</th>
                            <th>En ligne</th>
                            <th>Messages</th>
                            <th>Dernière activité</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="roomsTableBody">
                        <tr><td colspan="6" class="empty">Chargement…</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <!-- TAB 4: SECURITY & SYSTEM -->
    <section class="panel" data-panel="security">
        <div class="grid-2" style="grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));">
            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">Accès au Salon Public</h2>
                </div>
                <div class="card-body" style="display:flex; flex-direction:column; gap:14px;">
                    <label class="switch-row">
                        <div>
                            <div style="font-weight:700; font-size:14px;">Protéger le salon public par code</div>
                            <div class="muted" style="font-size:12.5px; margin-top:2px;">Les membres inscrits et Nelson Pro entrent toujours sans code.</div>
                        </div>
                        <input type="checkbox" class="switch" id="secProtectionToggle">
                    </label>
                    <form id="secForm" style="display:flex; flex-direction:column; gap:10px;">
                        <div class="field">
                            <label for="secCodeInput">Code d'accès du salon public</label>
                            <input type="text" id="secCodeInput" class="input" minlength="3" placeholder="openchat2026" required>
                        </div>
                        <button type="submit" class="btn btn-primary" style="width:fit-content;">Enregistrer la sécurité</button>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-head">
                    <h2 class="card-title">Politique de rétention & Stockage</h2>
                </div>
                <div class="card-body" style="display:flex; flex-direction:column; gap:12px; font-size:13.5px; line-height:1.55; color:var(--text-2);">
                    <div><strong style="color:var(--text);">Salon Public (#public) :</strong> Conservé de manière permanente.</div>
                    <div><strong style="color:var(--text);">Salons avec membre inscrit / DMs :</strong> Conservés de manière permanente.</div>
                    <div><strong style="color:var(--text);">Salons invités sans compte :</strong> Vidés automatiquement après <strong style="color:var(--amber);" id="sysRetention">24 h</strong>.</div>
                    <div style="padding-top:8px; border-top:1px solid var(--border); display:flex; justify-content:space-between; align-items:center;">
                        <span>Taille base SQLite : <strong style="color:var(--text);" id="sysDbSize">—</strong></span>
                        <button type="button" class="btn btn-soft btn-xs" id="btnPurgeNow2">Purger maintenant</button>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<div class="toast" id="toast"></div>

<script>
(function () {
    'use strict';
    let currentFilter = 'all';
    let currentSearch = '';
    let toastTimer = null;

    const $ = (s) => document.querySelector(s);
    const $$ = (s) => Array.from(document.querySelectorAll(s));
    const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

    function showToast(msg) {
        const t = $('#toast');
        t.textContent = msg;
        t.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(() => t.classList.remove('show'), 3200);
    }

    function fmtBytes(n) {
        if (!n) return '0 o';
        const u = ['o', 'Ko', 'Mo', 'Go'];
        let i = 0;
        while (n >= 1024 && i < u.length - 1) { n /= 1024; i++; }
        return (i ? n.toFixed(1) : n) + ' ' + u[i];
    }

    function fmtTime(ts) {
        if (!ts) return '—';
        const d = new Date(ts.replace(' ', 'T') + 'Z');
        if (isNaN(d.getTime())) return ts;
        return d.toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' });
    }

    function initials(name) {
        const s = String(name || '?').trim();
        return s.slice(0, 2).toUpperCase();
    }

    async function apiGet(params) {
        const qs = new URLSearchParams(params).toString();
        const res = await fetch('api/admin.php?' + qs, { cache: 'no-store' });
        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.error || 'Erreur serveur');
        return data;
    }

    async function apiPost(payload) {
        const res = await fetch('api/admin.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.error || 'Erreur serveur');
        return data;
    }

    async function loadDashboard() {
        try {
            const d = await apiGet({ action: 'dashboard', q: currentSearch, filter: currentFilter });
            renderStats(d.stats);
            renderOnline(d.online);
            renderRecentMessages(d.recent_messages);
            renderUsers(d.users);
            renderRooms(d.rooms);
            $('#lastUpdated').textContent = 'Mis à jour à ' + new Date().toLocaleTimeString('fr-FR');
        } catch (e) {
            showToast(e.message || 'Impossible de charger les données');
        }
    }

    function renderStats(s) {
        $('#kpiOnline').textContent = s.online_now;
        $('#kpiUsers').textContent = s.total_users;
        $('#kpiUsersSub').textContent = `+${s.users_24h} sur les dernières 24h`;
        $('#kpiRooms').textContent = s.total_rooms;
        $('#kpiRoomsSub').textContent = `${s.protected_rooms} permanents · ${s.ephemeral_rooms} invités 24h`;
        $('#kpiMessages').textContent = s.total_messages;
        $('#kpiMessagesSub').textContent = `${s.messages_24h} ces 24h · ${s.media_messages} médias`;
        $('#secProtectionToggle').checked = !!s.public_protection_enabled;
        $('#secCodeInput').value = s.public_access_code || '';
        $('#sysRetention').textContent = (s.retention_hours || 24) + ' h';
        $('#sysDbSize').textContent = fmtBytes(s.db_size_bytes);
    }

    function renderOnline(list) {
        $('#badgeOnlineCount').textContent = list.length;
        const box = $('#onlineList');
        if (!list.length) {
            box.innerHTML = '<div class="empty">Aucun utilisateur actif dans les 5 dernières minutes.</div>';
            return;
        }
        box.innerHTML = list.map((u) => `
            <div class="feed-item">
                <div class="user-cell">
                    <span class="avatar" style="background:${esc(u.avatar_color || '#10b981')}">${esc(initials(u.username))}</span>
                    <div>
                        <div style="font-weight:700; font-size:13.5px;">
                            ${esc(u.username)}
                            ${u.is_admin ? '<span class="badge badge-amber" style="margin-left:4px;">Admin</span>' : (u.user_id ? '<span class="badge badge-green" style="margin-left:4px;">Membre</span>' : '<span class="badge badge-muted" style="margin-left:4px;">Invité</span>')}
                        </div>
                        <div class="feed-meta">
                            Dans <a href="index.php?code=${encodeURIComponent(u.room_code)}" target="_blank" style="color:var(--brand); font-weight:600;">#${esc(u.room_code)}</a>
                            · il y a ${Math.max(0, Number(u.seconds_ago || 0))}s
                        </div>
                    </div>
                </div>
            </div>
        `).join('');
    }

    function renderRecentMessages(list) {
        $('#badgeMsgCount').textContent = list.length;
        const box = $('#recentMsgList');
        if (!list.length) {
            box.innerHTML = '<div class="empty">Aucun message récent.</div>';
            return;
        }
        box.innerHTML = list.map((m) => {
            const preview = m.type === 'text' ? m.content : `[${m.type.toUpperCase()}] ${m.file_name || m.content || ''}`;
            return `
                <div class="feed-item">
                    <div style="min-width:0; flex:1;">
                        <div class="feed-meta">
                            <strong style="color:var(--text);">${esc(m.sender)}</strong>
                            ${m.sender_user_id ? '<span class="badge badge-green">Compte</span>' : '<span class="badge badge-muted">Invité</span>'}
                            <span>dans</span>
                            <a href="index.php?code=${encodeURIComponent(m.room_code)}" target="_blank" style="color:var(--brand); font-weight:650;">#${esc(m.room_code)}</a>
                            <span>· ${esc(fmtTime(m.created_at))}</span>
                        </div>
                        <div class="feed-text">${esc(preview.slice(0, 220))}</div>
                    </div>
                    <button type="button" class="btn btn-danger btn-xs" data-del-msg="${m.id}" title="Supprimer ce message">Suppr.</button>
                </div>
            `;
        }).join('');
    }

    function renderUsers(list) {
        const body = $('#membersTableBody');
        if (!list.length) {
            body.innerHTML = '<tr><td colspan="6" class="empty">Aucun membre trouvé.</td></tr>';
            return;
        }
        body.innerHTML = list.map((u) => `
            <tr>
                <td>
                    <div class="user-cell">
                        <span class="avatar" style="background:${esc(u.avatar_color || '#10b981')}">${esc(initials(u.username))}</span>
                        <div>
                            <div style="font-weight:700;">${esc(u.username)} ${Number(u.is_admin) ? '<span class="badge badge-amber">Admin</span>' : ''}</div>
                            <div class="muted" style="font-size:12px;">${esc(u.email || 'Sans email')}</div>
                        </div>
                    </div>
                </td>
                <td>
                    ${u.active_room ? `<span class="badge badge-green">En ligne (#${esc(u.active_room)})</span>` : '<span class="badge badge-muted">Hors ligne</span>'}
                </td>
                <td><strong>${Number(u.message_count || 0)}</strong></td>
                <td class="muted">${esc(fmtTime(u.created_at))}</td>
                <td class="muted">${esc(fmtTime(u.last_login))}</td>
                <td>
                    <button type="button" class="btn btn-soft btn-xs" data-dm-user="${esc(u.username)}">💬 Message</button>
                </td>
            </tr>
        `).join('');
    }

    function renderRooms(list) {
        const body = $('#roomsTableBody');
        if (!list.length) {
            body.innerHTML = '<tr><td colspan="6" class="empty">Aucun salon dans cette catégorie.</td></tr>';
            return;
        }
        body.innerHTML = list.map((r) => {
            const isPublic = r.code === 'public';
            const isDm = r.code.startsWith('dm-');
            const isProtected = Number(r.is_protected) === 1;
            const retentionBadge = isPublic
                ? '<span class="badge badge-green">Public permanent</span>'
                : (isDm
                    ? '<span class="badge badge-blue">DM permanent</span>'
                    : (isProtected
                        ? '<span class="badge badge-green">Permanent (membre)</span>'
                        : '<span class="badge badge-amber">Éphémère 24h (invités)</span>'));
            return `
                <tr>
                    <td>
                        <div style="font-weight:700;">${esc(r.title || r.code)}</div>
                        <div class="muted" style="font-size:12px;">#${esc(r.code)}${r.creator_username ? ' · par ' + esc(r.creator_username) : ''}</div>
                    </td>
                    <td>${retentionBadge}</td>
                    <td>${Number(r.online_count) > 0 ? `<span class="badge badge-green">${r.online_count} en ligne</span>` : '<span class="muted">0</span>'}</td>
                    <td><strong>${Number(r.message_count || 0)}</strong></td>
                    <td class="muted">${esc(fmtTime(r.last_activity))}</td>
                    <td>
                        <div style="display:flex; gap:6px; flex-wrap:wrap;">
                            <a href="index.php?code=${encodeURIComponent(r.code)}" target="_blank" class="btn btn-soft btn-xs">Ouvrir</a>
                            <button type="button" class="btn btn-soft btn-xs" data-clear-room="${esc(r.code)}">Vider</button>
                            ${!isPublic ? `<button type="button" class="btn btn-danger btn-xs" data-del-room="${esc(r.code)}">Suppr.</button>` : ''}
                        </div>
                    </td>
                </tr>
            `;
        }).join('');
    }

    // Tabs
    $$('.tab-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            $$('.tab-btn').forEach((b) => b.classList.toggle('active', b === btn));
            $$('.panel').forEach((p) => p.classList.toggle('active', p.dataset.panel === btn.dataset.tab));
        });
    });

    // Room filters
    $$('#roomFilterBtns [data-filter]').forEach((btn) => {
        btn.addEventListener('click', () => {
            currentFilter = btn.dataset.filter;
            $$('#roomFilterBtns [data-filter]').forEach((b) => {
                b.className = 'btn btn-xs ' + (b === btn ? 'btn-primary' : 'btn-soft');
            });
            loadDashboard();
        });
    });

    // Member search
    let searchTimer = null;
    $('#memberSearch').addEventListener('input', (e) => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            currentSearch = e.target.value.trim();
            loadDashboard();
        }, 250);
    });

    // Refresh & Purge
    $('#btnRefresh').addEventListener('click', () => loadDashboard());
    async function triggerPurge() {
        try {
            const res = await apiPost({ action: 'purge_ephemeral' });
            showToast(res.message);
            loadDashboard();
        } catch (e) { showToast(e.message); }
    }
    $('#btnPurgeNow').addEventListener('click', triggerPurge);
    $('#btnPurgeNow2').addEventListener('click', triggerPurge);

    // Security form
    $('#secForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        try {
            const res = await apiPost({
                action: 'update_public_security',
                protection_enabled: $('#secProtectionToggle').checked,
                code: $('#secCodeInput').value.trim()
            });
            showToast(res.message);
        } catch (ex) { showToast(ex.message); }
    });
    $('#secProtectionToggle').addEventListener('change', async () => {
        try {
            const res = await apiPost({
                action: 'update_public_security',
                protection_enabled: $('#secProtectionToggle').checked,
                code: $('#secCodeInput').value.trim()
            });
            showToast(res.message);
        } catch (ex) { showToast(ex.message); }
    });

    // Delegated actions
    document.addEventListener('click', async (e) => {
        const delMsg = e.target.closest('[data-del-msg]');
        if (delMsg) {
            if (!confirm('Supprimer définitivement ce message ?')) return;
            try {
                const res = await apiPost({ action: 'delete_message', id: Number(delMsg.dataset.delMsg) });
                showToast(res.message);
                loadDashboard();
            } catch (ex) { showToast(ex.message); }
            return;
        }
        const clearRoom = e.target.closest('[data-clear-room]');
        if (clearRoom) {
            const code = clearRoom.dataset.clearRoom;
            if (!confirm(`Vider tous les messages du salon #${code} ?`)) return;
            try {
                const res = await apiPost({ action: 'clear_room', code });
                showToast(res.message);
                loadDashboard();
            } catch (ex) { showToast(ex.message); }
            return;
        }
        const delRoom = e.target.closest('[data-del-room]');
        if (delRoom) {
            const code = delRoom.dataset.delRoom;
            if (!confirm(`Supprimer définitivement le salon #${code} et tous ses messages ?`)) return;
            try {
                const res = await apiPost({ action: 'delete_room', code });
                showToast(res.message);
                loadDashboard();
            } catch (ex) { showToast(ex.message); }
            return;
        }
        const dmBtn = e.target.closest('[data-dm-user]');
        if (dmBtn) {
            const target = dmBtn.dataset.dmUser;
            try {
                const res = await fetch('api/rooms.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'get_or_create_dm', target })
                });
                const d = await res.json();
                if (d && d.success && d.room_code) {
                    window.open('index.php?code=' + encodeURIComponent(d.room_code), '_blank');
                } else {
                    showToast(d.error || 'Impossible d\'ouvrir la discussion');
                }
            } catch (ex) { showToast(ex.message); }
        }
    });

    loadDashboard();
    setInterval(loadDashboard, 15000);
})();
</script>
<?php endif; ?>
</body>
</html>
