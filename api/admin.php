<?php
/**
 * OpenChat - Admin Dashboard API (Restricted to Nelson Pro Admin)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/Database.php';

header('Cache-Control: no-store, no-cache, must-revalidate');

$authUser = Database::getAuthUser();
if (!Database::isNelsonAdmin($authUser)) {
    Config::jsonResponse([
        'success' => false,
        'error' => 'Accès réservé exclusivement à l\'administrateur Nelson Pro.'
    ], 403);
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $action = trim((string)($_GET['action'] ?? 'dashboard'));

    if ($action === 'dashboard') {
        $userSearch = trim((string)($_GET['q'] ?? ''));
        $roomFilter = trim((string)($_GET['filter'] ?? 'all'));
        Config::jsonResponse([
            'success' => true,
            'admin' => [
                'username' => $authUser['username'] ?? 'Nelson',
                'email' => $authUser['email'] ?? null,
            ],
            'stats' => Database::getAdminStats(),
            'online' => Database::getAdminOnlineUsers(),
            'users' => Database::getAdminUsers($userSearch, 150),
            'rooms' => Database::getAdminRooms($roomFilter, 150),
            'recent_messages' => Database::getAdminRecentMessages(60),
            'server_time' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    if ($action === 'users') {
        $q = trim((string)($_GET['q'] ?? ''));
        Config::jsonResponse([
            'success' => true,
            'users' => Database::getAdminUsers($q, 200),
        ]);
    }

    if ($action === 'rooms') {
        $filter = trim((string)($_GET['filter'] ?? 'all'));
        Config::jsonResponse([
            'success' => true,
            'rooms' => Database::getAdminRooms($filter, 200),
        ]);
    }

    Config::jsonResponse(['success' => false, 'error' => 'Action inconnue.'], 400);
}

if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '[]', true) ?? $_POST;
    $action = trim((string)($data['action'] ?? ''));

    if ($action === 'purge_ephemeral') {
        Database::purgeOldData();
        Config::jsonResponse([
            'success' => true,
            'message' => 'Nettoyage des salons invités (> 24h) effectué.',
            'stats' => Database::getAdminStats(),
        ]);
    }

    if ($action === 'clear_room') {
        $code = trim((string)($data['code'] ?? ''));
        if ($code === '') {
            Config::jsonResponse(['success' => false, 'error' => 'Code de salon manquant.'], 400);
        }
        $deleted = Database::adminClearRoom($code);
        Config::jsonResponse([
            'success' => true,
            'deleted' => $deleted,
            'message' => "Salon #{$code} vidé ({$deleted} message(s) supprimé(s)).",
        ]);
    }

    if ($action === 'delete_room') {
        $code = trim((string)($data['code'] ?? ''));
        if ($code === '' || $code === 'public') {
            Config::jsonResponse(['success' => false, 'error' => 'Impossible de supprimer le salon public principal.'], 400);
        }
        $ok = Database::adminDeleteRoom($code);
        Config::jsonResponse([
            'success' => $ok,
            'message' => $ok ? "Salon #{$code} supprimé." : 'Salon introuvable.',
        ]);
    }

    if ($action === 'delete_message') {
        $id = (int)($data['id'] ?? 0);
        if ($id <= 0) {
            Config::jsonResponse(['success' => false, 'error' => 'ID message invalide.'], 400);
        }
        $ok = Database::adminDeleteMessage($id);
        Config::jsonResponse([
            'success' => $ok,
            'message' => $ok ? 'Message supprimé.' : 'Message introuvable.',
        ]);
    }

    if ($action === 'update_public_security') {
        $enabled = !empty($data['protection_enabled']);
        Database::setPublicProtectionEnabled($enabled);
        $code = trim((string)($data['code'] ?? ''));
        if ($code !== '') {
            if (strlen($code) < 3) {
                Config::jsonResponse(['success' => false, 'error' => 'Le code doit contenir au moins 3 caractères.'], 400);
            }
            Database::setPublicAccessCode($code);
        }
        Config::jsonResponse([
            'success' => true,
            'protection_enabled' => Database::isPublicProtectionEnabled(),
            'code' => Database::getPublicAccessCode(),
            'message' => 'Paramètres de sécurité mis à jour.',
        ]);
    }

    Config::jsonResponse(['success' => false, 'error' => 'Action non reconnue.'], 400);
}

Config::jsonResponse(['success' => false, 'error' => 'Méthode non autorisée.'], 405);
