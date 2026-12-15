<?php
/**
 * OpenChat - Application Principale
 * Salon Public par défaut & Salons Privés instantanés
 */

declare(strict_types=1);

require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/Database.php';

$authUser = Database::getAuthUser();
$isNelsonAdmin = Database::isNelsonAdmin($authUser);
$hasPublicAccess = Database::hasPublicAccess($authUser);

// Determine WhatsApp-style home list vs active chat room
$hasExplicitCode = isset($_GET['code']) && trim((string) $_GET['code']) !== '';
$isHomeList = !$hasExplicitCode;
$requestedCode = $hasExplicitCode ? Database::sanitizeCode((string) $_GET['code']) : 'public';
if ($requestedCode === '') {
    $requestedCode = 'public';
}

$room = Database::getOrCreateRoom($requestedCode, $requestedCode === 'public' ? 'Salon Public Général' : '');
$isPublicRoom = ($room['code'] === 'public');
$roomCode = (string) $room['code'];
$isDmRoom = str_starts_with($roomCode, 'dm-');
$isRoomProtected = Database::isRoomProtected($roomCode);
$dmTargetUser = '';
$dmTargetUserColor = '#6366f1';
$dmTargetAvatarUrl = '';
if ($isDmRoom && !empty($room['title']) && str_starts_with($room['title'], 'DM:')) {
    $parts = explode(':', substr($room['title'], 3));
    if (count($parts) >= 2) {
        $uCurrent = strtolower((string) ($authUser['username'] ?? ''));
        $targetName = ($uCurrent === strtolower($parts[0])) ? $parts[1] : $parts[0];
        $tUser = Database::getUserByName($targetName);
        if ($tUser) {
            $dmTargetUser = $tUser['username'];
            $dmTargetUserColor = $tUser['avatar_color'] ?? '#6366f1';
            $dmTargetAvatarUrl = (string) ($tUser['avatar_url'] ?? '');
        } else {
            $dmTargetUser = $targetName;
        }
    }
}
$roomDisplayTitle = $isPublicRoom
    ? 'Salon public'
    : ($isDmRoom
        ? ($dmTargetUser ? $dmTargetUser : 'Discussion privée')
        : (!empty($room['title']) && $room['title'] !== 'Salon ' . strtoupper($roomCode) ? $room['title'] : $roomCode));
$authRequired = (!$isHomeList && $isDmRoom && !$authUser);
$publicAccessRequired = (!$isHomeList && $isPublicRoom && !Database::hasPublicAccess($authUser));

$pageTitle = $isPublicRoom
    ? 'OpenChat - Messagerie Instantanée & Partage PWA'
    : ($isDmRoom
        ? ($dmTargetUser ? 'Discussion avec ' . $dmTargetUser . ' - OpenChat' : 'Discussion privée - OpenChat')
        : 'Salon ' . $roomCode . ' - OpenChat');
$shareUrl = Config::getBaseUrl() . '/index.php?code=' . urlencode($roomCode);

$pageDesc = 'Partagez en 1 seconde des messages, liens, photos, vocaux et fichiers entre PC et smartphone ou avec vos amis, sans compte ni mot de passe.';
$baseUrl = Config::getBaseUrl();
$canonicalUrl = $baseUrl . '/index.php' . ($isPublicRoom ? '' : '?code=' . urlencode($roomCode));
$ogImage = $baseUrl . '/assets/img/logo.png';

