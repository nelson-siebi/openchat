<?php
/**
 * OpenChat - User Authentication API (Register, Login, Me, Logout)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/Config.php';
require_once __DIR__ . '/../includes/Database.php';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true) ?? $_POST;
$action = trim((string)($data['action'] ?? ($_GET['action'] ?? 'me')));

if ($action === 'register') {
    $username = trim((string)($data['username'] ?? ''));
    $password = (string)($data['password'] ?? '');
    $email = isset($data['email']) ? trim((string)$data['email']) : null;
    $avatarColor = trim((string)($data['avatar_color'] ?? '#10b981'));

    $res = Database::registerUser($username, $password, $email, $avatarColor);
    if ($res['success']) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        setcookie('openchat_token', $res['token'], [
            'expires' => time() + (30 * 86400),
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => false,
            'samesite' => 'Lax'
        ]);
        $pubCode = Database::getPublicAccessCode();
        setcookie('openchat_public_access', Database::getPublicAccessHash($pubCode), [
            'expires' => time() + (30 * 86400),
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => false,
            'samesite' => 'Lax'
        ]);
        Config::jsonResponse($res, 201);
    } else {
        Config::jsonResponse($res, 400);
    }
}

if ($action === 'login') {
    $login = trim((string)($data['username'] ?? ($data['login'] ?? '')));
    $password = (string)($data['password'] ?? '');

    $res = Database::loginUser($login, $password);
    if ($res['success']) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        setcookie('openchat_token', $res['token'], [
            'expires' => time() + (30 * 86400),
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => false,
            'samesite' => 'Lax'
        ]);
        $pubCode = Database::getPublicAccessCode();
        setcookie('openchat_public_access', Database::getPublicAccessHash($pubCode), [
            'expires' => time() + (30 * 86400),
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => false,
            'samesite' => 'Lax'
        ]);
        Config::jsonResponse($res, 200);
    } else {
        Config::jsonResponse($res, 401);
    }
}

if ($action === 'logout') {
    $token = $_COOKIE['openchat_token'] ?? ($data['auth_token'] ?? '');
    if (!empty($token)) {
        Database::deleteSession((string)$token);
    }
    setcookie('openchat_token', '', [
        'expires' => time() - 3600,
        'path' => '/',
        'httponly' => false,
        'samesite' => 'Lax'
    ]);
    Config::jsonResponse(['success' => true]);
}

if ($action === 'update_profile') {
    $user = Database::getAuthUser();
    if (!$user) {
        Config::jsonResponse(['success' => false, 'error' => 'Connectez-vous pour enregistrer votre profil sur le serveur.'], 401);
    }

    $avatarUrl = null;
    $clearAvatar = !empty($data['clear_avatar']) || !empty($_POST['clear_avatar']);

    // Handle avatar photo file upload if sent as multipart/form-data
    if (!empty($_FILES['avatar']) && ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        require_once __DIR__ . '/../includes/Uploader.php';
        try {
            $up = Uploader::store($_FILES['avatar'], 'image');
            $avatarUrl = (string)($up['file_url'] ?? $up['url'] ?? '');
        } catch (Throwable $e) {
            Config::jsonResponse(['success' => false, 'error' => $e->getMessage() ?: 'Erreur lors de l\'envoi de la photo.'], 400);
        }
    } elseif (isset($data['avatar_url'])) {
        $avatarUrl = (string)$data['avatar_url'];
    }

    $newUsername = isset($data['username']) ? (string)$data['username'] : (isset($_POST['username']) ? (string)$_POST['username'] : null);
    $bio = isset($data['bio']) ? (string)$data['bio'] : (isset($_POST['bio']) ? (string)$_POST['bio'] : null);
    $avatarColor = isset($data['avatar_color']) ? (string)$data['avatar_color'] : (isset($_POST['avatar_color']) ? (string)$_POST['avatar_color'] : null);

    $res = Database::updateUserProfile((int)$user['id'], $newUsername, $bio, $avatarColor, $avatarUrl, $clearAvatar);
    Config::jsonResponse($res, $res['success'] ? 200 : 400);
}

if ($action === 'me') {
    $user = Database::getAuthUser();
    $isAdmin = Database::isNelsonAdmin($user);
    if ($user) {
        $user['is_admin'] = $isAdmin;
    }
    Config::jsonResponse([
        'success' => true,
        'logged_in' => $user !== null,
        'is_admin' => $isAdmin,
        'user' => $user
    ]);
}

Config::jsonResponse(['success' => false, 'error' => 'Action inconnue.'], 400);
