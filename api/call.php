<?php
/**
 * OpenChat - Group Voice Call WebRTC Signaling API
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/Database.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('Cache-Control: no-store, no-cache, must-revalidate');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $roomCode = Database::sanitizeCode((string)($_GET['code'] ?? ''));
    if ($roomCode === '') {
        Config::jsonResponse(['success' => false, 'error' => 'Code de salon manquant.'], 400);
    }
    $participants = Database::callGetParticipants($roomCode);
    Config::jsonResponse([
        'success' => true,
        'room_code' => $roomCode,
        'active_count' => count($participants),
        'participants' => $participants
    ]);
}

if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '[]', true) ?? $_POST;

    $action = trim((string)($data['action'] ?? ''));
    $roomCode = Database::sanitizeCode((string)($data['room_code'] ?? ''));
    $peerId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['peer_id'] ?? ''));

    if ($roomCode === '' || $peerId === '') {
        Config::jsonResponse(['success' => false, 'error' => 'Paramètres room_code et peer_id requis.'], 400);
    }

    $authUser = Database::getAuthUser();
    if ($roomCode === 'public' && !Database::hasPublicAccess($authUser)) {
        Config::jsonResponse(['success' => false, 'error' => 'Code d\'accès requis.'], 403);
    }
    if (str_starts_with($roomCode, 'dm-') && !$authUser) {
        Config::jsonResponse(['success' => false, 'error' => 'Compte requis.'], 401);
    }

    if ($action === 'join') {
        $username = trim((string)($data['username'] ?? ($authUser['username'] ?? 'Invité')));
        $color = trim((string)($data['avatar_color'] ?? ($authUser['avatar_color'] ?? '#10b981')));
        $avatarUrl = $data['avatar_url'] ?? ($authUser['avatar_url'] ?? null);
        $participants = Database::callJoin($roomCode, $peerId, $username, $color, $avatarUrl ? (string)$avatarUrl : null);
        Config::jsonResponse([
            'success' => true,
            'participants' => $participants
        ]);
    }

    if ($action === 'leave') {
        $endedForAll = Database::callLeave($roomCode, $peerId);
        Config::jsonResponse(['success' => true, 'ended_for_all' => $endedForAll]);
    }

    if ($action === 'signal') {
        $toPeer = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($data['to_peer'] ?? ''));
        $type = trim((string)($data['type'] ?? ''));
        $payload = isset($data['payload']) ? (is_string($data['payload']) ? $data['payload'] : json_encode($data['payload'])) : '';
        if ($toPeer === '' || !in_array($type, ['offer', 'answer', 'ice'], true) || $payload === '') {
            Config::jsonResponse(['success' => false, 'error' => 'Signal invalide.'], 400);
        }
        $id = Database::callSendSignal($roomCode, $peerId, $toPeer, $type, $payload);
        Config::jsonResponse(['success' => true, 'id' => $id]);
    }

    if ($action === 'poll') {
        $sinceId = (int)($data['since_id'] ?? 0);
        $muted = isset($data['muted']) ? (bool)$data['muted'] : null;
        $hb = Database::callHeartbeat($roomCode, $peerId, $muted);
        if (!empty($hb['call_ended'])) {
            Config::jsonResponse([
                'success' => true,
                'call_ended' => true,
                'participants' => [],
                'signals' => [],
                'last_signal_id' => $sinceId
            ]);
        }
        $signals = Database::callPollSignals($roomCode, $peerId, $sinceId);
        $lastId = $sinceId;
        foreach ($signals as $s) {
            $lastId = max($lastId, (int)$s['id']);
        }
        Config::jsonResponse([
            'success' => true,
            'call_ended' => false,
            'participants' => $hb['participants'],
            'signals' => $signals,
            'last_signal_id' => $lastId
        ]);
    }

    Config::jsonResponse(['success' => false, 'error' => 'Action appel inconnue.'], 400);
}

Config::jsonResponse(['success' => false, 'error' => 'Méthode non autorisée.'], 405);