$asset = static function (string $path): string {
    $full = __DIR__ . '/' . $path;
    return $path . (is_file($full) ? '?v=' . filemtime($full) : '');
};
$e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="fr" data-theme="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
        content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">

    <title><?= $e($pageTitle) ?></title>
    <meta name="description" content="<?= $e($pageDesc) ?>">
    <meta name="keywords"
        content="chat instantané, partage fichier rapide, transfert pc mobile, pwa chat, chat sans inscription, open source chat, messages vocaux">
    <meta name="robots" content="<?= $isPublicRoom ? 'index, follow' : 'noindex, nofollow' ?>">
    <link rel="canonical" href="<?= $e($canonicalUrl) ?>">

    <!-- Open Graph (Facebook, WhatsApp, LinkedIn) -->
    <meta property="og:type" content="website">
    <meta property="og:title"
        content="<?= $e($isPublicRoom ? $pageTitle : 'Rejoignez le salon « ' . $roomCode . ' » sur OpenChat') ?>">
    <meta property="og:description" content="<?= $e($pageDesc) ?>">
    <meta property="og:url" content="<?= $e($canonicalUrl) ?>">
    <meta property="og:image" content="<?= $e($ogImage) ?>">
    <meta property="og:site_name" content="OpenChat">

    <!-- Twitter Cards -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= $e($pageTitle) ?>">
    <meta name="twitter:description" content="<?= $e($pageDesc) ?>">
    <meta name="twitter:image" content="<?= $e($ogImage) ?>">

    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "WebApplication",
      "name": "OpenChat",
      "url": "https://openchat.izyboost.site",
      "description": "Plateforme de chat instantané et de partage de fichiers sans compte.",
      "applicationCategory": "CommunicationApplication",
      "operatingSystem": "All",
      "offers": { "@type": "Offer", "price": "0", "priceCurrency": "USD" }
    }
    </script>

    <!-- PWA & Mobile Icons -->
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#0b1014" id="metaThemeColor">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="OpenChat">
    <link rel="apple-touch-icon" href="assets/icons/icon-192.png">
    <link rel="icon" type="image/svg+xml" href="assets/icons/icon.svg">

    <!-- Apply saved theme & exact mobile viewport height before first paint (no flash, never clips composer) -->
    <script>
        (function () {
            try {
                var pref = localStorage.getItem('openchat_theme') || 'auto';
                var dark = pref === 'dark' || (pref === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
                var bubble = localStorage.getItem('openchat_bubble_color');
                if (bubble && /^#[0-9a-f]{6}$/i.test(bubble)) document.documentElement.style.setProperty('--bubble-mine', bubble);
            } catch (e) { }
            function syncViewportHeight() {
                var h = (window.visualViewport && window.visualViewport.height) || window.innerHeight;
                if (h && h > 100) document.documentElement.style.setProperty('--app-h', Math.round(h) + 'px');
            }
            syncViewportHeight();
            window.addEventListener('resize', syncViewportHeight);
            if (window.visualViewport) window.visualViewport.addEventListener('resize', syncViewportHeight);
        })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style"
        href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
    <link rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap"
        media="print" onload="this.media='all'">
    <noscript>
        <link rel="stylesheet"
            href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
    </noscript>
    <link rel="stylesheet" href="<?= $asset('assets/css/app.css') ?>">
</head>

<body>

    <!-- Fast-path click handler: ensure buttons and sidebar respond instantly on first tap -->
    <script>
        (function () {
            document.addEventListener('click', function (e) {
                var openSidebar = e.target.closest('#btnOpenSidebar');
                if (openSidebar) {
                    var sb = document.getElementById('sidebar');
                    var sc = document.getElementById('sidebarScrim');
                    if (sb) sb.classList.add('open');
                    if (sc) sc.classList.add('open');
                    return;
                }
                var closeSidebar = e.target.closest('#btnCloseSidebar, #sidebarScrim');
                if (closeSidebar) {
                    var sb = document.getElementById('sidebar');
                    var sc = document.getElementById('sidebarScrim');
                    if (sb) sb.classList.remove('open');
                    if (sc) sc.classList.remove('open');
                    return;
                }
                var opener = e.target.closest('[data-open]');
                if (opener && !window.openChatApp) {
                    var targetId = opener.getAttribute('data-open');
                    var targetTab = opener.getAttribute('data-tab');
                    var modal = document.getElementById(targetId);
                    if (modal) {
                        modal.removeAttribute('hidden');
                        if (targetTab) {
                            var tabBtn = modal.querySelector('[data-tab-btn="' + targetTab + '"]');
                            if (tabBtn) tabBtn.click();
                        }
                    }
                    return;
                }
                var closer = e.target.closest('[data-close]');
                if (closer && !window.openChatApp) {
                    var modal = closer.closest('.modal');
                    if (modal) modal.setAttribute('hidden', '');
                    return;
                }
                var seg = e.target.closest('[data-tab-btn]');
                if (seg && !window.openChatApp) {
                    var card = seg.closest('.modal-card') || document;
                    card.querySelectorAll('[data-tab-btn]').forEach(function (b) { b.classList.toggle('active', b === seg); });
                    var tabName = seg.getAttribute('data-tab-btn');
                    card.querySelectorAll('[data-tab-pane]').forEach(function (p) {
                        if (p.getAttribute('data-tab-pane') === tabName) p.removeAttribute('hidden');
                        else p.setAttribute('hidden', '');
                    });
                    return;
                }
            });
        })();
    </script>

    <!-- ============================ ICON SPRITE ============================ -->
    <svg xmlns="http://www.w3.org/2000/svg" style="display:none" aria-hidden="true">
        <defs>
            <symbol id="i-menu" viewBox="0 0 24 24">
                <path d="M4 6h16M4 12h16M4 18h16" />
            </symbol>
            <symbol id="i-x" viewBox="0 0 24 24">
                <path d="M18 6 6 18M6 6l12 12" />
            </symbol>
            <symbol id="i-plus" viewBox="0 0 24 24">
                <path d="M5 12h14M12 5v14" />
            </symbol>
            <symbol id="i-search" viewBox="0 0 24 24">
                <circle cx="11" cy="11" r="7.5" />
                <path d="m20.5 20.5-4.2-4.2" />
            </symbol>
            <symbol id="i-send" viewBox="0 0 24 24">
                <path fill="currentColor" stroke="none"
                    d="M3.4 20.4 21.85 12.8a.9.9 0 0 0 0-1.6L3.4 3.6a.9.9 0 0 0-1.24 1.06L4.3 11.2a1 1 0 0 0 .76.66l7.44 1.14-7.44 1.14a1 1 0 0 0-.76.66l-2.14 6.54a.9.9 0 0 0 1.24 1.06Z" />
            </symbol>
            <symbol id="i-mic" viewBox="0 0 24 24">
                <rect x="9" y="2.5" width="6" height="12" rx="3" />
                <path d="M19 10.5v1a7 7 0 0 1-14 0v-1M12 18.5v3" />
            </symbol>
            <symbol id="i-paperclip" viewBox="0 0 24 24">
                <path
                    d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l8.57-8.57A4 4 0 1 1 18 8.84l-8.59 8.57a2 2 0 0 1-2.83-2.83l8.49-8.48" />
            </symbol>
            <symbol id="i-camera" viewBox="0 0 24 24">
                <path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z" />
                <circle cx="12" cy="13" r="3.2" />
            </symbol>
            <symbol id="i-smile" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="9.5" />
                <path d="M8 14.5s1.5 2 4 2 4-2 4-2M9 9.5h.01M15 9.5h.01" />
            </symbol>
            <symbol id="i-image" viewBox="0 0 24 24">
                <rect x="3" y="3" width="18" height="18" rx="3" />
                <circle cx="9" cy="9" r="2" />
                <path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21" />
            </symbol>
            <symbol id="i-file" viewBox="0 0 24 24">
                <path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z" />
                <path d="M14 2v4a2 2 0 0 0 2 2h4M9 13h6M9 17h4" />
            </symbol>
            <symbol id="i-music" viewBox="0 0 24 24">
                <path d="M9 18V5l12-2v13" />
                <circle cx="6" cy="18" r="3" />
                <circle cx="18" cy="16" r="3" />
            </symbol>
            <symbol id="i-video" viewBox="0 0 24 24">
                <path d="m16 13 5.2 3.5a.5.5 0 0 0 .8-.4V7.9a.5.5 0 0 0-.8-.4L16 10.5" />
                <rect x="2" y="6" width="14" height="12" rx="2.5" />
            </symbol>
            <symbol id="i-play" viewBox="0 0 24 24">
                <path fill="currentColor" stroke="none"
                    d="M7 4.9v14.2a1.2 1.2 0 0 0 1.8 1l11.4-7.1a1.2 1.2 0 0 0 0-2L8.8 3.9A1.2 1.2 0 0 0 7 4.9z" />
            </symbol>
            <symbol id="i-pause" viewBox="0 0 24 24">
                <rect fill="currentColor" stroke="none" x="5.5" y="4" width="4.5" height="16" rx="1.3" />
                <rect fill="currentColor" stroke="none" x="14" y="4" width="4.5" height="16" rx="1.3" />
            </symbol>
            <symbol id="i-download" viewBox="0 0 24 24">
                <path d="M12 3v12M7 10l5 5 5-5M5 21h14" />
            </symbol>
            <symbol id="i-copy" viewBox="0 0 24 24">
                <rect x="8" y="8" width="13" height="13" rx="2.5" />
                <path d="M4 16a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2" />
            </symbol>
            <symbol id="i-reply" viewBox="0 0 24 24">
                <path d="M9 17 4 12l5-5" />
                <path d="M20 18v-2a4 4 0 0 0-4-4H4" />
            </symbol>
            <symbol id="i-forward" viewBox="0 0 24 24">
                <path d="m15 17 5-5-5-5" />
                <path d="M4 18v-2a4 4 0 0 1 4-4h12" />
            </symbol>
            <symbol id="i-share" viewBox="0 0 24 24">
                <path d="M12 15V3M7.5 7.5 12 3l4.5 4.5" />
                <path d="M20 13v6a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-6" />
            </symbol>
            <symbol id="i-qr" viewBox="0 0 24 24">
                <rect x="3" y="3" width="6" height="6" rx="1" />
                <rect x="15" y="3" width="6" height="6" rx="1" />
                <rect x="3" y="15" width="6" height="6" rx="1" />
                <path
                    d="M21 15h-3a2 2 0 0 0-2 2v4M21 21v.01M12 7v3a2 2 0 0 1-2 2H7M3 12h.01M12 3h.01M12 16v.01M16 12h1M21 12v.01M12 21v-1" />
            </symbol>
            <symbol id="i-more" viewBox="0 0 24 24">
                <circle fill="currentColor" stroke="none" cx="12" cy="5" r="1.6" />
                <circle fill="currentColor" stroke="none" cx="12" cy="12" r="1.6" />
                <circle fill="currentColor" stroke="none" cx="12" cy="19" r="1.6" />
            </symbol>
            <symbol id="i-users" viewBox="0 0 24 24">
                <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                <circle cx="9" cy="7" r="4" />
                <path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" />
            </symbol>
            <symbol id="i-user" viewBox="0 0 24 24">
                <path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2" />
                <circle cx="12" cy="7" r="4" />
            </symbol>
            <symbol id="i-settings" viewBox="0 0 24 24">
                <path
                    d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z" />
                <circle cx="12" cy="12" r="3" />
            </symbol>
            <symbol id="i-link" viewBox="0 0 24 24">
                <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71" />
                <path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71" />
            </symbol>
            <symbol id="i-lock" viewBox="0 0 24 24">
                <rect x="4" y="11" width="16" height="10" rx="2.5" />
                <path d="M8 11V7a4 4 0 0 1 8 0v4" />
            </symbol>
            <symbol id="i-globe" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="9.5" />
                <path d="M12 2.5a14.5 14.5 0 0 0 0 19 14.5 14.5 0 0 0 0-19M2.5 12h19" />
            </symbol>
            <symbol id="i-trash" viewBox="0 0 24 24">
                <path
                    d="M3 6h18M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M10 11v6M14 11v6" />
            </symbol>
            <symbol id="i-edit" viewBox="0 0 24 24">
                <path d="M12 20h9M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z" />
            </symbol>
            <symbol id="i-shield" viewBox="0 0 24 24">
                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
            </symbol>
            <symbol id="i-eye" viewBox="0 0 24 24">
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z" />
                <circle cx="12" cy="12" r="3" />
            </symbol>
            <symbol id="i-eye-off" viewBox="0 0 24 24">
                <path
                    d="M9.88 9.88a3 3 0 1 0 4.24 4.24M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68M6.61 6.61A13.526 13.526 0 0 0 2 12s3.5 7 10 7a9.74 9.74 0 0 0 5.39-1.61M2 2l20 20" />
            </symbol>
            <symbol id="i-arrow-right" viewBox="0 0 24 24">
                <path d="M5 12h14M12 5l7 7-7 7" />
            </symbol>
            <symbol id="i-chevron-down" viewBox="0 0 24 24">
                <path d="m6 9 6 6 6-6" />
            </symbol>
            <symbol id="i-chevron-up" viewBox="0 0 24 24">
                <path d="m18 15-6-6-6 6" />
            </symbol>
            <symbol id="i-chevron-left" viewBox="0 0 24 24">
                <path d="m15 18-6-6 6-6" />
            </symbol>
            <symbol id="i-chevron-right" viewBox="0 0 24 24">
                <path d="m9 18 6-6-6-6" />
            </symbol>
            <symbol id="i-arrow-left" viewBox="0 0 24 24">
                <path d="m12 19-7-7 7-7M19 12H5" />
            </symbol>
            <symbol id="i-check" viewBox="0 0 24 24">
                <path d="M20 6 9 17l-5-5" />
            </symbol>
            <symbol id="i-check-check" viewBox="0 0 24 24">
                <path d="M18 6 7 17l-5-5M22 10l-7.5 7.5L13 16" />
            </symbol>
            <symbol id="i-clock" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="9.5" />
                <path d="M12 6.5V12l3.5 2" />
            </symbol>
            <symbol id="i-alert" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="9.5" />
                <path d="M12 7.5V12.5M12 16.5h.01" />
            </symbol>
            <symbol id="i-info" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="9.5" />
                <path d="M12 16v-4.5M12 8h.01" />
            </symbol>
            <symbol id="i-logout" viewBox="0 0 24 24">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9" />
            </symbol>
            <symbol id="i-bell" viewBox="0 0 24 24">
                <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0" />
            </symbol>
            <symbol id="i-bell-off" viewBox="0 0 24 24">
                <path
                    d="M8.7 3A6 6 0 0 1 18 8a21.3 21.3 0 0 0 .6 5M17 17H3s3-2 3-9a4.67 4.67 0 0 1 .3-1.7M10.3 21a1.94 1.94 0 0 0 3.4 0M2 2l20 20" />
            </symbol>
            <symbol id="i-sun" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="4" />
                <path
                    d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41" />
            </symbol>
            <symbol id="i-moon" viewBox="0 0 24 24">
                <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z" />
            </symbol>
            <symbol id="i-monitor" viewBox="0 0 24 24">
                <rect x="2" y="3" width="20" height="14" rx="2.5" />
                <path d="M8 21h8M12 17v4" />
            </symbol>
            <symbol id="i-external" viewBox="0 0 24 24">
                <path d="M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6" />
            </symbol>
            <symbol id="i-key" viewBox="0 0 24 24">
                <circle cx="7.5" cy="15.5" r="5.5" />
                <path d="m21 2-9.6 9.6M15.5 7.5l3 3L22 7l-3-3" />
            </symbol>
            <symbol id="i-sparkles" viewBox="0 0 24 24">
                <path
                    d="m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3Z" />
            </symbol>
            <symbol id="i-phone" viewBox="0 0 24 24">
                <rect x="5" y="2" width="14" height="20" rx="3" />
                <path d="M12 18h.01" />
            </symbol>
            <symbol id="i-retry" viewBox="0 0 24 24">
                <path d="M21 12a9 9 0 1 1-9-9c2.52 0 4.93 1 6.74 2.74L21 8" />
                <path d="M21 3v5h-5" />
            </symbol>
            <symbol id="i-install" viewBox="0 0 24 24">
                <path d="M12 3v12M7 10l5 5 5-5" />
                <rect x="3" y="17" width="18" height="4" rx="1.5" />
            </symbol>
            <symbol id="i-mail" viewBox="0 0 24 24">
                <rect x="2" y="4" width="20" height="16" rx="2.5" />
                <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7" />
            </symbol>
            <symbol id="i-message" viewBox="0 0 24 24">
                <path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z" />
            </symbol>
            <symbol id="i-plane" viewBox="0 0 24 24">
                <path
                    d="M14.5 21.7a.5.5 0 0 0 .94-.02l6.5-19a.5.5 0 0 0-.64-.64l-19 6.5a.5.5 0 0 0-.02.94l7.93 3.18a2 2 0 0 1 1.11 1.11z" />
                <path d="m21.85 2.15-10.94 10.94" />
            </symbol>
            <symbol id="i-sms" viewBox="0 0 24 24">
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
                <path d="M8 10h.01M12 10h.01M16 10h.01" />
            </symbol>
            <symbol id="i-chat-plus" viewBox="0 0 24 24">
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
                <path d="M12 7v6M9 10h6" />
            </symbol>
            <symbol id="i-star" viewBox="0 0 24 24">
                <path
                    d="M12 2.5l2.94 5.96 6.56.95-4.75 4.63 1.12 6.54L12 17.5l-5.87 3.08 1.12-6.54L2.5 9.41l6.56-.95Z" />
            </symbol>
            <symbol id="i-heart" viewBox="0 0 24 24">
                <path fill="currentColor" stroke="none"
                    d="M12 21.2 10.6 20C5.4 15.4 2 12.3 2 8.5 2 5.4 4.4 3 7.5 3c1.7 0 3.4.8 4.5 2.1C13.1 3.8 14.8 3 16.5 3 19.6 3 22 5.4 22 8.5c0 3.8-3.4 6.9-8.6 11.5z" />
            </symbol>
            <symbol id="i-sticker" viewBox="0 0 24 24">
                <path d="M15.5 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V8.5Z" />
                <path d="M15 3v4a2 2 0 0 0 2 2h4M8 13s1.5 2 4 2 4-2 4-2" />
            </symbol>
            <symbol id="i-palette" viewBox="0 0 24 24">
                <circle cx="13.5" cy="6.5" r="1.2" />
                <circle cx="17.5" cy="10.5" r="1.2" />
                <circle cx="8.5" cy="7.5" r="1.2" />
                <circle cx="6.5" cy="12.5" r="1.2" />
                <path
                    d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.93 0 1.65-.75 1.65-1.69 0-.44-.18-.84-.44-1.13-.29-.29-.44-.65-.44-1.13a1.64 1.64 0 0 1 1.67-1.67h2c3.05 0 5.56-2.5 5.56-5.55C21.97 6.01 17.46 2 12 2z" />
            </symbol>
            <symbol id="i-volume" viewBox="0 0 24 24">
                <path
                    d="M11 4.7a.7.7 0 0 0-1.2-.5L6.4 7.6A1.4 1.4 0 0 1 5.4 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.4a1.4 1.4 0 0 1 1 .4l3.4 3.4a.7.7 0 0 0 1.2-.5ZM16 9a5 5 0 0 1 0 6M19.4 18.4a9 9 0 0 0 0-12.8" />
            </symbol>
            <symbol id="i-hd" viewBox="0 0 24 24">
                <rect x="2" y="5" width="20" height="14" rx="3" />
                <path d="M7 9v6M11 9v6M7 12h4M14.5 9v6h1.5a3 3 0 0 0 0-6Z" />
            </symbol>
            <symbol id="i-home" viewBox="0 0 24 24">
                <path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />
                <polyline points="9 22 9 12 15 12 15 22" />
            </symbol>
            <symbol id="i-compass" viewBox="0 0 24 24">
                <circle cx="12" cy="12" r="10" />
                <polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76" />
            </symbol>
            <symbol id="i-zap" viewBox="0 0 24 24">
                <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2" />
            </symbol>
            <symbol id="i-phone-call" viewBox="0 0 24 24">
                <path
                    d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z" />
            </symbol>
            <symbol id="i-phone-off" viewBox="0 0 24 24">
                <path
                    d="M10.68 13.31a16 16 0 0 0 3.41 2.6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7 2 2 0 0 1 1.72 2v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.42 19.42 0 0 1-3.33-2.67m-2.67-3.34a19.79 19.79 0 0 1-3.07-8.63A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91M23 1 1 23" />
            </symbol>
            <symbol id="i-mic-off" viewBox="0 0 24 24">
                <line x1="2" y1="2" x2="22" y2="22" />
                <path d="M18.89 13.23A7.12 7.12 0 0 0 19 12v-2" />
                <path d="M5 10v2a7 7 0 0 0 12 5" />
                <path d="M15 9.34V5a3 3 0 0 0-5.68-1.33" />
                <path d="M9 9v3a3 3 0 0 0 5.12 2.12" />
                <line x1="12" y1="19" x2="12" y2="22" />
            </symbol>
        </defs>
    </svg>

    <div class="app" id="app" data-view="<?= $isHomeList ? 'home' : 'chat' ?>" data-room="<?= $e($roomCode) ?>"
        data-public="<?= $isPublicRoom ? '1' : '0' ?>" data-share-url="<?= $e($shareUrl) ?>">

        <!-- ============================ SIDEBAR / WHATSAPP HOME ============================ -->
        <aside class="sidebar" id="sidebar" aria-label="Discussions">
            <div class="sidebar-head">
                <a href="index.php" class="brand" title="OpenChat">
                    <img src="assets/icons/icon.svg" alt="" class="brand-logo" width="32" height="32">
                    <span class="brand-name">OpenChat</span>
                </a>
                <div class="sidebar-head-actions">
                    <a href="admin.php" class="icon-btn" id="btnAdminDashboard" title="Administration Nelson Pro"
                        aria-label="Administration" style="<?= $isNelsonAdmin ? '' : 'display:none;' ?>">
                        <svg class="ic" style="color: #10b981;"><use href="#i-shield" /></svg>
                    </a>
                    <button type="button" class="icon-btn" id="btnSidebarAuth"
                        title="<?= $authUser ? 'Mon compte' : 'Connexion / Inscription' ?>"
                        aria-label="Compte">
                        <svg class="ic"><use href="#i-user" /></svg>
                    </button>
                    <button type="button" class="header-avatar-btn" data-open="settingsModal" title="Mon profil & paramètres"
                        aria-label="Mon profil">
                        <span class="avatar avatar-header" id="profileAvatar">?</span>
                    </button>
                    <button type="button" class="icon-btn only-mobile" id="btnCloseSidebar" title="Fermer"
                        aria-label="Fermer le menu">
                        <svg class="ic"><use href="#i-x" /></svg>
                    </button>
                </div>
            </div>

            <form class="sidebar-search" id="formQuickJoin" autocomplete="off">
                <svg class="ic"><use href="#i-search" /></svg>
                <input type="text" id="quickJoinInput" placeholder="Rechercher ou rejoindre un salon…"
                    aria-label="Rechercher ou rejoindre un salon" enterkeyhint="go">
            </form>

            <!-- 24h Stories Rail -->
            <div class="stories-rail" id="storiesRail" aria-label="Stories 24h">
                <button type="button" class="story-chip story-chip-add" id="btnAddStoryChip" title="Ajouter une story">
                    <span class="story-ring story-ring-add">
                        <span class="avatar story-avatar" id="myStoryAvatar">?</span>
                        <span class="story-plus-badge"><svg class="ic ic-xs"><use href="#i-plus" /></svg></span>
                    </span>
                    <span class="story-name">Ma story</span>
                </button>
                <div class="stories-list" id="storiesList"></div>
            </div>

            <nav class="room-list" id="roomList" aria-label="Liste des discussions">
                <div id="waChatList" class="wa-chat-list">
                    <a href="index.php?code=public"
                        class="wa-chat-item <?= (!$isHomeList && $isPublicRoom) ? 'active' : '' ?>" data-code="public">
                        <span class="room-avatar room-avatar-public"><svg class="ic"><use href="#i-globe" /></svg></span>
                        <span class="wa-chat-body">
                            <span class="wa-chat-top">
                                <span class="wa-chat-title">Salon public</span>
                                <span class="wa-chat-time"></span>
                            </span>
                            <span class="wa-chat-bottom">
                                <span class="wa-chat-preview">Ouvert à tous, en direct</span>
                            </span>
                        </span>
                    </a>
                </div>
                <div id="recentRooms" class="recent-rooms" hidden></div>
                <div id="waEmptyPrivateHint" class="wa-empty-hint" hidden>
                    <p>Aucune discussion privée pour le moment. Touchez <strong>+</strong> en bas pour démarrer.</p>
                </div>
            </nav>

            <!-- WhatsApp-style Floating Action Button (+) hiding extra actions cleanly -->
            <div class="home-fab-wrap" id="homeFabWrap">
                <div class="home-fab-menu" id="homeFabMenu" hidden>
                    <button type="button" class="home-fab-item" data-open="roomModal" data-tab="create">
                        <span class="qa-icon qa-green"><svg class="ic"><use href="#i-chat-plus" /></svg></span>
                        <span>Nouvelle discussion</span>
                    </button>
                    <button type="button" class="home-fab-item" data-open="roomModal" data-tab="join">
                        <span class="qa-icon qa-blue"><svg class="ic"><use href="#i-key" /></svg></span>
                        <span>Rejoindre par code</span>
                    </button>
                    <button type="button" class="home-fab-item" id="btnFabNewStory">
                        <span class="qa-icon qa-amber"><svg class="ic"><use href="#i-camera" /></svg></span>
                        <span>Publier une story</span>
                    </button>
                    <button type="button" class="home-fab-item" data-open="inviteModal">
                        <span class="qa-icon qa-violet"><svg class="ic"><use href="#i-qr" /></svg></span>
                        <span>Connecter un appareil</span>
                    </button>
                    <button type="button" class="home-fab-item" id="btnAdminPublicCode" style="<?= $isNelsonAdmin ? '' : 'display:none;' ?>">
                        <span class="qa-icon qa-amber"><svg class="ic"><use href="#i-key" /></svg></span>
                        <span>Code Public (Nelson Pro)</span>
                    </button>
                    <button type="button" class="home-fab-item" id="btnInstallSidebar" hidden>
                        <span class="qa-icon qa-green"><svg class="ic"><use href="#i-install" /></svg></span>
                        <span>Installer OpenChat</span>
                    </button>
                </div>
                <button type="button" class="home-fab" id="btnHomeFab" aria-label="Actions rapides" aria-expanded="false" title="Nouveau">
                    <svg class="ic"><use href="#i-plus" /></svg>
                </button>
            </div>
        </aside>
        <div class="scrim" id="sidebarScrim"></div>

        <!-- ============================ DESKTOP HOME CANVAS (WhatsApp Web style) ============================ -->
        <?php if ($isHomeList): ?>
            <section class="wa-desktop-empty" id="waDesktopEmpty" aria-label="Accueil OpenChat">
                <div class="wa-desktop-empty-inner">
                    <img src="assets/icons/icon.svg" alt="OpenChat" width="68" height="68" class="wa-desktop-logo">
                    <h1>OpenChat</h1>
                    <p>Sélectionnez une discussion à gauche pour commencer à échanger, lancer un appel vocal de groupe ou
                        partager vos fichiers instantanément.</p>
                    <div class="wa-desktop-actions">
                        <a href="index.php?code=public" class="btn btn-primary">
                            <svg class="ic ic-sm">
                                <use href="#i-globe" />
                            </svg> Ouvrir le Salon public
                        </a>
                        <button type="button" class="btn btn-soft" data-open="roomModal" data-tab="create">
                            <svg class="ic ic-sm">
                                <use href="#i-chat-plus" />
                            </svg> Nouveau salon privé
                        </button>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <!-- ============================ CHAT ============================ -->
        <main class="chat" id="chat">
            <header class="chat-header">
                <a href="index.php" class="icon-btn only-mobile" id="btnBackToChats" aria-label="Retour aux discussions"
                    title="Discussions">
                    <svg class="ic">
                        <use href="#i-arrow-left" />
                    </svg>
                    <span class="header-unread-dot" id="sidebarUnreadDot" hidden></span>
                </a>
                <button type="button" class="icon-btn" id="btnOpenSidebar" aria-label="Menu des salons" hidden>
                    <svg class="ic">
                        <use href="#i-menu" />
                    </svg>
                </button>

                <button type="button" class="room-ident" data-open="membersModal" title="Infos du salon">
                    <span
                        class="room-avatar <?= $isPublicRoom ? 'room-avatar-public' : ($isDmRoom ? 'room-avatar-dm' : '') ?>"
                        id="headerRoomAvatar" <?= ($isDmRoom && $dmTargetUser) ? ' style="background-color:' . $e($dmTargetUserColor) . '"' : '' ?>>
                        <?php if ($isPublicRoom): ?><svg class="ic">
                                <use href="#i-globe" />
                            </svg><?php elseif ($isDmRoom && $dmTargetAvatarUrl): ?><img src="<?= $e($dmTargetAvatarUrl) ?>"
                                alt=""
                                class="avatar-img"><?php elseif ($isDmRoom): ?><?= $dmTargetUser ? $e(strtoupper(mb_substr($dmTargetUser, 0, 2))) : '<svg class="ic"><use href="#i-user"/></svg>' ?><?php else: ?><?= $e(strtoupper(mb_substr($roomCode, 0, 2))) ?><?php endif; ?>
                    </span>
                    <span class="room-ident-body">
                        <span class="room-ident-title">
                            <?php if (!$isPublicRoom && !$isDmRoom): ?><svg class="ic ic-xs">
                                    <use href="#i-lock" />
                                </svg><?php elseif ($isDmRoom): ?><svg class="ic ic-xs">
                                    <use href="#i-message" />
                                </svg><?php endif; ?>
                            <span id="roomTitle"><?= $e($roomDisplayTitle) ?></span>
                        </span>
                        <span class="room-ident-sub" id="roomSubtitle"><span class="online-dot"></span><span
                                id="onlineText">connexion…</span></span>
                    </span>
                </button>

                <div class="header-actions">
                    <button type="button" class="icon-btn" id="btnStartCall" title="Appel vocal de groupe"
                        aria-label="Appel vocal">
                        <svg class="ic">
                            <use href="#i-phone-call" />
                        </svg>
                    </button>
                    <button type="button" class="icon-btn" id="btnHeaderAdminCode" title="Gérer le code d'accès public"
                        style="<?= $isNelsonAdmin ? '' : 'display:none;' ?>">
                        <svg class="ic" style="color: #f59e0b;">
                            <use href="#i-key" />
                        </svg>
                    </button>
                    <button type="button" class="icon-btn" id="btnInstallHeader" title="Installer l'application" hidden>
                        <svg class="ic">
                            <use href="#i-install" />
                        </svg>
                    </button>
                    <button type="button" class="icon-btn" data-open="inviteModal"
                        title="Inviter / Connecter un appareil" aria-label="Inviter">
                        <svg class="ic">
                            <use href="#i-share" />
                        </svg>
                    </button>
                    <div class="menu-anchor">
                        <button type="button" class="icon-btn" id="btnHeaderMore" aria-haspopup="menu"
                            aria-expanded="false" title="Plus d'options">
                            <svg class="ic">
                                <use href="#i-more" />
                            </svg>
                        </button>
                        <div class="dropdown" id="headerMenu" role="menu">
                            <a href="admin.php" class="dropdown-item" id="menuAdminDashboard"
                                style="<?= $isNelsonAdmin ? '' : 'display:none;' ?>"><svg class="ic"
                                    style="color: #10b981;">
                                    <use href="#i-shield" />
                                </svg> Tableau de bord Admin</a>
                            <button type="button" class="dropdown-item" id="menuAdminPublicCode"
                                style="<?= $isNelsonAdmin ? '' : 'display:none;' ?>"><svg class="ic"
                                    style="color: #f59e0b;">
                                    <use href="#i-key" />
                                </svg> Code Public (Nelson Pro)</button>
                            <button type="button" class="dropdown-item" id="menuSearchChat"><svg class="ic">
                                    <use href="#i-search" />
                                </svg> Rechercher dans le chat</button>
                            <button type="button" class="dropdown-item" id="menuStarred"><svg class="ic">
                                    <use href="#i-star" />
                                </svg> Messages favoris</button>
                            <button type="button" class="dropdown-item" data-open="inviteModal"><svg class="ic">
                                    <use href="#i-qr" />
                                </svg> Connecter un appareil</button>
                            <button type="button" class="dropdown-item" id="menuCopyLink"><svg class="ic">
                                    <use href="#i-link" />
                                </svg> Copier le lien du salon</button>
                            <button type="button" class="dropdown-item" data-open="membersModal"><svg class="ic">
                                    <use href="#i-users" />
                                </svg> Membres <span class="dropdown-badge" id="menuOnlineCount">1</span></button>
                            <button type="button" class="dropdown-item" id="menuToggleSound"><svg class="ic"
                                    id="menuSoundIcon">
                                    <use href="#i-bell" />
                                </svg> <span id="menuSoundText">Couper les sons</span></button>
                            <button type="button" class="dropdown-item" data-open="settingsModal"><svg class="ic">
                                    <use href="#i-palette" />
                                </svg> Thème & fond d'écran</button>
                            <button type="button" class="dropdown-item" id="menuInstall" hidden><svg class="ic">
                                    <use href="#i-install" />
                                </svg> Installer OpenChat</button>
                            <div class="dropdown-sep"></div>
                            <button type="button" class="dropdown-item danger" id="menuLeave"><svg class="ic">
                                    <use href="#i-logout" />
                                </svg> Quitter ce salon</button>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Multi-Select Action Bar (WhatsApp style) -->
            <div class="select-bar" id="selectBar" hidden>
                <button type="button" class="icon-btn" id="btnSelCancel" aria-label="Annuler la sélection" title="Annuler">
                    <svg class="ic"><use href="#i-x" /></svg>
                </button>
                <span class="select-bar-count" id="selectBarCount">0</span>
                <div class="select-bar-actions">
                    <button type="button" class="icon-btn" id="btnSelForward" title="Transférer vers un salon" aria-label="Transférer">
                        <svg class="ic"><use href="#i-forward" /></svg>
                    </button>
                    <button type="button" class="icon-btn" id="btnSelCopy" title="Copier" aria-label="Copier">
                        <svg class="ic"><use href="#i-copy" /></svg>
                    </button>
                    <button type="button" class="icon-btn" id="btnSelShare" title="Partager" aria-label="Partager">
                        <svg class="ic"><use href="#i-share" /></svg>
                    </button>
                    <button type="button" class="icon-btn" id="btnSelDownload" title="Télécharger les fichiers" aria-label="Télécharger">
                        <svg class="ic"><use href="#i-download" /></svg>
                    </button>
                    <button type="button" class="icon-btn select-bar-danger" id="btnSelDelete" title="Supprimer" aria-label="Supprimer">
                        <svg class="ic"><use href="#i-trash" /></svg>
                    </button>
                </div>
            </div>

            <!-- In-Chat Search Bar -->
            <div class="chat-search-bar" id="chatSearchBar" hidden>
                <svg class="ic ic-sm muted"><use href="#i-search" /></svg>
                <input type="search" id="chatSearchInput" placeholder="Rechercher un message…" autocomplete="off">
                <span class="chat-search-count" id="chatSearchCount"></span>
                <button type="button" class="icon-btn icon-btn-sm" id="btnSearchPrev" aria-label="Précédent" title="Précédent">
                    <svg class="ic ic-sm"><use href="#i-chevron-up" /></svg>
                </button>
                <button type="button" class="icon-btn icon-btn-sm" id="btnSearchNext" aria-label="Suivant" title="Suivant">
                    <svg class="ic ic-sm"><use href="#i-chevron-down" /></svg>
                </button>
                <button type="button" class="icon-btn icon-btn-sm" id="btnSearchClose" aria-label="Fermer la recherche" title="Fermer">
                    <svg class="ic ic-sm"><use href="#i-x" /></svg>
                </button>
            </div>

            <!-- Active Group Voice Call Banner -->
            <div class="call-banner" id="callBanner" hidden>
                <span class="call-banner-pulse"></span>
                <svg class="ic ic-sm">
                    <use href="#i-phone-call" />
                </svg>
                <span class="call-banner-text" id="callBannerText">Appel vocal en cours</span>
                <button type="button" class="btn btn-primary btn-xs" id="btnJoinCallBanner">Rejoindre</button>
            </div>

            <div class="notif-banner" id="notifBanner" hidden>
                <svg class="ic">
                    <use href="#i-bell" />
                </svg>
                <span><strong>Ne ratez rien.</strong> Activez les notifications pour ce salon.</span>
                <button type="button" class="btn btn-primary btn-xs" id="btnAllowNotif">Activer</button>
                <button type="button" class="icon-btn icon-btn-sm" id="btnDismissNotif" aria-label="Plus tard"><svg
                        class="ic ic-sm">
                        <use href="#i-x" />
                    </svg></button>
            </div>

            <div class="chat-body" id="chatScroll">
                <div class="chat-inner">
                    <div class="load-older" id="loadOlder" hidden><span class="spinner"></span></div>

                    <?php if ($isPublicRoom): ?>
                        <div class="pinned-note" id="publicNote">
                            <svg class="ic ic-sm">
                                <use href="#i-globe" />
                            </svg>
                            <span>Salon public : tout le monde voit ces messages. Pour un échange confidentiel, <button
                                    type="button" class="link-btn" data-open="roomModal" data-tab="create">créez un salon
                                    privé</button>.</span>
                        </div>
                    <?php elseif ($isRoomProtected): ?>
                        <div class="pinned-note">
                            <svg class="ic ic-sm">
                                <use href="#i-lock" />
                            </svg>
                            <span>Salon privé protégé : accessible uniquement avec son lien. Historique conservé grâce aux
                                membres inscrits.</span>
                        </div>
                    <?php else: ?>
                        <div class="pinned-note">
                            <svg class="ic ic-sm">
                                <use href="#i-clock" />
                            </svg>
                            <span>Salon invité éphémère : sans compte inscrit, les messages sont vidés automatiquement après
                                <?= (int) Config::MESSAGE_RETENTION_HOURS ?> h.</span>
                        </div>
                    <?php endif; ?>

                    <div class="empty-state" id="emptyState" hidden>
                        <div class="empty-art" aria-hidden="true">
                            <span class="empty-bubble b1"></span>
                            <span class="empty-bubble b2"></span>
                            <span class="empty-bubble b3"></span>
                        </div>
                        <h2>C'est calme ici…</h2>
                        <p>Envoyez un message, un vocal, une photo ou un fichier. Ou connectez votre téléphone en
                            scannant un QR code.</p>
                        <div class="empty-actions">
                            <button type="button" class="btn btn-primary" data-open="inviteModal"><svg class="ic ic-sm">
                                    <use href="#i-qr" />
                                </svg> Connecter un appareil</button>
                            <button type="button" class="btn btn-soft" data-open="inviteModal"><svg class="ic ic-sm">
                                    <use href="#i-share" />
                                </svg> Inviter</button>
                        </div>
                    </div>

                    <div class="messages" id="messages" role="log" aria-live="polite"></div>

                    <div class="typing-row" id="typingRow" hidden>
                        <div class="typing-bubble"><span></span><span></span><span></span></div>
                        <span class="typing-label" id="typingLabel"></span>
                    </div>
                </div>
            </div>

            <button type="button" class="fab-scroll" id="btnScrollBottom" aria-label="Aller aux derniers messages">
                <svg class="ic">
                    <use href="#i-chevron-down" />
                </svg>
                <span class="fab-badge" id="unreadBadge" hidden>0</span>
            </button>

            <div class="dropzone" id="dropzone">
                <div class="dropzone-card">
                    <svg class="ic ic-xl">
                        <use href="#i-download" />
                    </svg>
                    <strong>Déposez pour envoyer</strong>
                    <span>Photos, vidéos, audios, documents… jusqu'à <?= (int) Config::MAX_FILE_SIZE_MB ?> Mo</span>
                </div>
            </div>

            <!-- ============================ COMPOSER ============================ -->
            <footer class="composer" id="composer">
                <div class="composer-panel emoji-panel" id="emojiPanel" hidden></div>

                <div class="composer-panel attach-menu" id="attachMenu" hidden>
                    <button type="button" class="attach-item" data-pick="media">
                        <span class="attach-icon a-violet"><svg class="ic">
                                <use href="#i-image" />
                            </svg></span><span>Galerie</span>
                    </button>
                    <button type="button" class="attach-item" data-pick="camera">
                        <span class="attach-icon a-pink"><svg class="ic">
                                <use href="#i-camera" />
                            </svg></span><span>Caméra</span>
                    </button>
                    <button type="button" class="attach-item" data-pick="doc">
                        <span class="attach-icon a-blue"><svg class="ic">
                                <use href="#i-file" />
                            </svg></span><span>Document</span>
                    </button>
                    <button type="button" class="attach-item" data-pick="audio">
                        <span class="attach-icon a-orange"><svg class="ic">
                                <use href="#i-music" />
                            </svg></span><span>Audio</span>
                    </button>
                </div>

                <div class="reply-bar" id="replyBar" hidden>
                    <svg class="ic ic-sm accent">
                        <use href="#i-reply" />
                    </svg>
                    <div class="reply-bar-body">
                        <div class="reply-bar-name" id="replyBarName"></div>
                        <div class="reply-bar-text" id="replyBarText"></div>
                    </div>
                    <button type="button" class="icon-btn icon-btn-sm" id="btnCancelReply"
                        aria-label="Annuler la réponse"><svg class="ic ic-sm">
                            <use href="#i-x" />
                        </svg></button>
                </div>

                <div class="reply-bar edit-bar" id="editBar" hidden>
                    <svg class="ic ic-sm accent">
                        <use href="#i-edit" />
                    </svg>
                    <div class="reply-bar-body">
                        <div class="reply-bar-name">Modifier le message</div>
                        <div class="reply-bar-text" id="editBarText"></div>
                    </div>
                    <button type="button" class="icon-btn icon-btn-sm" id="btnCancelEdit"
                        aria-label="Annuler la modification"><svg class="ic ic-sm">
                            <use href="#i-x" />
                        </svg></button>
                </div>

                <div class="composer-row" id="composerRow">
                    <div class="composer-box" id="composerBox">
                        <button type="button" class="icon-btn composer-btn" id="btnEmoji"
                            aria-label="Emojis et stickers" title="Emojis et stickers">
                            <svg class="ic">
                                <use href="#i-smile" />
                            </svg>
                        </button>
                        <textarea id="messageInput" rows="1" placeholder="Message" aria-label="Écrire un message"
                            enterkeyhint="send" autocomplete="off"></textarea>
                        <button type="button" class="icon-btn composer-btn" id="btnAttach"
                            aria-label="Joindre un fichier" title="Joindre (photos, vidéos, documents)">
                            <svg class="ic">
                                <use href="#i-paperclip" />
                            </svg>
                        </button>
                        <button type="button" class="icon-btn composer-btn" id="btnCamera"
                            aria-label="Prendre une photo" title="Caméra">
                            <svg class="ic">
                                <use href="#i-camera" />
                            </svg>
                        </button>

                        <!-- Hold-to-record overlay (inside the pill) -->
                        <div class="rec-hold" id="recHold" aria-live="polite">
                            <span class="rec-dot"></span>
                            <span class="rec-time" id="recHoldTime">0:00</span>
                            <span class="rec-slide" id="recSlide"><svg class="ic ic-sm">
                                    <use href="#i-chevron-left" />
                                </svg> Glisser pour annuler</span>
                        </div>
                    </div>

                    <button type="button" class="action-btn" id="btnAction" aria-label="Enregistrer un vocal"
                        data-mode="mic">
                        <svg class="ic ic-mic">
                            <use href="#i-mic" />
                        </svg>
                        <svg class="ic ic-send">
                            <use href="#i-send" />
                        </svg>
                    </button>

                    <div class="rec-lock" id="recLock" aria-hidden="true">
                        <svg class="ic ic-sm">
                            <use href="#i-lock" />
                        </svg>
                        <svg class="ic ic-xs rec-lock-arrow">
                            <use href="#i-chevron-up" />
                        </svg>
                    </div>
                </div>

                <!-- Locked (hands-free) recording bar -->
                <div class="rec-locked" id="recLocked" hidden>
                    <button type="button" class="icon-btn rec-trash" id="btnRecDelete"
                        aria-label="Supprimer l'enregistrement" title="Supprimer">
                        <svg class="ic">
                            <use href="#i-trash" />
                        </svg>
                    </button>
                    <div class="rec-live">
                        <span class="rec-dot"></span>
                        <span class="rec-time" id="recLockedTime">0:00</span>
                        <canvas class="rec-canvas" id="recCanvas"></canvas>
                    </div>
                    <button type="button" class="icon-btn rec-pause" id="btnRecPause" aria-label="Pause" title="Pause">
                        <svg class="ic">
                            <use href="#i-pause" />
                        </svg>
                    </button>
                    <button type="button" class="action-btn is-send" id="btnRecSend" aria-label="Envoyer le vocal">
                        <svg class="ic ic-send">
                            <use href="#i-send" />
                        </svg>
                    </button>
                </div>

                <input type="file" id="inputMedia" accept="image/*,video/*" multiple hidden>
                <input type="file" id="inputCamera" accept="image/*" capture="environment" hidden>
                <input type="file" id="inputDoc" multiple hidden>
                <input type="file" id="inputAudio" accept="audio/*" multiple hidden>
            </footer>
        </main>
    </div>

    <!-- ============================ MEDIA PREVIEW SHEET ============================ -->
    <div class="sheet media-sheet" id="mediaSheet" role="dialog" aria-modal="true" aria-label="Envoyer des fichiers"
        hidden>
        <div class="media-sheet-top">
            <button type="button" class="icon-btn" id="btnMediaClose" aria-label="Annuler"><svg class="ic">
                    <use href="#i-x" />
                </svg></button>
            <div class="media-sheet-title" id="mediaSheetTitle">Envoyer</div>
            <button type="button" class="hd-toggle" id="btnHdToggle" aria-pressed="false"
                title="Envoyer les photos en qualité originale">
                <svg class="ic">
                    <use href="#i-hd" />
                </svg>
            </button>
            <button type="button" class="icon-btn" id="btnMediaRemove" aria-label="Retirer cet élément"
                title="Retirer"><svg class="ic">
                    <use href="#i-trash" />
                </svg></button>
        </div>
        <div class="media-stage" id="mediaStage"></div>
        <div class="media-sheet-bottom">
            <div class="media-thumbs" id="mediaThumbs"></div>
            <div class="media-caption-row">
                <div class="media-caption-box">
                    <input type="text" id="mediaCaption" placeholder="Ajouter une légende…" maxlength="2000"
                        enterkeyhint="send" autocomplete="off">
                </div>
                <button type="button" class="action-btn is-send" id="btnMediaSend" aria-label="Envoyer">
                    <svg class="ic ic-send">
                        <use href="#i-send" />
                    </svg>
                    <span class="send-count" id="mediaSendCount">1</span>
                </button>
            </div>
        </div>
    </div>

    <!-- ============================ LIGHTBOX ============================ -->
    <div class="lightbox" id="lightbox" role="dialog" aria-modal="true" aria-label="Visionneuse" hidden>
        <div class="lightbox-top">
            <button type="button" class="icon-btn" id="btnLbClose" aria-label="Fermer"><svg class="ic">
                    <use href="#i-arrow-left" />
                </svg></button>
            <div class="lightbox-info">
                <div class="lightbox-title" id="lbTitle"></div>
                <div class="lightbox-sub" id="lbSub"></div>
            </div>
            <button type="button" class="icon-btn" id="btnLbShare" title="Partager" aria-label="Partager"><svg
                    class="ic">
                    <use href="#i-share" />
                </svg></button>
            <button type="button" class="icon-btn" id="btnLbDownload" title="Télécharger" aria-label="Télécharger"><svg
                    class="ic">
                    <use href="#i-download" />
                </svg></button>
        </div>
        <div class="lightbox-stage" id="lbStage"></div>
        <button type="button" class="lb-nav lb-prev" id="btnLbPrev" aria-label="Précédent"><svg class="ic">
                <use href="#i-chevron-left" />
            </svg></button>
        <button type="button" class="lb-nav lb-next" id="btnLbNext" aria-label="Suivant"><svg class="ic">
                <use href="#i-chevron-right" />
            </svg></button>
        <div class="lightbox-bottom">
            <div class="lightbox-caption" id="lbCaption"></div>
            <div class="lightbox-counter" id="lbCounter"></div>
        </div>
    </div>

    <!-- ============================ MESSAGE CONTEXT MENU ============================ -->
    <div class="ctx-backdrop" id="ctxBackdrop" hidden>
        <div class="ctx-menu" id="ctxMenu" role="menu">
            <div class="ctx-reactions" id="ctxReactions">
                <button type="button" data-emoji="❤️">❤️</button>
                <button type="button" data-emoji="👍">👍</button>
                <button type="button" data-emoji="😂">😂</button>
                <button type="button" data-emoji="😮">😮</button>
                <button type="button" data-emoji="😢">😢</button>
                <button type="button" data-emoji="🙏">🙏</button>
                <button type="button" data-emoji="🔥">🔥</button>
            </div>
            <div class="ctx-actions">
                <button type="button" class="ctx-item" data-ctx="reply"><svg class="ic">
                        <use href="#i-reply" />
                    </svg> Répondre</button>
                <button type="button" class="ctx-item" data-ctx="select"><svg class="ic">
                        <use href="#i-check-check" />
                    </svg> Sélectionner</button>
                <button type="button" class="ctx-item" data-ctx="forward"><svg class="ic">
                        <use href="#i-forward" />
                    </svg> Transférer vers…</button>
                <button type="button" class="ctx-item" data-ctx="star"><svg class="ic">
                        <use href="#i-star" />
                    </svg> <span id="ctxStarLabel">Ajouter aux favoris</span></button>
                <button type="button" class="ctx-item" data-ctx="edit"><svg class="ic">
                        <use href="#i-edit" />
                    </svg> Modifier</button>
                <button type="button" class="ctx-item" data-ctx="copy"><svg class="ic">
                        <use href="#i-copy" />
                    </svg> <span id="ctxCopyLabel">Copier</span></button>
                <button type="button" class="ctx-item" data-ctx="share"><svg class="ic">
                        <use href="#i-forward" />
                    </svg> Partager…</button>
                <button type="button" class="ctx-item" data-ctx="download"><svg class="ic">
                        <use href="#i-download" />
                    </svg> Télécharger</button>
                <button type="button" class="ctx-item" data-ctx="open"><svg class="ic">
                        <use href="#i-external" />
                    </svg> Ouvrir</button>
                <button type="button" class="ctx-item ctx-item-danger" data-ctx="delete"><svg class="ic">
                        <use href="#i-trash" />
                    </svg> Supprimer</button>
            </div>
        </div>
    </div>

    <!-- ============================ MODALS ============================ -->

    <!-- Create / join room -->
    <div class="modal" id="roomModal" role="dialog" aria-modal="true" aria-labelledby="roomModalTitle" hidden>
        <div class="modal-card">
            <div class="modal-grabber"></div>
            <div class="modal-head">
                <h2 id="roomModalTitle">Salons privés</h2>
                <button type="button" class="icon-btn" data-close aria-label="Fermer"><svg class="ic">
                        <use href="#i-x" />
                    </svg></button>
            </div>
            <div class="segmented" role="tablist">
                <button type="button" class="segment active" data-tab-btn="create" role="tab">Créer</button>
                <button type="button" class="segment" data-tab-btn="join" role="tab">Rejoindre</button>
            </div>

            <div class="tab-pane" data-tab-pane="create">
                <p class="modal-text">Un salon privé est accessible uniquement via son lien ou son code. Idéal pour
                    transférer entre vos appareils ou discuter à deux.</p>
                <button type="button" class="btn btn-primary btn-lg btn-block" id="btnInstantRoom">
                    <svg class="ic">
                        <use href="#i-sparkles" />
                    </svg> Générer un salon instantané
                </button>
                <div class="divider-text"><span>ou choisir un nom</span></div>
                <form id="formCustomRoom" class="inline-form" autocomplete="off">
                    <div class="field">
                        <span class="field-prefix">#</span>
                        <input type="text" id="customRoomInput" placeholder="mon-transfert-pc" maxlength="50" required
                            pattern="[A-Za-z0-9_\-]+" title="Lettres, chiffres, - et _ uniquement">
                    </div>
                    <button type="submit" class="btn btn-soft">Créer</button>
                </form>
            </div>

            <div class="tab-pane" data-tab-pane="join" hidden>
                <p class="modal-text">Entrez le code du salon qui vous a été partagé (ex : <code>swift-drop-42</code>).
                </p>
                <form id="formJoinRoom" class="inline-form" autocomplete="off">
                    <div class="field">
                        <span class="field-prefix">#</span>
                        <input type="text" id="joinRoomInput" placeholder="swift-drop-42" maxlength="50" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Rejoindre</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Invite / connect device -->
    <div class="modal" id="inviteModal" role="dialog" aria-modal="true" aria-labelledby="inviteModalTitle" hidden>
        <div class="modal-card">
            <div class="modal-grabber"></div>
            <div class="modal-head">
                <h2 id="inviteModalTitle">Inviter dans ce salon</h2>
                <button type="button" class="icon-btn" data-close aria-label="Fermer"><svg class="ic">
                        <use href="#i-x" />
                    </svg></button>
            </div>

            <div class="invite-qr">
                <div class="qr-frame">
                    <div id="qrCode"></div>
                </div>
                <div class="qr-text">
                    <strong>Scannez avec votre téléphone</strong>
                    <span>Ouvrez l'appareil photo et visez le code : vous rejoignez ce salon instantanément.</span>
                    <span class="qr-status" id="qrStatus"><span class="online-dot"></span> En attente du scan…</span>
                </div>
            </div>

            <div class="link-box">
                <svg class="ic ic-sm muted">
                    <use href="#i-link" />
                </svg>
                <input type="text" id="inviteLink" readonly value="<?= $e($shareUrl) ?>" aria-label="Lien du salon">
                <button type="button" class="btn btn-soft btn-sm" id="btnCopyInvite">Copier</button>
            </div>

            <div class="share-grid">
                <button type="button" class="share-target" id="btnNativeShare" hidden>
                    <span class="share-icon s-primary"><svg class="ic">
                            <use href="#i-share" />
                        </svg></span><span>Partager…</span>
                </button>
                <a class="share-target" id="shareWhatsapp" target="_blank" rel="noopener">
                    <span class="share-icon s-whatsapp"><svg class="ic">
                            <use href="#i-message" />
                        </svg></span><span>WhatsApp</span>
                </a>
                <a class="share-target" id="shareTelegram" target="_blank" rel="noopener">
                    <span class="share-icon s-telegram"><svg class="ic">
                            <use href="#i-plane" />
                        </svg></span><span>Telegram</span>
                </a>
                <a class="share-target" id="shareSms">
                    <span class="share-icon s-sms"><svg class="ic">
                            <use href="#i-sms" />
                        </svg></span><span>SMS</span>
                </a>
                <a class="share-target" id="shareEmail">
                    <span class="share-icon s-mail"><svg class="ic">
                            <use href="#i-mail" />
                        </svg></span><span>E-mail</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Settings -->
    <div class="modal" id="settingsModal" role="dialog" aria-modal="true" aria-labelledby="settingsModalTitle" hidden>
        <div class="modal-card modal-wide">
            <div class="modal-grabber"></div>
            <div class="modal-head">
                <h2 id="settingsModalTitle">Personnalisation</h2>
                <button type="button" class="icon-btn" data-close aria-label="Fermer"><svg class="ic">
                        <use href="#i-x" />
                    </svg></button>
            </div>

            <div class="modal-scroll">
                <section class="settings-section">
                    <h3>Profil</h3>
                    <div class="profile-edit">
                        <div class="profile-avatar-picker">
                            <span class="avatar avatar-lg" id="settingsAvatar">?</span>
                            <button type="button" class="avatar-edit-badge" id="btnChangeAvatar"
                                title="Changer ma photo" aria-label="Changer ma photo">
                                <svg class="ic ic-xs">
                                    <use href="#i-camera" />
                                </svg>
                            </button>
                            <input type="file" id="inputAvatarPhoto" accept="image/*" hidden>
                        </div>
                        <div class="profile-edit-fields">
                            <label class="field">
                                <input type="text" id="settingsName" maxlength="24" placeholder="Votre pseudo"
                                    autocomplete="nickname">
                            </label>
                            <label class="field" style="margin-top: 8px;">
                                <input type="text" id="settingsBio" maxlength="100"
                                    placeholder="Votre statut / bio (ex: Disponible)">
                            </label>
                            <div
                                style="display:flex; align-items:center; justify-content:space-between; gap:8px; margin-top:8px;">
                                <div class="swatches" id="avatarSwatches">
                                    <button type="button" class="swatch" data-color="#10b981" style="--c:#10b981"
                                        aria-label="Émeraude"></button>
                                    <button type="button" class="swatch" data-color="#3b82f6" style="--c:#3b82f6"
                                        aria-label="Bleu"></button>
                                    <button type="button" class="swatch" data-color="#8b5cf6" style="--c:#8b5cf6"
                                        aria-label="Violet"></button>
                                    <button type="button" class="swatch" data-color="#ec4899" style="--c:#ec4899"
                                        aria-label="Rose"></button>
                                    <button type="button" class="swatch" data-color="#f59e0b" style="--c:#f59e0b"
                                        aria-label="Ambre"></button>
                                    <button type="button" class="swatch" data-color="#06b6d4" style="--c:#06b6d4"
                                        aria-label="Cyan"></button>
                                    <button type="button" class="swatch" data-color="#ef4444" style="--c:#ef4444"
                                        aria-label="Rouge"></button>
                                </div>
                                <button type="button" class="btn btn-ghost btn-xs" id="btnRemoveAvatar" hidden>Retirer
                                    photo</button>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="settings-section">
                    <h3>Thème</h3>
                    <div class="segmented segmented-icons" id="themeSegment">
                        <button type="button" class="segment" data-theme-opt="auto"><svg class="ic ic-sm">
                                <use href="#i-monitor" />
                            </svg> Auto</button>
                        <button type="button" class="segment" data-theme-opt="light"><svg class="ic ic-sm">
                                <use href="#i-sun" />
                            </svg> Clair</button>
                        <button type="button" class="segment" data-theme-opt="dark"><svg class="ic ic-sm">
                                <use href="#i-moon" />
                            </svg> Sombre</button>
                    </div>
                </section>

                <section class="settings-section">
                    <h3>Fond d'écran</h3>
                    <div class="wallpapers" id="wallpaperGrid">
                        <button type="button" class="wallpaper" data-wp="default"><span
                                class="wp wp-default"></span><span>Classique</span></button>
                        <button type="button" class="wallpaper" data-wp="doodle"><span
                                class="wp wp-doodle"></span><span>Doodle</span></button>
                        <button type="button" class="wallpaper" data-wp="aurora"><span
                                class="wp wp-aurora"></span><span>Aurore</span></button>
                        <button type="button" class="wallpaper" data-wp="sunset"><span
                                class="wp wp-sunset"></span><span>Crépuscule</span></button>
                        <button type="button" class="wallpaper" data-wp="midnight"><span
                                class="wp wp-midnight"></span><span>Océan</span></button>
                        <button type="button" class="wallpaper" data-wp="oled"><span
                                class="wp wp-oled"></span><span>Uni</span></button>
                    </div>
                </section>

                <section class="settings-section">
                    <h3>Couleur de vos bulles</h3>
                    <div class="swatches swatches-lg" id="bubbleSwatches">
                        <button type="button" class="swatch" data-bubble="#059669" style="--c:#059669"
                            aria-label="Émeraude"></button>
                        <button type="button" class="swatch" data-bubble="#2563eb" style="--c:#2563eb"
                            aria-label="Saphir"></button>
                        <button type="button" class="swatch" data-bubble="#7c3aed" style="--c:#7c3aed"
                            aria-label="Violet"></button>
                        <button type="button" class="swatch" data-bubble="#db2777" style="--c:#db2777"
                            aria-label="Fuchsia"></button>
                        <button type="button" class="swatch" data-bubble="#0891b2" style="--c:#0891b2"
                            aria-label="Cyan"></button>
                        <button type="button" class="swatch" data-bubble="#ea580c" style="--c:#ea580c"
                            aria-label="Orange"></button>
                        <button type="button" class="swatch" data-bubble="#334155" style="--c:#334155"
                            aria-label="Ardoise"></button>
                    </div>
                </section>

                <section class="settings-section">
                    <h3>Notifications</h3>
                    <label class="switch-row">
                        <span><svg class="ic ic-sm">
                                <use href="#i-volume" />
                            </svg> Sons des messages</span>
                        <input type="checkbox" class="switch" id="settingsSound">
                    </label>
                    <label class="switch-row">
                        <span><svg class="ic ic-sm">
                                <use href="#i-reply" />
                            </svg> Entrée pour envoyer</span>
                        <input type="checkbox" class="switch" id="settingsEnterSend">
                    </label>
                    <button type="button" class="btn btn-soft btn-sm" id="btnSettingsNotif" hidden><svg
                            class="ic ic-sm">
                            <use href="#i-bell" />
                        </svg> Activer les notifications</button>
                </section>
            </div>

            <div class="modal-foot">
                <button type="button" class="btn btn-primary btn-block" id="btnSaveSettings">Enregistrer</button>
            </div>
        </div>
    </div>

    <!-- Members -->
    <div class="modal" id="membersModal" role="dialog" aria-modal="true" aria-labelledby="membersModalTitle" hidden>
        <div class="modal-card">
            <div class="modal-grabber"></div>
            <div class="modal-head">
                <h2 id="membersModalTitle">Membres du salon</h2>
                <button type="button" class="icon-btn" data-close aria-label="Fermer"><svg class="ic">
                        <use href="#i-x" />
                    </svg></button>
            </div>
            <div class="room-card">
                <span
                    class="room-avatar room-avatar-lg <?= $isPublicRoom ? 'room-avatar-public' : ($isDmRoom ? 'room-avatar-dm' : '') ?>"
                    id="membersRoomAvatar" <?= ($isDmRoom && $dmTargetUser) ? ' style="background-color:' . $e($dmTargetUserColor) . '"' : '' ?>>
                    <?php if ($isPublicRoom): ?><svg class="ic">
                            <use href="#i-globe" />
                        </svg><?php elseif ($isDmRoom): ?><?= $dmTargetUser ? $e(strtoupper(mb_substr($dmTargetUser, 0, 2))) : '<svg class="ic"><use href="#i-user"/></svg>' ?><?php else: ?><?= $e(strtoupper(mb_substr($roomCode, 0, 2))) ?><?php endif; ?>
                </span>
                <div>
                    <div class="room-card-title"><?= $e($roomDisplayTitle) ?></div>
                    <div class="room-card-sub" id="membersCountText">—</div>
                </div>
            </div>

            <div class="form-group" style="margin: 12px 0 10px; position: relative;">
                <input type="search" id="memberSearchInput" class="input input-sm"
                    placeholder="Rechercher un membre ou un utilisateur…" style="padding-left: 36px;"
                    autocomplete="off">
                <svg class="ic ic-sm"
                    style="position: absolute; left: 10px; top: 50%; transform: translateY(-50%); opacity: 0.6; pointer-events: none;">
                    <use href="#i-search" />
                </svg>
            </div>

            <div class="members-list" id="membersList"></div>
            <div class="modal-actions">
                <button type="button" class="btn btn-danger-soft" id="btnLeaveRoom"><svg class="ic ic-sm">
                        <use href="#i-logout" />
                    </svg> Quitter</button>
                <button type="button" class="btn btn-primary" data-open="inviteModal"><svg class="ic ic-sm">
                        <use href="#i-share" />
                    </svg> Inviter</button>
            </div>
        </div>
    </div>

    <!-- ============================ USER PROFILE / DM CARD ============================ -->
    <div class="modal" id="userCardModal" role="dialog" aria-modal="true" aria-labelledby="userCardName" hidden>
        <div class="modal-card" style="text-align: center; max-width: 380px;">
            <div class="modal-grabber"></div>
            <div class="modal-head" style="justify-content: flex-end; margin-bottom: 0;">
                <button type="button" class="icon-btn" data-close aria-label="Fermer"><svg class="ic">
                        <use href="#i-x" />
                    </svg></button>
            </div>
            <div style="margin-top: -6px;">
                <span class="avatar" id="userCardAvatar"
                    style="width: 72px; height: 72px; font-size: 1.7rem; margin: 0 auto 12px; display: flex; align-items: center; justify-content: center; box-shadow: 0 4px 18px rgba(0,0,0,0.18);"></span>
                <h3 id="userCardName"
                    style="font-size: 1.25rem; font-weight: 800; margin: 0 0 4px; display: flex; align-items: center; justify-content: center; gap: 6px;">
                </h3>
                <div id="userCardStatus" style="font-size: 0.88rem; color: var(--text-2); margin-bottom: 16px;"></div>
            </div>

            <div style="display: flex; flex-direction: column; gap: 8px; margin-top: 6px;">
                <button type="button" class="btn btn-primary btn-block" id="btnUserCardDm">
                    <svg class="ic ic-sm">
                        <use href="#i-chat-plus" />
                    </svg>
                    <span>Écrire en privé</span>
                </button>
                <button type="button" class="btn btn-soft btn-block" id="btnUserCardMention">
                    <span>@ Mentionner dans ce salon</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Share target: content received from another app -->
    <div class="modal" id="shareModal" role="dialog" aria-modal="true" aria-labelledby="shareModalTitle" hidden>
        <div class="modal-card">
            <div class="modal-grabber"></div>
            <div class="modal-head">
                <h2 id="shareModalTitle">Partager dans OpenChat</h2>
                <button type="button" class="icon-btn" data-close aria-label="Fermer"><svg class="ic">
                        <use href="#i-x" />
                    </svg></button>
            </div>
            <div class="share-preview" id="sharePreview"></div>
            <div class="room-list-label">Envoyer dans…</div>
            <div class="share-rooms" id="shareRooms"></div>
            <button type="button" class="btn btn-soft btn-block" id="btnShareNewRoom"><svg class="ic ic-sm">
                    <use href="#i-sparkles" />
                </svg> Nouveau salon privé</button>
        </div>
    </div>

    <!-- Auth modal: Login / Register -->
    <div class="modal" id="authModal" role="dialog" aria-modal="true" aria-labelledby="authModalTitle" hidden>
        <div class="modal-card">
            <div class="modal-grabber"></div>
            <div class="modal-head">
                <h2 id="authModalTitle">Mon Compte</h2>
                <button type="button" class="icon-btn" data-close aria-label="Fermer"><svg class="ic">
                        <use href="#i-x" />
                    </svg></button>
            </div>

            <div class="auth-banner" id="authBanner"
                style="display:none; padding: 10px 14px; background: rgba(56, 189, 248, 0.12); border: 1px solid rgba(56, 189, 248, 0.3); border-radius: 12px; margin-bottom: 12px; font-size: 0.88rem; color: #38bdf8;">
                🔒 <strong>Compte requis</strong> : Un compte gratuit est nécessaire pour créer et rejoindre des salons
                privés.
            </div>

            <div id="authLoggedSection" style="display:none;">
                <div
                    style="display: flex; align-items: center; gap: 14px; padding: 16px; background: var(--bg-hover); border-radius: 14px; margin-bottom: 16px;">
                    <span class="avatar avatar-lg" id="authLoggedAvatar"
                        style="width: 52px; height: 52px; font-size: 1.4rem;">?</span>
                    <div style="flex: 1; min-width: 0;">
                        <div style="font-weight: 700; font-size: 1.1rem;" id="authLoggedUsername">Utilisateur</div>
                        <div style="color: var(--text-muted); font-size: 0.82rem;" id="authLoggedEmail">Compte actif
                        </div>
                    </div>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn btn-soft" data-close>Fermer</button>
                    <button type="button" class="btn btn-danger-soft" id="btnAuthLogout"><svg class="ic ic-sm">
                            <use href="#i-logout" />
                        </svg> Se déconnecter</button>
                </div>
            </div>

            <div id="authFormSection">
                <div class="segmented" role="tablist">
                    <button type="button" class="segment active" id="tabAuthLogin" data-auth-tab="login"
                        role="tab">Connexion</button>
                    <button type="button" class="segment" id="tabAuthRegister" data-auth-tab="register" role="tab">Créer
                        un compte</button>
                </div>

                <form id="formAuth" autocomplete="on" style="margin-top: 14px;">
                    <div class="form-group">
                        <label for="authUsername" id="labelAuthUsername">Nom d'utilisateur</label>
                        <input type="text" id="authUsername" class="input" placeholder="Votre pseudo" required
                            autocomplete="username" minlength="3" maxlength="30">
                    </div>

                    <div class="form-group" id="groupAuthEmail" style="display:none; margin-top: 10px;">
                        <label for="authEmail">Adresse email <span class="muted">(facultatif)</span></label>
                        <input type="email" id="authEmail" class="input" placeholder="email@exemple.com"
                            autocomplete="email">
                    </div>

                    <div class="form-group" style="margin-top: 10px;">
                        <label for="authPassword">Mot de passe</label>
                        <input type="password" id="authPassword" class="input" placeholder="Au moins 4 caractères"
                            required autocomplete="current-password" minlength="4">
                    </div>

                    <div class="form-group" id="groupAuthColor" style="display:none; margin-top: 12px;">
                        <label>Couleur d'avatar</label>
                        <div class="color-swatches" id="authColorSwatches"
                            style="display:flex; gap: 8px; margin-top: 6px;"></div>
                    </div>

                    <div class="auth-error" id="authError"
                        style="display:none; color: #ef4444; font-size: 0.85rem; margin-top: 10px; font-weight: 500; padding: 6px 10px; background: rgba(239, 68, 68, 0.1); border-radius: 8px;">
                    </div>

                    <div class="modal-actions" style="margin-top: 18px;">
                        <button type="button" class="btn btn-soft" data-close>Annuler</button>
                        <button type="submit" class="btn btn-primary" id="btnSubmitAuth">Se connecter</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ============================ PUBLIC ROOM ACCESS MODAL ============================ -->
    <div class="modal" id="publicAccessModal" role="dialog" aria-modal="true" aria-labelledby="publicAccessTitle"
        <?= $publicAccessRequired ? '' : 'hidden' ?>>
        <div class="modal-card" style="text-align: center; max-width: 420px;">
            <div
                style="width: 58px; height: 58px; border-radius: 50%; background: linear-gradient(135deg, rgba(99, 102, 241, 0.2), rgba(168, 85, 247, 0.25)); border: 1px solid rgba(99, 102, 241, 0.4); display: flex; align-items: center; justify-content: center; margin: 0 auto 14px; color: #818cf8; box-shadow: 0 4px 20px rgba(99, 102, 241, 0.15);">
                <svg class="ic" style="width: 28px; height: 28px;">
                    <use href="#i-shield" />
                </svg>
            </div>
            <h2 id="publicAccessTitle" style="font-size: 1.35rem; font-weight: 800; margin: 0 0 6px;">Salon Public
                Protégé</h2>
            <p class="modal-text"
                style="margin: 0 auto 16px; font-size: 0.92rem; color: var(--text-2); line-height: 1.45;">
                L'accès à ce salon est protégé par un code d'accès. Saisissez le mot de passe pour participer à la
                discussion.
            </p>

            <form id="formPublicAccess" autocomplete="off" style="margin-top: 8px;">
                <div class="form-group" style="position: relative;">
                    <input type="password" id="inputPublicAccess" class="input" placeholder="Mot de passe du salon"
                        required
                        style="padding-right: 42px; text-align: center; font-size: 1.05rem; letter-spacing: 0.05em;"
                        autocomplete="current-password">
                    <button type="button" id="btnTogglePublicPass" class="icon-btn"
                        style="position: absolute; right: 6px; top: 50%; transform: translateY(-50%); opacity: 0.7;"
                        title="Afficher/Masquer">
                        <svg class="ic ic-sm" id="iconTogglePublicPass">
                            <use href="#i-eye" />
                        </svg>
                    </button>
                </div>

                <div class="auth-error" id="publicAccessError"
                    style="display:none; color: #ef4444; font-size: 0.85rem; margin-top: 10px; font-weight: 500; padding: 6px 10px; background: rgba(239, 68, 68, 0.1); border-radius: 8px;">
                </div>

                <div class="modal-actions" style="margin-top: 18px;">
                    <button type="submit" class="btn btn-primary btn-block" id="btnSubmitPublicAccess">
                        <span>Déverrouiller et entrer</span>
                        <svg class="ic ic-sm">
                            <use href="#i-arrow-right" />
                        </svg>
                    </button>
                </div>
            </form>

            <div
                style="margin-top: 18px; padding-top: 14px; border-top: 1px solid var(--border); font-size: 0.85rem; color: var(--text-3);">
                <span>Vous êtes Nelson Pro ?</span>
                <button type="button" class="link-btn" id="btnNelsonLoginLink"
                    style="margin-left: 4px; font-weight: 600; color: var(--accent);">Se connecter sans code</button>
            </div>
        </div>
    </div>

    <!-- ============================ ADMIN PUBLIC CODE MODAL ============================ -->
    <div class="modal" id="adminCodeModal" role="dialog" aria-modal="true" aria-labelledby="adminCodeTitle" hidden>
        <div class="modal-card" style="max-width: 440px;">
            <div class="modal-head">
                <h2 id="adminCodeTitle" style="display: flex; align-items: center; gap: 8px;">
                    <svg class="ic" style="color: #f59e0b;">
                        <use href="#i-key" />
                    </svg>
                    <span>Code d'accès Public</span>
                </h2>
                <button type="button" class="icon-btn" data-close aria-label="Fermer"><svg class="ic">
                        <use href="#i-x" />
                    </svg></button>
            </div>

            <p class="modal-text" style="font-size: 0.88rem; color: var(--text-2); margin-bottom: 14px;">
                Espace administrateur <strong>Nelson Pro</strong> : vous pouvez activer/désactiver la restriction par
                code sur le salon public et définir le code d'accès. Les utilisateurs connectés et vous-même entrez
                toujours librement.
            </p>

            <label class="switch-row"
                style="background: var(--bg-hover); border: 1px solid var(--border); border-radius: 12px; padding: 12px 14px; margin-bottom: 14px;">
                <div>
                    <div style="font-weight: 700; font-size: 0.95rem;">Exiger un code sur le salon public</div>
                    <div style="font-size: 0.8rem; color: var(--text-muted); margin-top: 2px;"
                        id="adminProtectionStatusText">Chargement…</div>
                </div>
                <input type="checkbox" class="switch" id="toggleAdminProtection">
            </label>

            <div id="adminCodeDetailsSection">
                <div
                    style="background: var(--bg-hover); border: 1px solid var(--border); border-radius: 10px; padding: 12px 14px; margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between;">
                    <div>
                        <div
                            style="font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-3); font-weight: 600;">
                            Code actuel</div>
                        <div id="adminCurrentCodeDisplay"
                            style="font-size: 1.15rem; font-weight: 800; color: var(--accent); letter-spacing: 0.05em; margin-top: 2px;">
                            Chargement…</div>
                    </div>
                    <button type="button" class="btn btn-soft btn-xs" id="btnCopyAdminCode" title="Copier le code">
                        <svg class="ic ic-sm">
                            <use href="#i-copy" />
                        </svg> <span>Copier</span>
                    </button>
                </div>

                <form id="formAdminSetCode" autocomplete="off">
                    <div class="form-group">
                        <label for="inputAdminNewCode">Nouveau code d'accès</label>
                        <input type="text" id="inputAdminNewCode" class="input" placeholder="Ex: openchat2026" required
                            minlength="3" style="font-size: 1rem; font-weight: 600;">
                    </div>

                    <div class="auth-error" id="adminCodeError"
                        style="display:none; color: #ef4444; font-size: 0.85rem; margin-top: 8px; font-weight: 500; padding: 6px 10px; background: rgba(239, 68, 68, 0.1); border-radius: 8px;">
                    </div>

                    <div class="modal-actions" style="margin-top: 16px;">
                        <button type="button" class="btn btn-soft" data-close>Fermer</button>
                        <button type="submit" class="btn btn-primary" id="btnSubmitAdminCode">
                            <span>Mettre à jour le code</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ============================ CREATE STORY MODAL ============================ -->
    <div class="modal" id="createStoryModal" role="dialog" aria-modal="true" aria-labelledby="createStoryTitle" hidden>
        <div class="modal-card" style="max-width: 440px;">
            <div class="modal-grabber"></div>
            <div class="modal-head">
                <h2 id="createStoryTitle">Publier une story (24h)</h2>
                <button type="button" class="icon-btn" data-close aria-label="Fermer"><svg class="ic"><use href="#i-x" /></svg></button>
            </div>
            <div class="segmented" role="tablist">
                <button type="button" class="segment active" data-story-tab="text" role="tab">Texte</button>
                <button type="button" class="segment" data-story-tab="media" role="tab">Photo / Vidéo</button>
            </div>

            <div class="story-create-pane" data-story-pane="text">
                <div class="story-text-canvas" id="storyTextCanvas" style="background: linear-gradient(135deg, #10b981, #047857);">
                    <textarea id="storyTextInput" maxlength="280" placeholder="Partagez un statut, une humeur, une actu…" rows="4"></textarea>
                </div>
                <div class="story-bg-swatches" id="storyBgSwatches">
                    <button type="button" class="swatch active" data-bg="linear-gradient(135deg,#10b981,#047857)" style="--c:#10b981" aria-label="Émeraude"></button>
                    <button type="button" class="swatch" data-bg="linear-gradient(135deg,#2563eb,#1e3a8a)" style="--c:#2563eb" aria-label="Océan"></button>
                    <button type="button" class="swatch" data-bg="linear-gradient(135deg,#7c3aed,#4c1d95)" style="--c:#7c3aed" aria-label="Violet"></button>
                    <button type="button" class="swatch" data-bg="linear-gradient(135deg,#ec4899,#9d174d)" style="--c:#ec4899" aria-label="Rose"></button>
                    <button type="button" class="swatch" data-bg="linear-gradient(135deg,#f59e0b,#b45309)" style="--c:#f59e0b" aria-label="Ambre"></button>
                    <button type="button" class="swatch" data-bg="linear-gradient(135deg,#1e293b,#0f172a)" style="--c:#334155" aria-label="Nuit"></button>
                </div>
            </div>

            <div class="story-create-pane" data-story-pane="media" hidden>
                <div class="story-media-drop" id="storyMediaDrop" role="button" tabindex="0">
                    <svg class="ic ic-xl"><use href="#i-camera" /></svg>
                    <strong>Choisir une photo ou vidéo</strong>
                    <span>Visible pendant 24 heures</span>
                    <input type="file" id="storyMediaInput" accept="image/*,video/*" hidden>
                </div>
                <div class="story-media-preview" id="storyMediaPreview" hidden></div>
                <input type="text" id="storyCaptionInput" class="input" maxlength="200" placeholder="Ajouter une légende (facultatif)…" style="margin-top: 10px; width: 100%;">
            </div>

            <div class="modal-actions" style="margin-top: 14px;">
                <button type="button" class="btn btn-soft" data-close>Annuler</button>
                <button type="button" class="btn btn-primary" id="btnPublishStory">Publier la story</button>
            </div>
        </div>
    </div>

    <!-- ============================ FULLSCREEN STORY VIEWER ============================ -->
    <div class="story-viewer" id="storyViewer" role="dialog" aria-modal="true" aria-label="Story" hidden>
        <div class="story-viewer-card">
            <div class="story-progress-bars" id="storyProgressBars"></div>
            <div class="story-viewer-head">
                <span class="avatar avatar-sm" id="svAvatar">?</span>
                <div class="story-viewer-meta">
                    <strong id="svAuthor">Utilisateur</strong>
                    <span id="svTime">À l'instant</span>
                </div>
                <button type="button" class="icon-btn story-head-btn" id="btnStoryDelete" title="Supprimer cette story" hidden>
                    <svg class="ic ic-sm"><use href="#i-trash" /></svg>
                </button>
                <button type="button" class="icon-btn story-head-btn" id="btnStoryClose" aria-label="Fermer">
                    <svg class="ic"><use href="#i-x" /></svg>
                </button>
            </div>
            <div class="story-viewer-stage" id="svStage"></div>
            <div class="story-tap-prev" id="svTapPrev" aria-label="Précédent"></div>
            <div class="story-tap-next" id="svTapNext" aria-label="Suivant"></div>
            <div class="story-viewer-foot">
                <div class="story-viewer-caption" id="svCaption"></div>
                <div class="story-viewer-bottom">
                    <span class="story-views-badge" id="svViews"></span>
                    <button type="button" class="btn btn-soft btn-xs" id="btnStoryReplyDm" hidden>Répondre en privé</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================ FORWARD MESSAGES MODAL ============================ -->
    <div class="modal" id="forwardModal" role="dialog" aria-modal="true" aria-labelledby="forwardModalTitle" hidden>
        <div class="modal-card">
            <div class="modal-grabber"></div>
            <div class="modal-head">
                <h2 id="forwardModalTitle">Transférer vers…</h2>
                <button type="button" class="icon-btn" data-close aria-label="Fermer"><svg class="ic"><use href="#i-x" /></svg></button>
            </div>
            <div class="forward-summary" id="forwardSummary"></div>
            <div class="share-rooms" id="forwardRooms"></div>
        </div>
    </div>

    <!-- ============================ STARRED MESSAGES MODAL ============================ -->
    <div class="modal" id="starredModal" role="dialog" aria-modal="true" aria-labelledby="starredModalTitle" hidden>
        <div class="modal-card">
            <div class="modal-grabber"></div>
            <div class="modal-head">
                <h2 id="starredModalTitle">Messages favoris</h2>
                <button type="button" class="icon-btn" data-close aria-label="Fermer"><svg class="ic"><use href="#i-x" /></svg></button>
            </div>
            <div class="starred-list" id="starredList"></div>
        </div>
    </div>

    <!-- ============================ IN-APP FILE / VIDEO / PDF VIEWER ============================ -->
    <div class="modal file-viewer-modal" id="fileViewerModal" role="dialog" aria-modal="true"
        aria-labelledby="fileViewerTitle" hidden>
        <div class="file-viewer-card">
            <div class="file-viewer-head">
                <div class="file-viewer-meta">
                    <strong id="fileViewerTitle">Fichier</strong>
                    <span id="fileViewerSub"></span>
                </div>
                <div class="file-viewer-actions">
                    <button type="button" class="icon-btn" id="btnFileViewerShare" title="Partager ce fichier"
                        aria-label="Partager">
                        <svg class="ic">
                            <use href="#i-share" />
                        </svg>
                    </button>
                    <a class="icon-btn" id="btnFileViewerDownload" download title="Télécharger sur l'appareil"
                        aria-label="Télécharger">
                        <svg class="ic">
                            <use href="#i-download" />
                        </svg>
                    </a>
                    <button type="button" class="icon-btn" id="btnCloseFileViewer" data-close aria-label="Fermer">
                        <svg class="ic">
                            <use href="#i-x" />
                        </svg>
                    </button>
                </div>
            </div>
            <div class="file-viewer-stage" id="fileViewerStage"></div>
        </div>
    </div>

    <!-- ============================ GROUP VOICE CALL OVERLAY & MINI PILL ============================ -->
    <div class="call-overlay" id="callOverlay" role="dialog" aria-modal="true" aria-label="Appel vocal de groupe"
        hidden>
        <div class="call-card">
            <div class="call-head">
                <button type="button" class="icon-btn" id="btnCallMinimize" title="Réduire pour discuter"
                    aria-label="Réduire">
                    <svg class="ic">
                        <use href="#i-chevron-down" />
                    </svg>
                </button>
                <div class="call-head-info">
                    <strong id="callRoomName">Appel vocal</strong>
                    <span id="callTimer">Connexion…</span>
                </div>
                <span class="call-count-pill" id="callParticipantCount">1</span>
            </div>
            <div class="call-grid" id="callGrid"></div>
            <div class="call-controls">
                <button type="button" class="call-ctrl-btn" id="btnCallMute" aria-pressed="false"
                    title="Couper le micro">
                    <svg class="ic" id="iconCallMic">
                        <use href="#i-mic" />
                    </svg>
                    <span id="labelCallMic">Micro</span>
                </button>
                <button type="button" class="call-ctrl-btn call-ctrl-end" id="btnCallHangup" title="Quitter l'appel">
                    <svg class="ic">
                        <use href="#i-phone-off" />
                    </svg>
                    <span>Raccrocher</span>
                </button>
            </div>
        </div>
    </div>

    <button type="button" class="call-mini-pill" id="callMiniPill" hidden>
        <span class="call-banner-pulse"></span>
        <svg class="ic ic-sm">
            <use href="#i-phone-call" />
        </svg>
        <span id="callMiniText">Appel · 0:00</span>
    </button>
    <div id="callAudioSink" style="display:none;" aria-hidden="true"></div>

    <!-- ============================ GUEST ACCOUNT PROMPT MODAL ============================ -->
    <div class="modal" id="guestPromptModal" role="dialog" aria-modal="true" aria-labelledby="guestPromptTitle" hidden>
        <div class="modal-card" style="max-width: 410px; text-align: center;">
            <div class="modal-grabber"></div>
            <div class="modal-head" style="justify-content: flex-end; margin-bottom: 0;">
                <button type="button" class="icon-btn" id="btnDismissGuestPrompt" data-close aria-label="Fermer"><svg
                        class="ic">
                        <use href="#i-x" />
                    </svg></button>
            </div>
            <div class="guest-prompt-body">
                <div class="guest-prompt-icon">
                    <img src="assets/icons/icon.svg" alt="OpenChat" width="44" height="44">
                </div>
                <h2 id="guestPromptTitle">Profitez de tout OpenChat</h2>
                <p class="modal-text">Créez un compte gratuit en 10 secondes ou connectez-vous pour débloquer toute
                    l'expérience :</p>
                <ul class="guest-perks-list">
                    <li><svg class="ic ic-sm">
                            <use href="#i-check" />
                        </svg> Discussions privées 1-à-1 avec les membres</li>
                    <li><svg class="ic ic-sm">
                            <use href="#i-check" />
                        </svg> Historique conservé (non vidé après 24h)</li>
                    <li><svg class="ic ic-sm">
                            <use href="#i-check" />
                        </svg> Photo de profil, bio et synchronisation multi-appareils</li>
                </ul>
                <div style="display:flex; flex-direction:column; gap:8px; margin-top: 16px;">
                    <button type="button" class="btn btn-primary btn-block" id="btnGuestGoRegister">Créer un compte
                        gratuit</button>
                    <button type="button" class="btn btn-soft btn-block" id="btnGuestGoLogin">J'ai déjà un
                        compte</button>
                    <button type="button" class="btn btn-ghost btn-sm" id="btnGuestLater">Continuer en invité</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================ FIRST-VISIT PWA SPOTLIGHT ============================ -->
    <aside class="pwa-spotlight" id="pwaSpotlight" role="dialog" aria-label="Installer l'application OpenChat" hidden>
        <div class="pwa-spotlight-card">
            <button type="button" class="icon-btn icon-btn-sm pwa-spotlight-close" id="btnClosePwaSpotlight"
                aria-label="Fermer">
                <svg class="ic ic-sm">
                    <use href="#i-x" />
                </svg>
            </button>
            <div class="pwa-spotlight-head">
                <div class="pwa-spotlight-logo">
                    <img src="assets/icons/icon.svg" alt="OpenChat" width="44" height="44">
                </div>
                <div class="pwa-spotlight-title-wrap">
                    <span class="pwa-spotlight-badge" id="pwaDeviceBadge">Application PWA</span>
                    <h3>Installer OpenChat</h3>
                </div>
            </div>
            <p class="pwa-spotlight-desc" id="pwaSpotlightDesc">
                Ajoutez OpenChat sur votre appareil pour un accès instantané, plein écran et sans navigateur.
            </p>
            <div class="pwa-spotlight-perks">
                <span><svg class="ic ic-xs">
                        <use href="#i-zap" />
                    </svg> Ouverture 1 clic</span>
                <span><svg class="ic ic-xs">
                        <use href="#i-share" />
                    </svg> Partage direct</span>
                <span><svg class="ic ic-xs">
                        <use href="#i-bell" />
                    </svg> Notifications</span>
            </div>
            <div class="pwa-spotlight-guide" id="pwaSpotlightGuide" hidden></div>
            <div class="pwa-spotlight-actions">
                <button type="button" class="btn btn-primary btn-sm pwa-spotlight-install" id="btnPwaSpotlightInstall">
                    <svg class="ic ic-sm">
                        <use href="#i-install" />
                    </svg>
                    <span id="btnPwaSpotlightLabel">Installer maintenant</span>
                </button>
                <button type="button" class="btn btn-ghost btn-sm" id="btnPwaSpotlightLater">Plus tard</button>
            </div>
        </div>
    </aside>

    <div class="toasts" id="toasts" aria-live="polite"></div>

    <script>
        window.OPENCHAT = {
            isHomeList: <?= $isHomeList ? 'true' : 'false' ?>,
            room: <?= json_encode($roomCode) ?>,
            isPublic: <?= $isPublicRoom ? 'true' : 'false' ?>,
            isDm: <?= $isDmRoom ? 'true' : 'false' ?>,
            dmTarget: <?= json_encode($dmTargetUser) ?>,
            dmTargetColor: <?= json_encode($dmTargetUserColor) ?>,
            dmTargetAvatarUrl: <?= json_encode($dmTargetAvatarUrl) ?>,
            roomTitle: <?= json_encode($roomDisplayTitle) ?>,
            shareUrl: <?= json_encode($shareUrl, JSON_UNESCAPED_SLASHES) ?>,
            maxFileMb: <?= (int) Config::MAX_FILE_SIZE_MB ?>,
            retentionHours: <?= (int) Config::MESSAGE_RETENTION_HOURS ?>,
            authRequired: <?= $authRequired ? 'true' : 'false' ?>,
            authUser: <?= json_encode($authUser) ?>,
            isNelsonAdmin: <?= $isNelsonAdmin ? 'true' : 'false' ?>,
            publicAccessRequired: <?= $publicAccessRequired ? 'true' : 'false' ?>
        };
    </script>
    <script src="<?= $asset('assets/js/core.js') ?>" defer></script>
    <script src="<?= $asset('assets/js/media.js') ?>" defer></script>
    <script src="<?= $asset('assets/js/call.js') ?>" defer></script>
    <script src="<?= $asset('assets/js/app.js') ?>" defer></script>
</body>

</html>