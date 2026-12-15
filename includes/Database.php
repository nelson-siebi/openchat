<?php
/**
 * OpenChat - SQLite Database Wrapper
 * Messages, Replies, Reactions, Presence, Typing & Ephemeral Storage
 */

declare(strict_types=1);

require_once __DIR__ . '/Config.php';

class Database
{
    private static ?PDO $pdo = null;

    /** Allowed message types (anything else is stored as plain text). */
    public const MESSAGE_TYPES = ['text', 'link', 'file', 'image', 'video', 'audio', 'album', 'sticker', 'peer_joined', 'system'];

    public static function getConnection(): PDO
    {
        if (self::$pdo === null) {
            $dbPath = Config::getDatabasePath();
            self::$pdo = new PDO('sqlite:' . $dbPath);
            self::$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            self::$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

            // Performance pragmas for SQLite
            self::$pdo->exec('PRAGMA journal_mode = WAL;');
            self::$pdo->exec('PRAGMA synchronous = NORMAL;');
            self::$pdo->exec('PRAGMA busy_timeout = 4000;');

            self::initSchema();
            self::checkMigrations();
        }

        return self::$pdo;
    }

    private static function initSchema(): void
    {
        $sql = "
            CREATE TABLE IF NOT EXISTS rooms (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                code TEXT UNIQUE NOT NULL,
                title TEXT DEFAULT '',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                last_activity DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS messages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                room_code TEXT NOT NULL,
                sender TEXT NOT NULL,
                type TEXT NOT NULL DEFAULT 'text',
                content TEXT NOT NULL,
                file_url TEXT NULL,
                file_name TEXT NULL,
                file_size INTEGER NULL,
                reply_to_id INTEGER DEFAULT NULL,
                reply_to_sender TEXT DEFAULT NULL,
                reply_to_content TEXT DEFAULT NULL,
                reactions TEXT DEFAULT '{}',
                meta TEXT DEFAULT NULL,
                updated_at TEXT DEFAULT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS room_presence (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                room_code TEXT NOT NULL,
                username TEXT NOT NULL,
                avatar_color TEXT NOT NULL DEFAULT '#10b981',
                last_seen DATETIME DEFAULT CURRENT_TIMESTAMP,
                joined_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                typing_at TEXT DEFAULT NULL,
                last_read_id INTEGER DEFAULT 0,
                UNIQUE(room_code, username)
            );

            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT UNIQUE NOT NULL COLLATE NOCASE,
                email TEXT DEFAULT NULL,
                password_hash TEXT NOT NULL,
                avatar_color TEXT NOT NULL DEFAULT '#10b981',
                is_admin INTEGER DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                last_login DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS user_sessions (
                token TEXT PRIMARY KEY,
                user_id INTEGER NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                expires_at DATETIME NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            );

            CREATE TABLE IF NOT EXISTS app_settings (
                setting_key TEXT PRIMARY KEY,
                setting_value TEXT NOT NULL,
                updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE TABLE IF NOT EXISTS share_drafts (
                token TEXT PRIMARY KEY,
                payload TEXT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );

            CREATE INDEX IF NOT EXISTS idx_messages_room_id ON messages (room_code, id);
            CREATE INDEX IF NOT EXISTS idx_rooms_code ON rooms (code);
            CREATE INDEX IF NOT EXISTS idx_presence_room ON room_presence (room_code, last_seen);
            CREATE INDEX IF NOT EXISTS idx_users_username ON users (username);
            CREATE INDEX IF NOT EXISTS idx_sessions_token ON user_sessions (token, expires_at);
        ";

        self::$pdo->exec($sql);
    }

    private static function checkMigrations(): void
    {
        $db = self::$pdo;
        $cols = $db->query("PRAGMA table_info(messages)")->fetchAll(PDO::FETCH_COLUMN, 1);

        $messageColumns = [
            'reply_to_id' => "INTEGER DEFAULT NULL",
            'reply_to_sender' => "TEXT DEFAULT NULL",
            'reply_to_content' => "TEXT DEFAULT NULL",
            'reactions' => "TEXT DEFAULT '{}'",
            'meta' => "TEXT DEFAULT NULL",
            'updated_at' => "TEXT DEFAULT NULL",
        ];
        foreach ($messageColumns as $name => $definition) {
            if (!in_array($name, $cols, true)) {
                $db->exec("ALTER TABLE messages ADD COLUMN {$name} {$definition}");
            }
        }

        $presenceCols = $db->query("PRAGMA table_info(room_presence)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('typing_at', $presenceCols, true)) {
            $db->exec("ALTER TABLE room_presence ADD COLUMN typing_at TEXT DEFAULT NULL");
        }
        if (!in_array('last_read_id', $presenceCols, true)) {
            $db->exec("ALTER TABLE room_presence ADD COLUMN last_read_id INTEGER DEFAULT 0");
        }

        $roomCols = $db->query("PRAGMA table_info(rooms)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('created_by_user_id', $roomCols, true)) {
            $db->exec("ALTER TABLE rooms ADD COLUMN created_by_user_id INTEGER DEFAULT NULL");
        }

        // Ensure users and user_sessions tables exist
        $tables = $db->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('users', $tables, true)) {
            $db->exec("
                CREATE TABLE IF NOT EXISTS users (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    username TEXT UNIQUE NOT NULL COLLATE NOCASE,
                    email TEXT DEFAULT NULL,
                    password_hash TEXT NOT NULL,
                    avatar_color TEXT NOT NULL DEFAULT '#10b981',
                    is_admin INTEGER DEFAULT 0,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    last_login DATETIME DEFAULT CURRENT_TIMESTAMP
                );
                CREATE INDEX IF NOT EXISTS idx_users_username ON users (username);
            ");
        } else {
            $userCols = $db->query("PRAGMA table_info(users)")->fetchAll(PDO::FETCH_COLUMN, 1);
            if (!in_array('is_admin', $userCols, true)) {
                $db->exec("ALTER TABLE users ADD COLUMN is_admin INTEGER DEFAULT 0");
            }
            if (!in_array('avatar_url', $userCols, true)) {
                $db->exec("ALTER TABLE users ADD COLUMN avatar_url TEXT DEFAULT NULL");
            }
            if (!in_array('bio', $userCols, true)) {
                $db->exec("ALTER TABLE users ADD COLUMN bio TEXT DEFAULT NULL");
            }
        }

        // Group Voice Call signaling tables (WebRTC)
        $db->exec("
            CREATE TABLE IF NOT EXISTS call_participants (
                room_code TEXT NOT NULL,
                peer_id TEXT NOT NULL,
                username TEXT NOT NULL,
                avatar_color TEXT NOT NULL DEFAULT '#10b981',
                avatar_url TEXT DEFAULT NULL,
                muted INTEGER DEFAULT 0,
                is_host INTEGER DEFAULT 0,
                joined_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                last_seen DATETIME DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (room_code, peer_id)
            );
            CREATE TABLE IF NOT EXISTS call_signals (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                room_code TEXT NOT NULL,
                from_peer TEXT NOT NULL,
                to_peer TEXT NOT NULL,
                type TEXT NOT NULL,
                payload TEXT NOT NULL,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            );
            CREATE INDEX IF NOT EXISTS idx_call_signals_target ON call_signals (room_code, to_peer, id);

            CREATE TABLE IF NOT EXISTS stories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL,
                user_id INTEGER DEFAULT NULL,
                avatar_color TEXT NOT NULL DEFAULT '#10b981',
                avatar_url TEXT DEFAULT NULL,
                type TEXT NOT NULL DEFAULT 'text',
                content TEXT NOT NULL DEFAULT '',
                media_url TEXT DEFAULT NULL,
                bg_color TEXT DEFAULT '#10b981',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                expires_at DATETIME NOT NULL
            );
            CREATE INDEX IF NOT EXISTS idx_stories_expires ON stories (expires_at, id);

            CREATE TABLE IF NOT EXISTS story_views (
                story_id INTEGER NOT NULL,
                viewer TEXT NOT NULL,
                viewed_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (story_id, viewer)
            );
        ");

        $callCols = $db->query("PRAGMA table_info(call_participants)")->fetchAll(PDO::FETCH_COLUMN, 1);
        if (!in_array('is_host', $callCols, true)) {
            $db->exec("ALTER TABLE call_participants ADD COLUMN is_host INTEGER DEFAULT 0");
        }

        if (!in_array('user_sessions', $tables, true)) {
            $db->exec("
                CREATE TABLE IF NOT EXISTS user_sessions (
                    token TEXT PRIMARY KEY,
                    user_id INTEGER NOT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    expires_at DATETIME NOT NULL,
                    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
                );
                CREATE INDEX IF NOT EXISTS idx_sessions_token ON user_sessions (token, expires_at);
            ");
        }

        if (!in_array('app_settings', $tables, true)) {
            $db->exec("
                CREATE TABLE IF NOT EXISTS app_settings (
                    setting_key TEXT PRIMARY KEY,
                    setting_value TEXT NOT NULL,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                );
            ");
        }

        // Set default public_access_code if not yet configured
        $codeCheck = $db->query("SELECT setting_value FROM app_settings WHERE setting_key = 'public_access_code' LIMIT 1")->fetchColumn();
        if ($codeCheck === false || $codeCheck === null || $codeCheck === '') {
            $seed = $db->prepare("INSERT OR REPLACE INTO app_settings (setting_key, setting_value, updated_at) VALUES ('public_access_code', 'openchat2026', CURRENT_TIMESTAMP)");
            $seed->execute();
        }

        // Automatically promote any existing Nelson account to admin
        $db->exec("UPDATE users SET is_admin = 1 WHERE LOWER(username) IN ('nelson', 'nelson pro', 'nelsonpro', 'nelson-pro', 'nelsonsiebi', 'nelsonsiebi@gmail.com', 'nelson siebi', 'nelsontest') OR LOWER(email) LIKE 'nelson%'");

        // Migration: Convert legacy public room into private room 'nelson-private' and prepare fresh public room
        $migrated = $db->query("SELECT setting_value FROM app_settings WHERE setting_key = 'migrated_public_to_private' LIMIT 1")->fetchColumn();
        if ($migrated !== '1') {
            $stmt = $db->prepare("SELECT COUNT(*) FROM messages WHERE room_code = 'public'");
            $stmt->execute();
            $publicMsgCount = (int)$stmt->fetchColumn();
            if ($publicMsgCount > 0) {
                // Rename old public room and its messages to nelson-private
                $db->exec("UPDATE rooms SET code = 'nelson-private', title = 'Salon Privé Nelson' WHERE code = 'public'");
                $db->exec("UPDATE messages SET room_code = 'nelson-private' WHERE room_code = 'public'");
                $db->exec("UPDATE room_presence SET room_code = 'nelson-private' WHERE room_code = 'public'");
            }
            // Re-create the clean new public room
            $db->exec("INSERT OR IGNORE INTO rooms (code, title, created_at, last_activity) VALUES ('public', 'Salon Public Général', CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)");
            $db->exec("INSERT OR REPLACE INTO app_settings (setting_key, setting_value, updated_at) VALUES ('migrated_public_to_private', '1', CURRENT_TIMESTAMP)");
        }

        // Purge any fictitious mock rooms
        $db->exec("DELETE FROM rooms WHERE code IN ('entraide', 'partage-express')");
        $db->exec("DELETE FROM messages WHERE room_code IN ('entraide', 'partage-express')");
        $db->exec("DELETE FROM room_presence WHERE room_code IN ('entraide', 'partage-express')");

        $db->exec("CREATE INDEX IF NOT EXISTS idx_messages_room_updated ON messages (room_code, updated_at)");
    }

    /** Current UTC timestamp with millisecond precision (lexicographically sortable). */
    public static function nowMs(): string
    {
        return (string)self::getConnection()->query("SELECT strftime('%Y-%m-%d %H:%M:%f', 'now')")->fetchColumn();
    }

    public static function getOrCreateRoom(string $code, string $title = '', ?int $createdByUserId = null): array
    {
        $code = self::sanitizeCode($code);
        if ($code === '') {
            $code = 'public';
        }
        $db = self::getConnection();

        $stmt = $db->prepare("SELECT * FROM rooms WHERE code = :code LIMIT 1");
        $stmt->execute([':code' => $code]);
        $room = $stmt->fetch();

        if ($room) {
            $upd = $db->prepare("UPDATE rooms SET last_activity = CURRENT_TIMESTAMP WHERE id = :id");
            $upd->execute([':id' => $room['id']]);
            return $room;
        }

        if ($createdByUserId === null) {
            $authUser = self::getAuthUser();
            if ($authUser && !empty($authUser['id'])) {
                $createdByUserId = (int)$authUser['id'];
            }
        }

        if (empty($title)) {
            $title = $code === 'public' ? 'Salon Public Général' : 'Salon ' . strtoupper($code);
        }

        $ins = $db->prepare("INSERT INTO rooms (code, title, created_by_user_id) VALUES (:code, :title, :uid)");
        $ins->execute([':code' => $code, ':title' => $title, ':uid' => $createdByUserId]);

        return [
            'id' => (int)$db->lastInsertId(),
            'code' => $code,
            'title' => $title,
            'created_by_user_id' => $createdByUserId,
            'created_at' => gmdate('Y-m-d H:i:s'),
            'last_activity' => gmdate('Y-m-d H:i:s')
        ];
    }

    /**
     * Returns true if a room is protected from the 24h guest auto-wipe:
     * - 'public' room, 'nelson-private', or any 'dm-%' room
     * - Created by a registered user account
     * - Has at least one message or active presence from a registered user account
     */
    public static function isRoomProtected(string $code): bool
    {
        $code = self::sanitizeCode($code);
        if ($code === '' || $code === 'public' || $code === 'nelson-private' || str_starts_with($code, 'dm-')) {
            return true;
        }
        $db = self::getConnection();
        $stmt = $db->prepare("
            SELECT 1 FROM rooms r
            WHERE r.code = :code AND (
                (r.created_by_user_id IS NOT NULL AND EXISTS (SELECT 1 FROM users u WHERE u.id = r.created_by_user_id))
                OR EXISTS (SELECT 1 FROM messages m INNER JOIN users u ON LOWER(u.username) = LOWER(m.sender) WHERE m.room_code = r.code)
                OR EXISTS (SELECT 1 FROM room_presence p INNER JOIN users u ON LOWER(u.username) = LOWER(p.username) WHERE p.room_code = r.code)
            )
            LIMIT 1
        ");
        $stmt->execute([':code' => $code]);
        return (bool)$stmt->fetchColumn();
    }

    public static function getPublicRooms(): array
    {
        $db = self::getConnection();
        $stmt = $db->query("
            SELECT r.code, r.title, r.last_activity,
                   (SELECT COUNT(*) FROM room_presence p WHERE p.room_code = r.code AND p.last_seen >= datetime('now', '-5 minutes')) AS online_count,
                   (SELECT COUNT(*) FROM messages m WHERE m.room_code = r.code) AS message_count
            FROM rooms r
            WHERE r.code = 'public'
            LIMIT 1
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) {
            return [
                ['code' => 'public', 'title' => 'Salon Public Général', 'online_count' => 0, 'message_count' => 0],
            ];
        }
        return $rows;
    }

    /**
     * Only http(s) URLs and bundled sticker paths are accepted as attachments.
     */
    public static function sanitizeFileUrl(?string $url): ?string
    {
        if ($url === null) {
            return null;
        }
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        if (preg_match('#^assets/stickers/[a-z0-9_\-]+\.(svg|png|webp|gif)$#i', $url)) {
            return $url;
        }
        if (preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL)) {
            return $url;
        }
        return null;
    }

    /**
     * Meta is a small JSON object (voice waveform, durations, image sizes, album items, client id).
     */
    public static function sanitizeMeta(mixed $meta): ?string
    {
        if ($meta === null || $meta === '') {
            return null;
        }
        if (is_string($meta)) {
            $meta = json_decode($meta, true);
        }
        if (!is_array($meta)) {
            return null;
        }

        // Album items must carry valid URLs
        if (isset($meta['items']) && is_array($meta['items'])) {
            $items = [];
            foreach (array_slice($meta['items'], 0, 30) as $item) {
                if (!is_array($item)) continue;
                $url = self::sanitizeFileUrl($item['url'] ?? null);
                if (!$url) continue;
                $items[] = [
                    'url' => $url,
                    'name' => mb_substr((string)($item['name'] ?? 'fichier'), 0, 180),
                    'size' => (int)($item['size'] ?? 0),
                    'type' => in_array($item['type'] ?? '', ['image', 'video'], true) ? $item['type'] : 'image',
                    'w' => (int)($item['w'] ?? 0),
                    'h' => (int)($item['h'] ?? 0),
                    'duration' => (float)($item['duration'] ?? 0),
                ];
            }
            $meta['items'] = $items;
        }

        if (isset($meta['waveform']) && is_array($meta['waveform'])) {
            $meta['waveform'] = array_map(
                static fn($v) => max(0, min(100, (int)$v)),
                array_slice($meta['waveform'], 0, 96)
            );
        }

        $json = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false || strlen($json) > 16000) {
            return null;
        }
        return $json;
    }

    public static function addMessage(
        string $roomCode,
        string $sender,
        string $content,
        string $type = 'text',
        ?string $fileUrl = null,
        ?string $fileName = null,
        ?int $fileSize = null,
        ?int $replyToId = null,
        ?string $replyToSender = null,
        ?string $replyToContent = null,
        ?string $meta = null
    ): array {
        $roomCode = self::sanitizeCode($roomCode);
        $sender = trim($sender) !== '' ? mb_substr(trim(strip_tags($sender)), 0, 32) : 'Anonyme';
        $type = in_array($type, self::MESSAGE_TYPES, true) ? $type : 'text';
        $content = mb_substr($content, 0, 8000);
        $fileUrl = self::sanitizeFileUrl($fileUrl);
        $fileName = $fileName !== null ? mb_substr(strip_tags($fileName), 0, 180) : null;
        $replyToSender = $replyToSender !== null ? mb_substr(strip_tags($replyToSender), 0, 32) : null;
        $replyToContent = $replyToContent !== null ? mb_substr($replyToContent, 0, 300) : null;

        $db = self::getConnection();

        // Ensure room exists
        self::getOrCreateRoom($roomCode);

        $stmt = $db->prepare("
            INSERT INTO messages (
                room_code, sender, type, content, file_url, file_name, file_size,
                reply_to_id, reply_to_sender, reply_to_content, reactions, meta
            )
            VALUES (
                :room_code, :sender, :type, :content, :file_url, :file_name, :file_size,
                :reply_to_id, :reply_to_sender, :reply_to_content, '{}', :meta
            )
        ");

        $stmt->execute([
            ':room_code' => $roomCode,
            ':sender' => $sender,
            ':type' => $type,
            ':content' => $content,
            ':file_url' => $fileUrl,
            ':file_name' => $fileName,
            ':file_size' => $fileSize,
            ':reply_to_id' => $replyToId,
            ':reply_to_sender' => $replyToSender,
            ':reply_to_content' => $replyToContent,
            ':meta' => $meta
        ]);

        $messageId = (int)$db->lastInsertId();

        // Update room activity
        $upd = $db->prepare("UPDATE rooms SET last_activity = CURRENT_TIMESTAMP WHERE code = :code");
        $upd->execute([':code' => $roomCode]);

        // The author is not typing anymore
        $typing = $db->prepare("UPDATE room_presence SET typing_at = NULL WHERE room_code = :room AND username = :user");
        $typing->execute([':room' => $roomCode, ':user' => $sender]);

        return [
            'id' => $messageId,
            'room_code' => $roomCode,
            'sender' => $sender,
            'type' => $type,
            'content' => $content,
            'file_url' => $fileUrl,
            'file_name' => $fileName,
            'file_size' => $fileSize,
            'reply_to_id' => $replyToId,
            'reply_to_sender' => $replyToSender,
            'reply_to_content' => $replyToContent,
            'reactions' => '{}',
            'meta' => $meta,
            'updated_at' => null,
            'created_at' => gmdate('Y-m-d H:i:s')
        ];
    }

    /**
     * Toggle a reaction for a given user. Reactions are stored as {"emoji": ["user1", "user2"]}.
     * Legacy integer counters are preserved as anonymous entries.
     */
    public static function toggleReaction(int $messageId, string $emoji, string $username = 'Invité'): array
    {
        $db = self::getConnection();
        $emoji = mb_substr(trim($emoji), 0, 16);
        $username = mb_substr(trim(strip_tags($username)), 0, 32) ?: 'Invité';

        if ($emoji === '') {
            return ['success' => false, 'error' => 'Emoji manquant'];
        }

        $stmt = $db->prepare("SELECT id, room_code, reactions FROM messages WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => $messageId]);
        $msg = $stmt->fetch();

        if (!$msg) {
            return ['success' => false, 'error' => 'Message introuvable'];
        }

        $reactions = self::normalizeReactions($msg['reactions'] ?? '{}');
        $users = $reactions[$emoji] ?? [];

        if (in_array($username, $users, true)) {
            $users = array_values(array_filter($users, static fn($u) => $u !== $username));
        } else {
            $users[] = $username;
        }

        if (empty($users)) {
            unset($reactions[$emoji]);
        } else {
            $reactions[$emoji] = $users;
        }

        $json = empty($reactions) ? '{}' : json_encode($reactions, JSON_UNESCAPED_UNICODE);

        $upd = $db->prepare("UPDATE messages SET reactions = :reactions, updated_at = strftime('%Y-%m-%d %H:%M:%f', 'now') WHERE id = :id");
        $upd->execute([
            ':reactions' => $json,
            ':id' => $messageId
        ]);

        return [
            'success' => true,
            'message_id' => $messageId,
            'reactions' => empty($reactions) ? new stdClass() : $reactions,
            'room_code' => $msg['room_code']
        ];
    }

    /** @return array<string, string[]> */
    public static function normalizeReactions(?string $raw): array
    {
        $decoded = json_decode($raw ?: '{}', true);
        if (!is_array($decoded)) {
            return [];
        }
        $out = [];
        foreach ($decoded as $emoji => $value) {
            if (is_array($value)) {
                $out[(string)$emoji] = array_values(array_map('strval', $value));
            } elseif (is_numeric($value) && (int)$value > 0) {
                $out[(string)$emoji] = array_fill(0, min(500, (int)$value), '·');
            }
        }
        return $out;
    }

    public static function getMessages(string $roomCode, int $sinceId = 0, int $limit = 100): array
    {
        $roomCode = self::sanitizeCode($roomCode);
        $db = self::getConnection();

        $stmt = $db->prepare("
            SELECT * FROM messages
            WHERE room_code = :code AND id > :since_id
            ORDER BY id ASC
            LIMIT :limit
        ");
        $stmt->bindValue(':code', $roomCode, PDO::PARAM_STR);
        $stmt->bindValue(':since_id', $sinceId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /** Latest N messages (or the N messages right before $beforeId), returned in ascending order. */
    public static function getLatestMessages(string $roomCode, int $limit = 60, int $beforeId = 0): array
    {
        $roomCode = self::sanitizeCode($roomCode);
        $db = self::getConnection();

        $sql = "SELECT * FROM messages WHERE room_code = :code" . ($beforeId > 0 ? " AND id < :before" : "") . " ORDER BY id DESC LIMIT :limit";
        $stmt = $db->prepare($sql);
        $stmt->bindValue(':code', $roomCode, PDO::PARAM_STR);
        if ($beforeId > 0) {
            $stmt->bindValue(':before', $beforeId, PDO::PARAM_INT);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        return array_reverse($stmt->fetchAll());
    }

    /** Edit a message (sender-only check, updates content and meta.edited). */
    public static function editMessage(int $id, string $roomCode, string $sender, string $newContent): ?array
    {
        $roomCode = self::sanitizeCode($roomCode);
        $newContent = trim($newContent);
        if ($id <= 0 || $newContent === '') return null;

        $db = self::getConnection();
        $stmt = $db->prepare("SELECT * FROM messages WHERE id = :id AND room_code = :code LIMIT 1");
        $stmt->execute([':id' => $id, ':code' => $roomCode]);
        $msg = $stmt->fetch();
        if (!$msg) return null;

        if (strcasecmp((string)$msg['sender'], $sender) !== 0) {
            return null;
        }

        $meta = [];
        if (!empty($msg['meta'])) {
            $meta = json_decode((string)$msg['meta'], true) ?: [];
        }
        $meta['edited'] = true;
        $meta['edited_at'] = self::nowMs();
        $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $now = self::nowMs();
        $upd = $db->prepare("
            UPDATE messages
            SET content = :content, meta = :meta, updated_at = :updated_at
            WHERE id = :id
        ");
        $upd->execute([
            ':content' => $newContent,
            ':meta' => $metaJson,
            ':updated_at' => $now,
            ':id' => $id
        ]);

        $stmt->execute([':id' => $id, ':code' => $roomCode]);
        return $stmt->fetch() ?: null;
    }

    /** Soft-delete a message (sender-only check). */
    public static function deleteMessage(int $id, string $roomCode, string $sender): ?array
    {
        $roomCode = self::sanitizeCode($roomCode);
        if ($id <= 0) return null;

        $db = self::getConnection();
        $stmt = $db->prepare("SELECT * FROM messages WHERE id = :id AND room_code = :code LIMIT 1");
        $stmt->execute([':id' => $id, ':code' => $roomCode]);
        $msg = $stmt->fetch();
        if (!$msg) return null;

        if (strcasecmp((string)$msg['sender'], $sender) !== 0) {
            return null;
        }

        $meta = [];
        if (!empty($msg['meta'])) {
            $meta = json_decode((string)$msg['meta'], true) ?: [];
        }
        $meta['deleted'] = true;
        $meta['deleted_at'] = self::nowMs();
        $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $now = self::nowMs();
        $upd = $db->prepare("
            UPDATE messages
            SET type = 'deleted', content = 'Ce message a été supprimé', file_url = NULL, file_name = NULL, file_size = NULL, meta = :meta, updated_at = :updated_at
            WHERE id = :id
        ");
        $upd->execute([
            ':meta' => $metaJson,
            ':updated_at' => $now,
            ':id' => $id
        ]);

        $stmt->execute([':id' => $id, ':code' => $roomCode]);
        return $stmt->fetch() ?: null;
    }

    /** Messages whose content, reactions or meta changed after $since (ms timestamp). */
    public static function getMessageUpdates(string $roomCode, string $since): array
    {
        $roomCode = self::sanitizeCode($roomCode);
        $stmt = self::getConnection()->prepare("
            SELECT id, room_code, sender, type, content, file_url, file_name, file_size, reactions, meta, updated_at
            FROM messages
            WHERE room_code = :code AND updated_at IS NOT NULL AND updated_at > :since
            ORDER BY updated_at ASC LIMIT 100
        ");
        $stmt->execute([':code' => $roomCode, ':since' => $since]);
        return $stmt->fetchAll();
    }

    /** Messages whose reactions changed after $since (ms timestamp) - backward compatibility. */
    public static function getReactionUpdates(string $roomCode, string $since): array
    {
        return self::getMessageUpdates($roomCode, $since);
    }

    public static function setLastRead(string $roomCode, string $username, int $lastReadId): void
    {
        $roomCode = self::sanitizeCode($roomCode);
        $username = mb_substr(trim(strip_tags($username)), 0, 32);
        if ($roomCode === '' || $username === '' || $lastReadId <= 0) return;

        $db = self::getConnection();
        $stmt = $db->prepare("
            INSERT INTO room_presence (room_code, username, last_seen, joined_at, last_read_id)
            VALUES (:room, :user, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, :read_id)
            ON CONFLICT(room_code, username) DO UPDATE SET
                last_read_id = MAX(COALESCE(last_read_id, 0), excluded.last_read_id),
                last_seen = CURRENT_TIMESTAMP
        ");
        $stmt->execute([':room' => $roomCode, ':user' => $username, ':read_id' => $lastReadId]);
    }

    public static function getRoomMaxReadId(string $roomCode, string $excludeUser = ''): int
    {
        $roomCode = self::sanitizeCode($roomCode);
        $stmt = self::getConnection()->prepare("
            SELECT COALESCE(MAX(last_read_id), 0)
            FROM room_presence
            WHERE room_code = :room AND LOWER(username) != LOWER(:user)
        ");
        $stmt->execute([':room' => $roomCode, ':user' => $excludeUser]);
        return (int)$stmt->fetchColumn();
    }

    public static function getPeerCount(string $roomCode, string $excludeUser = ''): int
    {
        $roomCode = self::sanitizeCode($roomCode);
        $stmt = self::getConnection()->prepare("
            SELECT COUNT(*)
            FROM room_presence
            WHERE room_code = :room 
              AND LOWER(username) != LOWER(:user)
              AND last_seen >= datetime('now', '-5 minutes')
        ");
        $stmt->execute([':room' => $roomCode, ':user' => $excludeUser]);
        return (int)$stmt->fetchColumn();
    }

    public static function updatePresence(string $roomCode, string $username, string $avatarColor = '#10b981', int $lastReadId = 0): array
    {
        $roomCode = self::sanitizeCode($roomCode);
        $username = mb_substr(trim(strip_tags($username)), 0, 32);
        if (empty($username)) $username = 'Invité';
        if (!preg_match('/^#[0-9a-f]{6}$/i', $avatarColor)) $avatarColor = '#10b981';
        $db = self::getConnection();

        // Check if user was already active in this room
        $check = $db->prepare("SELECT id FROM room_presence WHERE room_code = :room AND LOWER(username) = LOWER(:user) LIMIT 1");
        $check->execute([':room' => $roomCode, ':user' => $username]);
        $existing = $check->fetch();

        $isFirstJoin = !$existing;
        $isDm = str_starts_with($roomCode, 'dm-');

        // Upsert presence with optional last_read_id
        $stmt = $db->prepare("
            INSERT INTO room_presence (room_code, username, avatar_color, last_seen, joined_at, last_read_id)
            VALUES (:room, :user, :color, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, :read_id)
            ON CONFLICT(room_code, username) DO UPDATE SET
                avatar_color = excluded.avatar_color,
                last_seen = CURRENT_TIMESTAMP,
                last_read_id = MAX(COALESCE(room_presence.last_read_id, 0), excluded.last_read_id)
        ");
        $stmt->execute([':room' => $roomCode, ':user' => $username, ':color' => $avatarColor, ':read_id' => $lastReadId]);

        // Announce ONLY once on genuine first join, never in 1-on-1 DMs, and not for generic Invité
        if ($isFirstJoin && !$isDm && $roomCode !== 'public' && $username !== 'Invité') {
            self::addMessage(
                roomCode: $roomCode,
                sender: 'Système',
                content: "{$username} a rejoint le salon",
                type: 'system'
            );
        }

        return self::getRoomPresence($roomCode);
    }

    public static function setTyping(string $roomCode, string $username, bool $isTyping): void
    {
        $roomCode = self::sanitizeCode($roomCode);
        $username = mb_substr(trim(strip_tags($username)), 0, 32);
        if ($username === '' || $roomCode === '') return;

        $db = self::getConnection();
        if ($isTyping) {
            $stmt = $db->prepare("
                INSERT INTO room_presence (room_code, username, last_seen, joined_at, typing_at)
                VALUES (:room, :user, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP, strftime('%Y-%m-%d %H:%M:%f', 'now'))
                ON CONFLICT(room_code, username) DO UPDATE SET
                    typing_at = strftime('%Y-%m-%d %H:%M:%f', 'now'),
                    last_seen = CURRENT_TIMESTAMP
            ");
        } else {
            $stmt = $db->prepare("UPDATE room_presence SET typing_at = NULL WHERE room_code = :room AND LOWER(username) = LOWER(:user)");
        }
        $stmt->execute([':room' => $roomCode, ':user' => $username]);
    }

    /** @return string[] usernames currently typing (last 6 seconds) */
    public static function getTyping(string $roomCode, string $excludeUser = ''): array
    {
        $roomCode = self::sanitizeCode($roomCode);
        $stmt = self::getConnection()->prepare("
            SELECT username FROM room_presence
            WHERE room_code = :room AND typing_at IS NOT NULL
              AND typing_at > strftime('%Y-%m-%d %H:%M:%f', 'now', '-6 seconds')
              AND LOWER(username) != LOWER(:me)
            ORDER BY typing_at DESC LIMIT 5
        ");
        $stmt->execute([':room' => $roomCode, ':me' => $excludeUser]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function leavePresence(string $roomCode, string $username): void
    {
        $roomCode = self::sanitizeCode($roomCode);
        $username = mb_substr(trim(strip_tags($username)), 0, 32);
        $db = self::getConnection();

        $stmt = $db->prepare("DELETE FROM room_presence WHERE room_code = :room AND username = :user");
        $stmt->execute([':room' => $roomCode, ':user' => $username]);

        if ($roomCode !== 'public') {
            self::addMessage(
                roomCode: $roomCode,
                sender: 'Système',
                content: "{$username} a quitté le salon",
                type: 'system'
            );
        }
    }

    public static function getRoomPresence(string $roomCode): array
    {
        $roomCode = self::sanitizeCode($roomCode);
        $db = self::getConnection();

        // 1. Members recorded in room_presence within last 24h
        $stmt = $db->prepare("
            SELECT p.username, p.avatar_color, p.last_seen, p.joined_at,
                   CAST((strftime('%s', 'now') - strftime('%s', p.last_seen)) AS INTEGER) AS seconds_ago,
                   u.is_admin, u.avatar_color AS user_color, u.avatar_url, u.bio
            FROM room_presence p
            LEFT JOIN users u ON LOWER(u.username) = LOWER(p.username)
            WHERE p.room_code = :room AND p.last_seen >= datetime('now', '-86400 seconds')
            ORDER BY p.last_seen DESC
        ");
        $stmt->execute([':room' => $roomCode]);
        $rows = $stmt->fetchAll();

        $seenUsers = [];
        $members = [];
        $onlineCount = 0;

        foreach ($rows as $row) {
            $u = $row['username'];
            $key = strtolower($u);
            if (isset($seenUsers[$key])) continue;
            $seenUsers[$key] = true;

            $isOnline = (int)$row['seconds_ago'] <= 45;
            if ($isOnline) $onlineCount++;

            $isAdmin = !empty($row['is_admin']) || self::isNelsonAdmin(['username' => $u, 'is_admin' => $row['is_admin'] ?? 0]);

            $members[] = [
                'username' => $u,
                'avatar_color' => $row['user_color'] ?: $row['avatar_color'],
                'avatar_url' => $row['avatar_url'] ?? null,
                'bio' => $row['bio'] ?? null,
                'is_online' => $isOnline,
                'is_admin' => $isAdmin,
                'seconds_ago' => (int)$row['seconds_ago'],
                'joined_at' => $row['joined_at']
            ];
        }

        // 2. Also check recent senders from messages table
        try {
            $mStmt = $db->prepare("
                SELECT DISTINCT m.sender, u.avatar_color, u.is_admin
                FROM messages m
                LEFT JOIN users u ON LOWER(u.username) = LOWER(m.sender)
                WHERE m.room_code = :room AND m.sender != 'Système'
                ORDER BY m.id DESC LIMIT 40
            ");
            $mStmt->execute([':room' => $roomCode]);
            $senders = $mStmt->fetchAll();
            foreach ($senders as $s) {
                $u = $s['sender'];
                $key = strtolower($u);
                if (isset($seenUsers[$key])) continue;
                $seenUsers[$key] = true;

                $isAdmin = !empty($s['is_admin']) || self::isNelsonAdmin(['username' => $u, 'is_admin' => $s['is_admin'] ?? 0]);

                $members[] = [
                    'username' => $u,
                    'avatar_color' => $s['avatar_color'] ?: '#10b981',
                    'is_online' => false,
                    'is_admin' => $isAdmin,
                    'seconds_ago' => 3600,
                    'joined_at' => null
                ];
            }
        } catch (\Throwable $e) {}

        // Sort: online first, then by seconds_ago asc
        usort($members, static function ($a, $b) {
            if ($a['is_online'] !== $b['is_online']) {
                return $a['is_online'] ? -1 : 1;
            }
            return ($a['seconds_ago'] ?? 999999) <=> ($b['seconds_ago'] ?? 999999);
        });

        return [
            'online_count' => max(1, $onlineCount),
            'total_active' => count($members),
            'members' => $members
        ];
    }

    public static function getOrCreateDmRoom(string $user1, string $user2): array
    {
        $u1 = strtolower(trim($user1));
        $u2 = strtolower(trim($user2));
        $pair = [$u1, $u2];
        sort($pair);
        $hash = substr(hash('sha256', 'dm:' . $pair[0] . ':' . $pair[1]), 0, 12);
        $dmCode = 'dm-' . $hash;

        $title = "DM:" . $pair[0] . ":" . $pair[1];
        $room = self::getOrCreateRoom($dmCode, $title);
        if ($room && (empty($room['title']) || $room['title'] === 'Discussion privée' || !str_starts_with((string)$room['title'], 'DM:'))) {
            $db = self::getConnection();
            $db->prepare("UPDATE rooms SET title = :t WHERE code = :c")->execute([':t' => $title, ':c' => $dmCode]);
            $room['title'] = $title;
        }
        return $room;
    }

    public static function getUserByName(string $username): ?array
    {
        $username = trim($username);
        if ($username === '') return null;
        $db = self::getConnection();
        $stmt = $db->prepare("SELECT id, username, email, avatar_color, avatar_url, bio, is_admin, last_login, created_at FROM users WHERE LOWER(username) = LOWER(:u) LIMIT 1");
        $stmt->execute([':u' => $username]);
        $row = $stmt->fetch();
        if ($row) {
            $row['is_admin'] = (int)($row['is_admin'] ?? 0) === 1 || self::isNelsonAdmin($row);
            return $row;
        }
        return null;
    }

    public static function searchUsers(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }
        $db = self::getConnection();
        $stmt = $db->prepare("
            SELECT id, username, email, avatar_color, avatar_url, bio, is_admin, last_login
            FROM users
            WHERE username LIKE :q OR (email IS NOT NULL AND email LIKE :q)
            ORDER BY last_login DESC
            LIMIT :lim
        ");
        $stmt->bindValue(':q', '%' . $query . '%', PDO::PARAM_STR);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $results = [];
        foreach ($rows as $row) {
            $results[] = [
                'id' => (int)$row['id'],
                'username' => $row['username'],
                'avatar_color' => $row['avatar_color'] ?? '#10b981',
                'is_admin' => !empty($row['is_admin']) || self::isNelsonAdmin($row),
                'last_login' => $row['last_login']
            ];
        }
        return $results;
    }

    // ------------------------------------------------------------------
    // Share drafts (PWA share target fallback when the service worker
    // is not controlling the page)
    // ------------------------------------------------------------------

    public static function saveShareDraft(array $payload): string
    {
        $token = bin2hex(random_bytes(12));
        $stmt = self::getConnection()->prepare("INSERT INTO share_drafts (token, payload) VALUES (:t, :p)");
        $stmt->execute([':t' => $token, ':p' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
        return $token;
    }

    public static function takeShareDraft(string $token): ?array
    {
        $token = preg_replace('/[^a-f0-9]/', '', strtolower($token));
        if ($token === '') return null;
        $db = self::getConnection();
        $stmt = $db->prepare("SELECT payload FROM share_drafts WHERE token = :t AND created_at >= datetime('now', '-1 hour') LIMIT 1");
        $stmt->execute([':t' => $token]);
        $raw = $stmt->fetchColumn();
        $db->prepare("DELETE FROM share_drafts WHERE token = :t OR created_at < datetime('now', '-1 hour')")->execute([':t' => $token]);
        if (!$raw) return null;
        $data = json_decode((string)$raw, true);
        return is_array($data) ? $data : null;
    }

    // ------------------------------------------------------------------
    // Users & Authentication (Optional for Public, Required for Private)
    // ------------------------------------------------------------------

    public static function registerUser(string $username, string $password, ?string $email = null, string $avatarColor = '#10b981'): array
    {
        $username = trim(strip_tags($username));
        if (mb_strlen($username) < 3 || mb_strlen($username) > 30) {
            return ['success' => false, 'error' => 'Le pseudo doit contenir entre 3 et 30 caractères.'];
        }
        if (!preg_match('/^[a-zA-Z0-9_\-\. ]+$/u', $username)) {
            return ['success' => false, 'error' => 'Le pseudo contient des caractères non autorisés.'];
        }
        if (strlen($password) < 4) {
            return ['success' => false, 'error' => 'Le mot de passe doit contenir au moins 4 caractères.'];
        }
        if (!preg_match('/^#[0-9a-f]{6}$/i', $avatarColor)) {
            $avatarColor = '#10b981';
        }

        $db = self::getConnection();
        $check = $db->prepare("SELECT id FROM users WHERE username = :u LIMIT 1");
        $check->execute([':u' => $username]);
        if ($check->fetch()) {
            return ['success' => false, 'error' => 'Ce nom d\'utilisateur est déjà pris.'];
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $isAdmin = self::isNelsonAdmin(['username' => $username, 'email' => $email]) ? 1 : 0;
        $stmt = $db->prepare("
            INSERT INTO users (username, email, password_hash, avatar_color, is_admin, created_at, last_login)
            VALUES (:u, :e, :p, :c, :adm, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
        ");
        $stmt->execute([
            ':u' => $username,
            ':e' => !empty($email) ? trim($email) : null,
            ':p' => $hash,
            ':c' => $avatarColor,
            ':adm' => $isAdmin
        ]);

        $userId = (int)$db->lastInsertId();
        $token = self::createSession($userId);

        return [
            'success' => true,
            'token' => $token,
            'user' => [
                'id' => $userId,
                'username' => $username,
                'avatar_color' => $avatarColor,
                'email' => $email,
                'is_admin' => $isAdmin === 1
            ]
        ];
    }

    public static function loginUser(string $login, string $password): array
    {
        $login = trim($login);
        if ($login === '' || $password === '') {
            return ['success' => false, 'error' => 'Veuillez saisir votre pseudo et mot de passe.'];
        }

        $db = self::getConnection();
        $stmt = $db->prepare("SELECT * FROM users WHERE username = :u OR (email IS NOT NULL AND email = :u) LIMIT 1");
        $stmt->execute([':u' => $login]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string)$user['password_hash'])) {
            return ['success' => false, 'error' => 'Identifiants incorrects.'];
        }

        $userId = (int)$user['id'];
        $isAdmin = self::isNelsonAdmin($user);
        if ($isAdmin && empty($user['is_admin'])) {
            $db->prepare("UPDATE users SET is_admin = 1, last_login = CURRENT_TIMESTAMP WHERE id = :id")->execute([':id' => $userId]);
        } else {
            $db->prepare("UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = :id")->execute([':id' => $userId]);
        }
        $token = self::createSession($userId);

        return [
            'success' => true,
            'token' => $token,
            'user' => [
                'id' => $userId,
                'username' => $user['username'],
                'avatar_color' => $user['avatar_color'] ?? '#10b981',
                'avatar_url' => $user['avatar_url'] ?? null,
                'bio' => $user['bio'] ?? null,
                'email' => $user['email'],
                'is_admin' => $isAdmin
            ]
        ];
    }

    public static function createSession(int $userId): string
    {
        $token = bin2hex(random_bytes(32));
        $db = self::getConnection();
        $expires = gmdate('Y-m-d H:i:s', time() + (30 * 86400));
        $stmt = $db->prepare("INSERT INTO user_sessions (token, user_id, expires_at) VALUES (:t, :u, :e)");
        $stmt->execute([':t' => $token, ':u' => $userId, ':e' => $expires]);
        return $token;
    }

    public static function getUserBySession(?string $token): ?array
    {
        if (empty($token)) return null;
        $token = preg_replace('/[^a-f0-9]/', '', strtolower($token));
        if (strlen($token) !== 64) return null;

        $db = self::getConnection();
        $stmt = $db->prepare("
            SELECT u.id, u.username, u.email, u.avatar_color, u.avatar_url, u.bio, u.is_admin, u.created_at
            FROM user_sessions s
            JOIN users u ON u.id = s.user_id
            WHERE s.token = :t AND s.expires_at > CURRENT_TIMESTAMP
            LIMIT 1
        ");
        $stmt->execute([':t' => $token]);
        $row = $stmt->fetch();
        if ($row) {
            $row['is_admin'] = (int)($row['is_admin'] ?? 0) === 1 || self::isNelsonAdmin($row);
        }
        return $row ?: null;
    }

    public static function updateUserProfile(int $userId, ?string $newUsername = null, ?string $bio = null, ?string $avatarColor = null, ?string $avatarUrl = null, bool $clearAvatar = false): array
    {
        $db = self::getConnection();
        $curStmt = $db->prepare("SELECT id, username, email, avatar_color, avatar_url, bio, is_admin FROM users WHERE id = :id LIMIT 1");
        $curStmt->execute([':id' => $userId]);
        $cur = $curStmt->fetch();
        if (!$cur) {
            return ['success' => false, 'error' => 'Compte introuvable.'];
        }

        $oldUsername = (string)$cur['username'];
        $finalUsername = $oldUsername;
        if ($newUsername !== null && trim($newUsername) !== '') {
            $cand = mb_substr(trim(strip_tags($newUsername)), 0, 32);
            if (mb_strlen($cand) < 2) {
                return ['success' => false, 'error' => 'Le nom doit contenir au moins 2 caractères.'];
            }
            if (strcasecmp($cand, $oldUsername) !== 0) {
                $chk = $db->prepare("SELECT id FROM users WHERE LOWER(username) = LOWER(:u) AND id != :id LIMIT 1");
                $chk->execute([':u' => $cand, ':id' => $userId]);
                if ($chk->fetch()) {
                    return ['success' => false, 'error' => 'Ce nom d\'utilisateur est déjà pris.'];
                }
            }
            $finalUsername = $cand;
        }

        $finalBio = $bio !== null ? mb_substr(trim(strip_tags($bio)), 0, 120) : ($cur['bio'] ?? null);
        $finalColor = ($avatarColor !== null && preg_match('/^#[0-9a-f]{6}$/i', $avatarColor)) ? $avatarColor : ($cur['avatar_color'] ?? '#10b981');
        $finalAvatar = $clearAvatar ? null : ($avatarUrl !== null ? self::sanitizeFileUrl($avatarUrl) : ($cur['avatar_url'] ?? null));

        $upd = $db->prepare("UPDATE users SET username = :u, bio = :b, avatar_color = :c, avatar_url = :a WHERE id = :id");
        $upd->execute([
            ':u' => $finalUsername,
            ':b' => $finalBio,
            ':c' => $finalColor,
            ':a' => $finalAvatar,
            ':id' => $userId
        ]);

        // Keep room_presence in sync if username or color changed
        if (strcasecmp($finalUsername, $oldUsername) !== 0) {
            try {
                $db->prepare("UPDATE room_presence SET username = :nu, avatar_color = :c WHERE LOWER(username) = LOWER(:ou)")
                    ->execute([':nu' => $finalUsername, ':c' => $finalColor, ':ou' => $oldUsername]);
            } catch (Throwable $e) {
                // Ignore unique collision if new name already present
            }
        } else {
            $db->prepare("UPDATE room_presence SET avatar_color = :c WHERE LOWER(username) = LOWER(:ou)")
                ->execute([':c' => $finalColor, ':ou' => $oldUsername]);
        }

        return [
            'success' => true,
            'user' => [
                'id' => $userId,
                'username' => $finalUsername,
                'email' => $cur['email'],
                'avatar_color' => $finalColor,
                'avatar_url' => $finalAvatar,
                'bio' => $finalBio,
                'is_admin' => (int)($cur['is_admin'] ?? 0) === 1 || self::isNelsonAdmin($cur)
            ]
        ];
    }

    public static function deleteSession(?string $token): void
    {
        if (empty($token)) return;
        $token = preg_replace('/[^a-f0-9]/', '', strtolower($token));
        if ($token === '') return;
        $db = self::getConnection();
        $db->prepare("DELETE FROM user_sessions WHERE token = :t")->execute([':t' => $token]);
    }

    public static function getAuthUser(): ?array
    {
        // Try Authorization Bearer
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if (preg_match('/Bearer\s+([a-f0-9]{64})/i', $authHeader, $m)) {
            $user = self::getUserBySession($m[1]);
            if ($user) return $user;
        }

        // Try Cookie
        $cookieToken = $_COOKIE['openchat_token'] ?? '';
        if (!empty($cookieToken)) {
            $user = self::getUserBySession($cookieToken);
            if ($user) return $user;
        }

        // Try Query / Body parameter
        $paramToken = $_GET['auth_token'] ?? ($_POST['auth_token'] ?? '');
        if (!empty($paramToken)) {
            $user = self::getUserBySession((string)$paramToken);
            if ($user) return $user;
        }

        return null;
    }

    public static function isNelsonAdmin(?array $user = null): bool
    {
        if ($user === null) {
            $user = self::getAuthUser();
        }
        if (!$user) {
            return false;
        }

        if (!empty($user['is_admin'])) {
            return true;
        }

        $uname = strtolower(trim((string)($user['username'] ?? '')));
        $email = strtolower(trim((string)($user['email'] ?? '')));

        $nelsonNames = ['nelson', 'nelson pro', 'nelsonpro', 'nelson-pro', 'nelsonsiebi', 'nelson siebi', 'nelsontest'];
        if (in_array($uname, $nelsonNames, true) || str_starts_with($email, 'nelson')) {
            if (!empty($user['id'])) {
                try {
                    $db = self::getConnection();
                    $db->prepare("UPDATE users SET is_admin = 1 WHERE id = :id")->execute([':id' => $user['id']]);
                } catch (\Throwable $e) {}
            }
            return true;
        }

        return false;
    }

    public static function getSetting(string $key, ?string $default = null): ?string
    {
        $db = self::getConnection();
        $stmt = $db->prepare("SELECT setting_value FROM app_settings WHERE setting_key = :k LIMIT 1");
        $stmt->execute([':k' => $key]);
        $val = $stmt->fetchColumn();
        return ($val !== false && $val !== null) ? (string)$val : $default;
    }

    public static function setSetting(string $key, string $value): bool
    {
        $db = self::getConnection();
        $stmt = $db->prepare("
            INSERT INTO app_settings (setting_key, setting_value, updated_at)
            VALUES (:k, :v, CURRENT_TIMESTAMP)
            ON CONFLICT(setting_key) DO UPDATE SET setting_value = :v, updated_at = CURRENT_TIMESTAMP
        ");
        return $stmt->execute([':k' => $key, ':v' => $value]);
    }

    public static function getPublicAccessCode(): string
    {
        $code = self::getSetting('public_access_code');
        if ($code === null || $code === '') {
            $code = 'openchat2026';
            self::setSetting('public_access_code', $code);
        }
        return $code;
    }

    public static function setPublicAccessCode(string $newCode): bool
    {
        $newCode = trim($newCode);
        if ($newCode === '') {
            return false;
        }
        return self::setSetting('public_access_code', $newCode);
    }

    public static function getPublicAccessHash(string $code): string
    {
        return hash('sha256', 'openchat_public_salt_' . $code);
    }

    public static function isPublicProtectionEnabled(): bool
    {
        $val = self::getSetting('public_protection_enabled');
        if ($val === null) {
            // Par défaut désactivé pour éviter de bloquer ou déranger les utilisateurs
            return false;
        }
        return $val === '1' || $val === 'true';
    }

    public static function setPublicProtectionEnabled(bool $enabled): bool
    {
        return self::setSetting('public_protection_enabled', $enabled ? '1' : '0');
    }

    public static function hasPublicAccess(?array $authUser = null): bool
    {
        // 0. Si la protection est désactivée, accès libre sans mot de passe
        if (!self::isPublicProtectionEnabled()) {
            return true;
        }

        // 1. Nelson Admin a toujours un accès direct
        if (self::isNelsonAdmin($authUser)) {
            return true;
        }

        // 2. Tout utilisateur connecté a un accès direct sans mot de passe
        if ($authUser !== null) {
            return true;
        }

        $currentCode = self::getPublicAccessCode();
        $validHash = self::getPublicAccessHash($currentCode);

        // 3. Cookie de déverrouillage
        $cookieHash = trim((string)($_COOKIE['openchat_public_access'] ?? ''));
        if ($cookieHash !== '' && hash_equals($validHash, $cookieHash)) {
            return true;
        }

        // 4. Check HTTP headers (for API / SSE calls)
        $headerCode = trim((string)($_SERVER['HTTP_X_ACCESS_CODE'] ?? ''));
        if ($headerCode !== '' && hash_equals($currentCode, $headerCode)) {
            return true;
        }
        $headerHash = trim((string)($_SERVER['HTTP_X_PUBLIC_ACCESS'] ?? ''));
        if ($headerHash !== '' && hash_equals($validHash, $headerHash)) {
            return true;
        }

        // 5. Check query/body param
        $paramCode = trim((string)($_REQUEST['public_access_code'] ?? ''));
        if ($paramCode !== '' && hash_equals($currentCode, $paramCode)) {
            return true;
        }

        return false;
    }

    public static function purgeOldData(): void
    {
        try {
            $db = self::getConnection();
            $hours = Config::MESSAGE_RETENTION_HOURS;
            $cutoff = gmdate('Y-m-d H:i:s', strtotime("-{$hours} hours"));

            // Identify guest-only ephemeral rooms:
            // Exclude 'public', 'nelson-private', 'dm-%', rooms created by a registered user,
            // and rooms where any registered user has sent a message or has presence.
            $ephemeralRoomSql = "
                SELECT r.code
                FROM rooms r
                WHERE r.code NOT IN ('public', 'nelson-private')
                  AND r.code NOT LIKE 'dm-%'
                  AND (r.created_by_user_id IS NULL OR NOT EXISTS (SELECT 1 FROM users u WHERE u.id = r.created_by_user_id))
                  AND NOT EXISTS (
                      SELECT 1 FROM messages m
                      INNER JOIN users u ON LOWER(u.username) = LOWER(m.sender)
                      WHERE m.room_code = r.code
                  )
                  AND NOT EXISTS (
                      SELECT 1 FROM room_presence p
                      INNER JOIN users u ON LOWER(u.username) = LOWER(p.username)
                      WHERE p.room_code = r.code
                  )
            ";

            // Find old files in ephemeral guest-only rooms to delete physically
            $stmt = $db->prepare("
                SELECT file_url FROM messages
                WHERE created_at < :cutoff
                  AND file_url IS NOT NULL
                  AND room_code IN ({$ephemeralRoomSql})
            ");
            $stmt->execute([':cutoff' => $cutoff]);
            $files = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $uploadsDir = Config::getUploadsDir();
            foreach ($files as $fileUrl) {
                $base = basename((string)parse_url((string)$fileUrl, PHP_URL_PATH));
                if ($base === '' || $base === '.gitkeep') continue;
                $filePath = $uploadsDir . DIRECTORY_SEPARATOR . $base;
                if (is_file($filePath)) {
                    @unlink($filePath);
                }
            }

            // Delete messages older than 24h ONLY inside guest-only ephemeral rooms
            $del = $db->prepare("
                DELETE FROM messages
                WHERE created_at < :cutoff
                  AND room_code IN ({$ephemeralRoomSql})
            ");
            $del->execute([':cutoff' => $cutoff]);

            $db->exec("DELETE FROM share_drafts WHERE created_at < datetime('now', '-1 hour')");
            $db->exec("DELETE FROM room_presence WHERE last_seen < datetime('now', '-1 day')");
        } catch (Throwable $e) {
            // Silently ignore during runtime
        }
    }

    public static function sanitizeCode(string $code): string
    {
        $code = strtolower(trim($code));
        $code = preg_replace('/[^a-z0-9_-]/', '', $code);
        return substr($code, 0, 50);
    }

    // =========================================================================
    // ADMIN DASHBOARD METHODS (NELSON PRO ONLY)
    // =========================================================================

    public static function getAdminStats(): array
    {
        $db = self::getConnection();
        $totalUsers = (int)$db->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $usersToday = (int)$db->query("SELECT COUNT(*) FROM users WHERE created_at >= datetime('now', '-24 hours')")->fetchColumn();
        $totalRooms = (int)$db->query("SELECT COUNT(*) FROM rooms")->fetchColumn();
        $dmRooms = (int)$db->query("SELECT COUNT(*) FROM rooms WHERE code LIKE 'dm-%'")->fetchColumn();
        $totalMessages = (int)$db->query("SELECT COUNT(*) FROM messages")->fetchColumn();
        $messages24h = (int)$db->query("SELECT COUNT(*) FROM messages WHERE created_at >= datetime('now', '-24 hours')")->fetchColumn();
        $mediaMessages = (int)$db->query("SELECT COUNT(*) FROM messages WHERE type IN ('image','video','audio','voice','file','album')")->fetchColumn();
        $onlineNow = (int)$db->query("SELECT COUNT(DISTINCT LOWER(username)) FROM room_presence WHERE last_seen >= datetime('now', '-5 minutes')")->fetchColumn();

        $ephemeralRooms = (int)$db->query("
            SELECT COUNT(*) FROM rooms r
            WHERE r.code NOT IN ('public', 'nelson-private')
              AND r.code NOT LIKE 'dm-%'
              AND (r.created_by_user_id IS NULL OR NOT EXISTS (SELECT 1 FROM users u WHERE u.id = r.created_by_user_id))
              AND NOT EXISTS (SELECT 1 FROM messages m INNER JOIN users u ON LOWER(u.username) = LOWER(m.sender) WHERE m.room_code = r.code)
              AND NOT EXISTS (SELECT 1 FROM room_presence p INNER JOIN users u ON LOWER(u.username) = LOWER(p.username) WHERE p.room_code = r.code)
        ")->fetchColumn();

        $dbPath = Config::getDatabasePath();
        $dbSize = is_file($dbPath) ? (int)filesize($dbPath) : 0;

        return [
            'total_users' => $totalUsers,
            'users_24h' => $usersToday,
            'total_rooms' => $totalRooms,
            'dm_rooms' => $dmRooms,
            'ephemeral_rooms' => $ephemeralRooms,
            'protected_rooms' => max(0, $totalRooms - $ephemeralRooms),
            'total_messages' => $totalMessages,
            'messages_24h' => $messages24h,
            'media_messages' => $mediaMessages,
            'online_now' => $onlineNow,
            'db_size_bytes' => $dbSize,
            'public_protection_enabled' => self::isPublicProtectionEnabled(),
            'public_access_code' => self::getPublicAccessCode(),
            'retention_hours' => Config::MESSAGE_RETENTION_HOURS,
        ];
    }

    public static function getAdminOnlineUsers(): array
    {
        $db = self::getConnection();
        $stmt = $db->query("
            SELECT p.username, p.room_code, p.avatar_color, p.last_seen,
                   CAST((strftime('%s', 'now') - strftime('%s', p.last_seen)) AS INTEGER) AS seconds_ago,
                   u.id AS user_id, u.is_admin, u.email
            FROM room_presence p
            LEFT JOIN users u ON LOWER(u.username) = LOWER(p.username)
            WHERE p.last_seen >= datetime('now', '-5 minutes')
            ORDER BY p.last_seen DESC
            LIMIT 100
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getAdminUsers(string $search = '', int $limit = 100): array
    {
        $db = self::getConnection();
        $sql = "
            SELECT u.id, u.username, u.email, u.avatar_color, u.is_admin, u.created_at, u.last_login,
                   (SELECT COUNT(*) FROM messages m WHERE LOWER(m.sender) = LOWER(u.username)) AS message_count,
                   (SELECT MAX(p.last_seen) FROM room_presence p WHERE LOWER(p.username) = LOWER(u.username)) AS last_seen,
                   (SELECT p.room_code FROM room_presence p WHERE LOWER(p.username) = LOWER(u.username) AND p.last_seen >= datetime('now', '-5 minutes') ORDER BY p.last_seen DESC LIMIT 1) AS active_room
            FROM users u
        ";
        $params = [];
        if (trim($search) !== '') {
            $sql .= " WHERE LOWER(u.username) LIKE :q OR LOWER(COALESCE(u.email, '')) LIKE :q ";
            $params[':q'] = '%' . strtolower(trim($search)) . '%';
        }
        $sql .= " ORDER BY u.last_login DESC, u.created_at DESC LIMIT " . max(1, min(300, $limit));
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function getAdminRooms(string $filter = 'all', int $limit = 150): array
    {
        $db = self::getConnection();
        $stmt = $db->query("
            SELECT r.id, r.code, r.title, r.created_by_user_id, r.created_at, r.last_activity,
                   cu.username AS creator_username,
                   (SELECT COUNT(*) FROM messages m WHERE m.room_code = r.code) AS message_count,
                   (SELECT COUNT(*) FROM room_presence p WHERE p.room_code = r.code AND p.last_seen >= datetime('now', '-5 minutes')) AS online_count,
                   CASE
                       WHEN r.code IN ('public', 'nelson-private') OR r.code LIKE 'dm-%'
                         OR (r.created_by_user_id IS NOT NULL AND EXISTS (SELECT 1 FROM users u WHERE u.id = r.created_by_user_id))
                         OR EXISTS (SELECT 1 FROM messages m INNER JOIN users u ON LOWER(u.username) = LOWER(m.sender) WHERE m.room_code = r.code)
                         OR EXISTS (SELECT 1 FROM room_presence p INNER JOIN users u ON LOWER(u.username) = LOWER(p.username) WHERE p.room_code = r.code)
                       THEN 1 ELSE 0
                   END AS is_protected
            FROM rooms r
            LEFT JOIN users cu ON cu.id = r.created_by_user_id
            ORDER BY online_count DESC, r.last_activity DESC
            LIMIT " . max(1, min(300, $limit)) . "
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($filter === 'ephemeral') {
            return array_values(array_filter($rows, fn($r) => (int)$r['is_protected'] === 0));
        }
        if ($filter === 'protected') {
            return array_values(array_filter($rows, fn($r) => (int)$r['is_protected'] === 1 && !str_starts_with($r['code'], 'dm-')));
        }
        if ($filter === 'dm') {
            return array_values(array_filter($rows, fn($r) => str_starts_with($r['code'], 'dm-')));
        }
        return $rows;
    }

    public static function getAdminRecentMessages(int $limit = 50): array
    {
        $db = self::getConnection();
        $stmt = $db->prepare("
            SELECT m.id, m.room_code, m.sender, m.type, m.content, m.file_name, m.created_at,
                   u.id AS sender_user_id, u.is_admin AS sender_is_admin
            FROM messages m
            LEFT JOIN users u ON LOWER(u.username) = LOWER(m.sender)
            WHERE m.type != 'peer_joined'
            ORDER BY m.id DESC
            LIMIT :lim
        ");
        $stmt->bindValue(':lim', max(1, min(200, $limit)), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function adminClearRoom(string $code): int
    {
        $code = self::sanitizeCode($code);
        if ($code === '') return 0;
        $db = self::getConnection();
        $stmt = $db->prepare("DELETE FROM messages WHERE room_code = :code");
        $stmt->execute([':code' => $code]);
        return $stmt->rowCount();
    }

    public static function adminDeleteRoom(string $code): bool
    {
        $code = self::sanitizeCode($code);
        if ($code === '' || $code === 'public') return false;
        $db = self::getConnection();
        $db->prepare("DELETE FROM messages WHERE room_code = :code")->execute([':code' => $code]);
        $db->prepare("DELETE FROM room_presence WHERE room_code = :code")->execute([':code' => $code]);
        $stmt = $db->prepare("DELETE FROM rooms WHERE code = :code");
        $stmt->execute([':code' => $code]);
        return $stmt->rowCount() > 0;
    }

    public static function adminDeleteMessage(int $messageId): bool
    {
        $db = self::getConnection();
        $stmt = $db->prepare("DELETE FROM messages WHERE id = :id");
        $stmt->execute([':id' => $messageId]);
        return $stmt->rowCount() > 0;
    }

    // =========================================================================
    // WHATSAPP-STYLE CONVERSATIONS LIST (WITH PREVIEWS, UNREAD, READ TICKS)
    // =========================================================================

    public static function getChatList(array $requestedCodes, string $me, ?array $authUser = null): array
    {
        $db = self::getConnection();
        $meClean = mb_substr(trim(strip_tags($me)), 0, 32);
        if ($authUser && !empty($authUser['username'])) {
            $meClean = (string)$authUser['username'];
        }

        // Always include 'public'
        $codesSet = ['public' => true];

        // Add any valid requested codes from client's recent list
        foreach ($requestedCodes as $c) {
            $sc = self::sanitizeCode((string)$c);
            if ($sc !== '') {
                $codesSet[$sc] = true;
            }
        }

        // If authenticated, also include all DMs involving this user & rooms created by this user
        if ($authUser && !empty($authUser['username'])) {
            $uLower = strtolower((string)$authUser['username']);
            $uId = (int)$authUser['id'];
            $dmStmt = $db->prepare("
                SELECT code FROM rooms
                WHERE (code LIKE 'dm-%' AND (LOWER(title) LIKE :p1 OR LOWER(title) LIKE :p2))
                   OR created_by_user_id = :uid
                ORDER BY last_activity DESC
                LIMIT 50
            ");
            $dmStmt->execute([
                ':p1' => 'dm:' . $uLower . ':%',
                ':p2' => '%:' . $uLower,
                ':uid' => $uId
            ]);
            foreach ($dmStmt->fetchAll(PDO::FETCH_COLUMN) as $c) {
                $codesSet[(string)$c] = true;
            }
        }

        $codes = array_keys($codesSet);
        if (empty($codes)) {
            $codes = ['public'];
        }

        $placeholders = implode(',', array_fill(0, count($codes), '?'));
        $roomStmt = $db->prepare("SELECT * FROM rooms WHERE code IN ({$placeholders})");
        $roomStmt->execute($codes);
        $roomRows = $roomStmt->fetchAll(PDO::FETCH_ASSOC);

        $roomsByCode = [];
        foreach ($roomRows as $r) {
            $roomsByCode[$r['code']] = $r;
        }
        if (!isset($roomsByCode['public'])) {
            $roomsByCode['public'] = self::getOrCreateRoom('public', 'Salon Public Général');
        }

        $out = [];
        foreach ($roomsByCode as $code => $room) {
            $isPublic = ($code === 'public');
            $isDm = str_starts_with($code, 'dm-');

            // Skip DMs if not logged in
            if ($isDm && !$authUser) {
                continue;
            }

            $displayTitle = $isPublic ? 'Salon public' : (string)($room['title'] ?: $code);
            $dmTarget = '';
            $avatarUrl = null;
            $avatarColor = $isPublic ? '#10b981' : '#6366f1';

            if ($isDm && !empty($room['title']) && str_starts_with((string)$room['title'], 'DM:')) {
                $parts = explode(':', substr((string)$room['title'], 3));
                if (count($parts) >= 2) {
                    $uCurrent = strtolower($meClean);
                    $targetName = ($uCurrent === strtolower($parts[0])) ? $parts[1] : $parts[0];
                    $tUser = self::getUserByName($targetName);
                    if ($tUser) {
                        $dmTarget = (string)$tUser['username'];
                        $avatarColor = (string)($tUser['avatar_color'] ?? '#6366f1');
                        $avatarUrl = $tUser['avatar_url'] ?? null;
                    } else {
                        $dmTarget = $targetName;
                    }
                    $displayTitle = $dmTarget ?: 'Discussion privée';
                }
            }

            // Latest non-peer_joined message
            $lastStmt = $db->prepare("
                SELECT id, sender, type, content, file_name, created_at
                FROM messages
                WHERE room_code = :room AND type != 'peer_joined'
                ORDER BY id DESC
                LIMIT 1
            ");
            $lastStmt->execute([':room' => $code]);
            $lastMsg = $lastStmt->fetch(PDO::FETCH_ASSOC) ?: null;

            // My last read ID in this room
            $myLastReadId = 0;
            if ($meClean !== '') {
                $mrStmt = $db->prepare("
                    SELECT COALESCE(MAX(last_read_id), 0)
                    FROM room_presence
                    WHERE room_code = :room AND LOWER(username) = LOWER(:me)
                ");
                $mrStmt->execute([':room' => $code, ':me' => $meClean]);
                $myLastReadId = (int)$mrStmt->fetchColumn();
            }

            // Unread count (messages after myLastReadId, not sent by me, not system/peer_joined)
            $unreadCount = 0;
            if ($lastMsg) {
                $uStmt = $db->prepare("
                    SELECT COUNT(*)
                    FROM messages
                    WHERE room_code = :room
                      AND id > :rid
                      AND type NOT IN ('system', 'peer_joined')
                      AND LOWER(sender) != LOWER(:me)
                ");
                $uStmt->execute([':room' => $code, ':rid' => $myLastReadId, ':me' => $meClean]);
                $unreadCount = (int)$uStmt->fetchColumn();
            }

            // Read status on last message if sent by me
            $lastMsgOut = null;
            if ($lastMsg) {
                $isMine = ($meClean !== '' && strcasecmp((string)$lastMsg['sender'], $meClean) === 0);
                $readStatus = 'sent';
                if ($isMine) {
                    $peerMaxRead = self::getRoomMaxReadId($code, $meClean);
                    $peerCount = self::getPeerCount($code, $meClean);
                    if ($peerMaxRead >= (int)$lastMsg['id']) {
                        $readStatus = 'read';
                    } elseif ($peerCount > 0) {
                        $readStatus = 'delivered';
                    }
                }
                $lastMsgOut = [
                    'id' => (int)$lastMsg['id'],
                    'sender' => (string)$lastMsg['sender'],
                    'type' => (string)$lastMsg['type'],
                    'content' => mb_substr((string)$lastMsg['content'], 0, 140),
                    'file_name' => $lastMsg['file_name'] ?? null,
                    'created_at' => (string)$lastMsg['created_at'],
                    'is_mine' => $isMine,
                    'read_status' => $readStatus
                ];
            }

            $onlineStmt = $db->prepare("
                SELECT COUNT(DISTINCT LOWER(username))
                FROM room_presence
                WHERE room_code = :room AND last_seen >= datetime('now', '-45 seconds')
            ");
            $onlineStmt->execute([':room' => $code]);
            $onlineCount = (int)$onlineStmt->fetchColumn();

            $typing = self::getTyping($code, $meClean);
            $activeCallCount = self::callGetActiveCount($code);

            $out[] = [
                'code' => $code,
                'title' => $displayTitle,
                'is_public' => $isPublic,
                'is_dm' => $isDm,
                'dm_target' => $dmTarget,
                'avatar_color' => $avatarColor,
                'avatar_url' => $avatarUrl,
                'online_count' => $onlineCount,
                'unread_count' => $unreadCount,
                'typing_users' => $typing,
                'active_call_count' => $activeCallCount,
                'last_message' => $lastMsgOut,
                'last_activity' => $lastMsg ? (string)$lastMsg['created_at'] : (string)($room['last_activity'] ?? $room['created_at'] ?? '')
            ];
        }

        // Sort: public pinned first OR by latest activity descending (with public always pinned at top like WhatsApp pinned chat)
        usort($out, function (array $a, array $b): int {
            if ($a['is_public'] !== $b['is_public']) {
                return $a['is_public'] ? -1 : 1;
            }
            return strcmp((string)$b['last_activity'], (string)$a['last_activity']);
        });

        return $out;
    }

    // =========================================================================
    // GROUP VOICE CALLS (WEBRTC SIGNALING)
    // =========================================================================

    public static function callPruneStale(): void
    {
        $db = self::getConnection();
        $db->exec("DELETE FROM call_participants WHERE last_seen < datetime('now', '-25 seconds')");
        $db->exec("DELETE FROM call_signals WHERE created_at < datetime('now', '-60 seconds')");
    }

    public static function callJoin(string $roomCode, string $peerId, string $username, string $avatarColor = '#10b981', ?string $avatarUrl = null): array
    {
        $roomCode = self::sanitizeCode($roomCode);
        $peerId = preg_replace('/[^a-zA-Z0-9_-]/', '', $peerId);
        $username = mb_substr(trim(strip_tags($username)), 0, 32) ?: 'Invité';
        self::callPruneStale();

        $db = self::getConnection();
        $cntStmt = $db->prepare("SELECT COUNT(*) FROM call_participants WHERE room_code = :room AND peer_id != :peer");
        $cntStmt->execute([':room' => $roomCode, ':peer' => $peerId]);
        $isHost = ((int)$cntStmt->fetchColumn() === 0) ? 1 : 0;

        $stmt = $db->prepare("
            INSERT INTO call_participants (room_code, peer_id, username, avatar_color, avatar_url, muted, is_host, joined_at, last_seen)
            VALUES (:room, :peer, :user, :color, :avatar, 0, :host, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
            ON CONFLICT(room_code, peer_id) DO UPDATE SET
                username = excluded.username,
                avatar_color = excluded.avatar_color,
                avatar_url = excluded.avatar_url,
                last_seen = CURRENT_TIMESTAMP
        ");
        $stmt->execute([
            ':room' => $roomCode,
            ':peer' => $peerId,
            ':user' => $username,
            ':color' => $avatarColor,
            ':avatar' => self::sanitizeFileUrl($avatarUrl),
            ':host' => $isHost
        ]);
        return self::callGetParticipants($roomCode);
    }

    public static function callLeave(string $roomCode, string $peerId): bool
    {
        $roomCode = self::sanitizeCode($roomCode);
        $peerId = preg_replace('/[^a-zA-Z0-9_-]/', '', $peerId);
        $db = self::getConnection();

        $hostStmt = $db->prepare("SELECT is_host FROM call_participants WHERE room_code = :room AND peer_id = :peer LIMIT 1");
        $hostStmt->execute([':room' => $roomCode, ':peer' => $peerId]);
        $wasHost = ((int)$hostStmt->fetchColumn() === 1);

        if ($wasHost) {
            // Creator/host left -> cleanly end the call for all participants in the room
            $db->prepare("DELETE FROM call_participants WHERE room_code = :room")->execute([':room' => $roomCode]);
            $db->prepare("DELETE FROM call_signals WHERE room_code = :room")->execute([':room' => $roomCode]);
            return true;
        }

        $db->prepare("DELETE FROM call_participants WHERE room_code = :room AND peer_id = :peer")
           ->execute([':room' => $roomCode, ':peer' => $peerId]);
        $db->prepare("DELETE FROM call_signals WHERE room_code = :room AND (from_peer = :peer OR to_peer = :peer)")
           ->execute([':room' => $roomCode, ':peer' => $peerId]);
        return false;
    }

    public static function callHeartbeat(string $roomCode, string $peerId, ?bool $muted = null): array
    {
        $roomCode = self::sanitizeCode($roomCode);
        $peerId = preg_replace('/[^a-zA-Z0-9_-]/', '', $peerId);
        self::callPruneStale();
        $db = self::getConnection();

        // Check if this peer is still in the call (if not, host ended the call!)
        $chk = $db->prepare("SELECT 1 FROM call_participants WHERE room_code = :room AND peer_id = :peer LIMIT 1");
        $chk->execute([':room' => $roomCode, ':peer' => $peerId]);
        if (!$chk->fetchColumn()) {
            return ['call_ended' => true, 'participants' => []];
        }

        if ($muted !== null) {
            $db->prepare("UPDATE call_participants SET last_seen = CURRENT_TIMESTAMP, muted = :m WHERE room_code = :room AND peer_id = :peer")
               ->execute([':m' => $muted ? 1 : 0, ':room' => $roomCode, ':peer' => $peerId]);
        } else {
            $db->prepare("UPDATE call_participants SET last_seen = CURRENT_TIMESTAMP WHERE room_code = :room AND peer_id = :peer")
               ->execute([':room' => $roomCode, ':peer' => $peerId]);
        }
        return ['call_ended' => false, 'participants' => self::callGetParticipants($roomCode)];
    }

    public static function callGetParticipants(string $roomCode): array
    {
        $roomCode = self::sanitizeCode($roomCode);
        self::callPruneStale();
        $stmt = self::getConnection()->prepare("
            SELECT peer_id, username, avatar_color, avatar_url, muted, is_host, joined_at
            FROM call_participants
            WHERE room_code = :room
            ORDER BY is_host DESC, joined_at ASC
        ");
        $stmt->execute([':room' => $roomCode]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function callGetActiveCount(string $roomCode): int
    {
        $roomCode = self::sanitizeCode($roomCode);
        $stmt = self::getConnection()->prepare("
            SELECT COUNT(*) FROM call_participants
            WHERE room_code = :room AND last_seen >= datetime('now', '-25 seconds')
        ");
        $stmt->execute([':room' => $roomCode]);
        return (int)$stmt->fetchColumn();
    }

    public static function callSendSignal(string $roomCode, string $fromPeer, string $toPeer, string $type, string $payload): int
    {
        $roomCode = self::sanitizeCode($roomCode);
        $fromPeer = preg_replace('/[^a-zA-Z0-9_-]/', '', $fromPeer);
        $toPeer = preg_replace('/[^a-zA-Z0-9_-]/', '', $toPeer);
        $db = self::getConnection();
        $stmt = $db->prepare("
            INSERT INTO call_signals (room_code, from_peer, to_peer, type, payload)
            VALUES (:room, :from, :to, :type, :payload)
        ");
        $stmt->execute([
            ':room' => $roomCode,
            ':from' => $fromPeer,
            ':to' => $toPeer,
            ':type' => $type,
            ':payload' => $payload
        ]);
        return (int)$db->lastInsertId();
    }

    public static function callPollSignals(string $roomCode, string $toPeer, int $sinceId = 0): array
    {
        $roomCode = self::sanitizeCode($roomCode);
        $toPeer = preg_replace('/[^a-zA-Z0-9_-]/', '', $toPeer);
        $stmt = self::getConnection()->prepare("
            SELECT id, from_peer, to_peer, type, payload
            FROM call_signals
            WHERE room_code = :room AND to_peer = :to AND id > :sid
            ORDER BY id ASC
            LIMIT 100
        ");
        $stmt->execute([':room' => $roomCode, ':to' => $toPeer, ':sid' => $sinceId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // =========================================================================
    // 24H STORIES / STATUTS
    // =========================================================================

    public static function pruneExpiredStories(): void
    {
        $db = self::getConnection();
        $db->exec("DELETE FROM story_views WHERE story_id IN (SELECT id FROM stories WHERE expires_at <= CURRENT_TIMESTAMP)");
        $db->exec("DELETE FROM stories WHERE expires_at <= CURRENT_TIMESTAMP");
    }

    public static function createStory(string $username, ?int $userId, string $avatarColor, ?string $avatarUrl, string $type, string $content, ?string $mediaUrl = null, string $bgColor = '#10b981'): array
    {
        self::pruneExpiredStories();
        $db = self::getConnection();
        $username = mb_substr(trim(strip_tags($username)), 0, 32) ?: 'Invité';
        $type = in_array($type, ['text', 'image', 'video'], true) ? $type : 'text';
        $content = mb_substr(trim($content), 0, 400);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + 86400);

        $stmt = $db->prepare("
            INSERT INTO stories (username, user_id, avatar_color, avatar_url, type, content, media_url, bg_color, expires_at)
            VALUES (:u, :uid, :col, :av, :t, :c, :m, :bg, :exp)
        ");
        $stmt->execute([
            ':u' => $username,
            ':uid' => $userId,
            ':col' => $avatarColor ?: '#10b981',
            ':av' => self::sanitizeFileUrl($avatarUrl),
            ':t' => $type,
            ':c' => $content,
            ':m' => self::sanitizeFileUrl($mediaUrl),
            ':bg' => $bgColor ?: '#10b981',
            ':exp' => $expiresAt
        ]);

        return [
            'id' => (int)$db->lastInsertId(),
            'username' => $username,
            'type' => $type,
            'content' => $content,
            'media_url' => self::sanitizeFileUrl($mediaUrl),
            'bg_color' => $bgColor,
            'created_at' => gmdate('Y-m-d H:i:s'),
            'expires_at' => $expiresAt
        ];
    }

    public static function getActiveStories(string $viewer = ''): array
    {
        self::pruneExpiredStories();
        $db = self::getConnection();
        $viewerClean = mb_substr(trim(strip_tags($viewer)), 0, 32);

        $stmt = $db->query("
            SELECT s.id, s.username, s.user_id, s.avatar_color, s.avatar_url, s.type, s.content, s.media_url, s.bg_color, s.created_at, s.expires_at,
                   u.avatar_url AS user_avatar_url, u.avatar_color AS user_avatar_color,
                   (SELECT COUNT(*) FROM story_views v WHERE v.story_id = s.id) AS view_count
            FROM stories s
            LEFT JOIN users u ON LOWER(u.username) = LOWER(s.username)
            WHERE s.expires_at > CURRENT_TIMESTAMP
            ORDER BY s.created_at ASC
        ");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $viewedIds = [];
        if ($viewerClean !== '') {
            $vStmt = $db->prepare("SELECT story_id FROM story_views WHERE LOWER(viewer) = LOWER(:v)");
            $vStmt->execute([':v' => $viewerClean]);
            foreach ($vStmt->fetchAll(PDO::FETCH_COLUMN) as $sid) {
                $viewedIds[(int)$sid] = true;
            }
        }

        // Group stories by author
        $groups = [];
        foreach ($rows as $r) {
            $key = strtolower((string)$r['username']);
            $id = (int)$r['id'];
            $isViewed = isset($viewedIds[$id]) || ($viewerClean !== '' && strcasecmp((string)$r['username'], $viewerClean) === 0);
            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'username' => (string)$r['username'],
                    'avatar_color' => (string)($r['user_avatar_color'] ?: $r['avatar_color'] ?: '#10b981'),
                    'avatar_url' => $r['user_avatar_url'] ?: $r['avatar_url'],
                    'is_mine' => ($viewerClean !== '' && strcasecmp((string)$r['username'], $viewerClean) === 0),
                    'has_unviewed' => false,
                    'latest_at' => (string)$r['created_at'],
                    'items' => []
                ];
            }
            if (!$isViewed) {
                $groups[$key]['has_unviewed'] = true;
            }
            $groups[$key]['latest_at'] = (string)$r['created_at'];
            $groups[$key]['items'][] = [
                'id' => $id,
                'type' => (string)$r['type'],
                'content' => (string)$r['content'],
                'media_url' => $r['media_url'],
                'bg_color' => (string)$r['bg_color'],
                'created_at' => (string)$r['created_at'],
                'view_count' => (int)$r['view_count'],
                'viewed' => $isViewed
            ];
        }

        $list = array_values($groups);
        usort($list, function (array $a, array $b): int {
            if ($a['is_mine'] !== $b['is_mine']) return $a['is_mine'] ? -1 : 1;
            if ($a['has_unviewed'] !== $b['has_unviewed']) return $a['has_unviewed'] ? -1 : 1;
            return strcmp((string)$b['latest_at'], (string)$a['latest_at']);
        });
        return $list;
    }

    public static function markStoryViewed(int $storyId, string $viewer): void
    {
        $viewer = mb_substr(trim(strip_tags($viewer)), 0, 32);
        if ($storyId <= 0 || $viewer === '') return;
        $db = self::getConnection();
        $stmt = $db->prepare("INSERT OR IGNORE INTO story_views (story_id, viewer) VALUES (:sid, :v)");
        $stmt->execute([':sid' => $storyId, ':v' => $viewer]);
    }

    public static function deleteStory(int $storyId, string $username, bool $isAdmin = false): bool
    {
        $db = self::getConnection();
        if ($isAdmin) {
            $stmt = $db->prepare("DELETE FROM stories WHERE id = :id");
            $stmt->execute([':id' => $storyId]);
        } else {
            $stmt = $db->prepare("DELETE FROM stories WHERE id = :id AND LOWER(username) = LOWER(:u)");
            $stmt->execute([':id' => $storyId, ':u' => $username]);
        }
        if ($stmt->rowCount() > 0) {
            $db->prepare("DELETE FROM story_views WHERE story_id = :id")->execute([':id' => $storyId]);
            return true;
        }
        return false;
    }
}
