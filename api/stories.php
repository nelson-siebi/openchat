<?php
/**
 * OpenChat - 24h Stories / Statuts API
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
$authUser = Database::getAuthUser();

if ($method === 'GET') {
    $viewer = trim((string)($_GET['user'] ?? ($authUser['username'] ?? '')));
    $stories = Database::getActiveStories($viewer);
    Config::jsonResponse([
        'success' => true,
        'stories' => $stories
    ]);
}

if ($method === 'POST') {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '[]', true) ?? $_POST;
    $action = trim((string)($data['action'] ?? ($_POST['action'] ?? 'create')));

    if ($action === 'view') {
        $storyId = (int)($data['story_id'] ?? 0);
        $viewer = trim((string)($data['viewer'] ?? ($authUser['username'] ?? '')));
        Database::markStoryViewed($storyId, $viewer);
        Config::jsonResponse(['success' => true]);
    }

    if ($action === 'delete') {
        $storyId = (int)($data['story_id'] ?? 0);
        $username = trim((string)($data['username'] ?? ($authUser['username'] ?? '')));
        $isAdmin = Database::isNelsonAdmin($authUser);
        $ok = Database::deleteStory($storyId, $username, $isAdmin);
        Config::jsonResponse(['success' => $ok], $ok ? 200 : 403);
    }

    // Create Story (text OR photo/video multipart upload)
    $username = trim((string)($data['username'] ?? ($_POST['username'] ?? ($authUser['username'] ?? 'Invité'))));
    $userId = $authUser ? (int)$authUser['id'] : null;
    $avatarColor = trim((string)($data['avatar_color'] ?? ($_POST['avatar_color'] ?? ($authUser['avatar_color'] ?? '#10b981'))));
    $avatarUrl = $authUser['avatar_url'] ?? ($data['avatar_url'] ?? ($_POST['avatar_url'] ?? null));
    $content = trim((string)($data['content'] ?? ($_POST['content'] ?? '')));
    $bgColor = trim((string)($data['bg_color'] ?? ($_POST['bg_color'] ?? '#10b981')));
    $type = 'text';
    $mediaUrl = null;

    if (!empty($_FILES['media']) && ($_FILES['media']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        require_once __DIR__ . '/../includes/Uploader.php';
        try {
            $up = Uploader::store($_FILES['media']);
            $mediaUrl = (string)($up['file_url'] ?? '');
            $type = ($up['type'] === 'video') ? 'video' : 'image';
        } catch (Throwable $e) {
            Config::jsonResponse(['success' => false, 'error' => $e->getMessage() ?: 'Impossible d\'envoyer ce média.'], 400);
        }
    } elseif ($content === '') {
        Config::jsonResponse(['success' => false, 'error' => 'Ajoutez un texte ou une photo/vidéo pour publier votre story.'], 400);
    }

    $story = Database::createStory($username, $userId, $avatarColor, $avatarUrl ? (string)$avatarUrl : null, $type, $content, $mediaUrl, $bgColor);
    Config::jsonResponse(['success' => true, 'story' => $story], 201);
}

Config::jsonResponse(['success' => false, 'error' => 'Méthode non autorisée.'], 405);
