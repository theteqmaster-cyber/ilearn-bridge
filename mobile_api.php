<?php
/**
 * mobile_api.php — Dedicated Local-Only Native Mobile Backend for iLearn Flutter APK.
 *
 * Architecture & Features:
 *   1. Strictly Local-Network Only (rejects non-LAN / Cloudflare requests to guarantee 0 mobile data usage).
 *   2. Zero-Config Radar Auto-Discovery Beacon (`action=beacon`) so Flutter APK discovers laptop
 *      automatically even if router DHCP assigns a new IP.
 *   3. One-Time Password Pairing (`action=pair`) issuing a permanent 256-bit cryptographic token.
 *   4. Full Unified Catalog Sync (`action=catalog`) for all 899+ NoTak & Zwanane docs across 52 courses.
 *   5. Real-Time Markdown Note Content (`action=note_content`) for Zen Focus reading.
 *   6. Range-Supported File Streaming & Binary Downloading (`action=stream` / `action=download_file`)
 *      for in-app offline caching and saving to phone's public storage for other apps.
 */

require_once __DIR__ . '/bridge_core.php';
require_once '/var/www/html/mobile_cloud_guard.php';
require_once '/var/www/html/morning_press.php';

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, X-ILearn-Token, Range');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (!isStrictLocalLanClient() && !isCloudflareTunnelRequest()) {
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode([
        'ok'    => false,
        'error' => 'iLearn Mobile API denies external public IPs outside Local Wi-Fi / paired Cloud Tunnel.'
    ]);
    exit;
}

/**
 * Database connection for paired mobile devices
 */
function getMobileDb(): PDO {
    $dir = __DIR__ . '/data';
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
        @chmod($dir, 0777);
    }
    $dbPath = $dir . '/ilearn_mobile.db';
    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec('PRAGMA synchronous = NORMAL');
    $pdo->exec('PRAGMA busy_timeout = 12000');
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS paired_devices (
            device_id TEXT PRIMARY KEY,
            device_name TEXT NOT NULL,
            device_model TEXT DEFAULT '',
            token_hash TEXT NOT NULL,
            last_ip TEXT DEFAULT '',
            paired_at TEXT NOT NULL,
            last_seen_at TEXT NOT NULL
        )
    ");
    $pdo->exec("CREATE INDEX IF NOT EXISTS idx_ilearn_paired_token ON paired_devices(token_hash)");
    return $pdo;
}

/**
 * Read master password from ci_guard.php without triggering its session logic
 */
function getGatewayMasterPassword(): string {
    if (function_exists('gwQrMasterPassword')) {
        $pw = gwQrMasterPassword();
        if ($pw !== '') return $pw;
    }
    $envVal = getenv('GATEWAY_MASTER_PASSWORD');
    if (is_string($envVal) && trim($envVal) !== '') {
        return trim($envVal);
    }
    foreach (['/etc/mphatic-gateway.env', '/home/mphatic/.config/mphatic-gateway/gateway.env', '/var/www/html/.env'] as $envPath) {
        if (!is_readable($envPath)) continue;
        foreach ((array)@file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') continue;
            if (strpos($line, 'GATEWAY_MASTER_PASSWORD=') === 0) {
                $val = trim(substr($line, strlen('GATEWAY_MASTER_PASSWORD=')), " \t\n\r\0\x0B\"'");
                if ($val !== '') return $val;
            }
        }
    }
    $guardPath = '/var/www/html/ci_guard.php';
    if (is_readable($guardPath)) {
        $src = (string)@file_get_contents($guardPath);
        if (preg_match('/\$MASTER_PASSWORD\s*=\s*[\'"]([^\'"]+)[\'"]\s*;/', $src, $m)) {
            return $m[1];
        }
    }
    return '';
}

/**
 * Deterministic Gateway ID so the APK can verify it found the real iLearn server on any IP
 */
function getGatewayId(): string {
    $seed = 'ilearn_gateway_v1_' . (gethostname() ?: 'mphatic') . '_' . getGatewayMasterPassword();
    return substr(hash('sha256', $seed), 0, 24);
}

/**
 * Detect current physical LAN IPv4 and Wi-Fi SSID of the laptop
 */
function getServerLanInfo(): array {
    $ip = '';
    $iface = '';
    $lines = [];
    @exec('ip -o -4 addr show up 2>/dev/null', $lines);
    foreach ($lines as $line) {
        if (!preg_match('/^\d+:\s+([^\s]+)\s+inet\s+([0-9.]+)\//', trim($line), $m)) {
            continue;
        }
        $ifName = $m[1];
        $addr = $m[2];
        if ($ifName === 'lo' || preg_match('/^(docker|br-|veth|virbr|tun|tap|wg|tailscale)/i', $ifName)) {
            continue;
        }
        if (strpos($addr, '127.') === 0) continue;
        $ip = $addr;
        $iface = $ifName;
        if (preg_match('/^(wl|wlan|eth|en)/i', $ifName)) {
            break;
        }
    }
    $ssid = trim((string)@shell_exec('iwgetid -r 2>/dev/null'));
    return [
        'ip'       => $ip ?: ($_SERVER['SERVER_ADDR'] ?? '127.0.0.1'),
        'iface'    => $iface,
        'ssid'     => $ssid,
        'hostname' => 'mphatic.local'
    ];
}

/**
 * Extract & validate device token from header or query string
 */
function verifyDeviceToken(PDO $pdo): ?array {
    $rawToken = '';
    if (!empty($_SERVER['HTTP_X_ILEARN_TOKEN'])) {
        $rawToken = trim($_SERVER['HTTP_X_ILEARN_TOKEN']);
    } elseif (!empty($_GET['token'])) {
        $rawToken = trim($_GET['token']);
    } elseif (!empty($_POST['token'])) {
        $rawToken = trim($_POST['token']);
    }

    if ($rawToken === '') {
        return null;
    }

    $tokenHash = hash('sha256', $rawToken);
    $stmt = $pdo->prepare("SELECT * FROM paired_devices WHERE token_hash = ? LIMIT 1");
    $stmt->execute([$tokenHash]);
    $device = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($device) {
        $remoteIp = $_SERVER['REMOTE_ADDR'] ?? '';
        $now = date('Y-m-d H:i:s');
        try {
            if (($device['last_ip'] ?? '') !== $remoteIp || (strtotime($now) - strtotime((string)($device['last_seen_at'] ?? ''))) > 30) {
                $up = $pdo->prepare("UPDATE paired_devices SET last_seen_at = ?, last_ip = ? WHERE device_id = ?");
                $up->execute([$now, $remoteIp, $device['device_id']]);
            }
        } catch (Throwable $e) {
            // Non-fatal telemetry write; never fail authenticated iLearn reads on transient SQLite contention
        }
        return $device;
    }

    return null;
}

$action = $_GET['action'] ?? '';

// ── 1. BEACON / DISCOVERY HANDSHAKE ──────────────────────────────────────────
if ($action === 'beacon') {
    header('Content-Type: application/json');
    $pdo = getMobileDb();
    $device = verifyDeviceToken($pdo);
    if (isCloudflareTunnelRequest() && !$device) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Paired device token required over Cloud Tunnel.']);
        exit;
    }
    $lan = getServerLanInfo();
    if (empty($lan['ip'])) {
        $lan['ip'] = detectGatewayPhysicalLanIp();
    }
    $pulse = computeBridgePulse();
    $all = loadUnifiedLibrary();

    $notakCount = 0;
    $zwananeCount = 0;
    $okumCount = 0;
    $gnresearchCount = 0;
    $courses = [];
    foreach ($all as $item) {
        if (itemMatchesOrigin($item, 'notak')) $notakCount++;
        if (itemMatchesOrigin($item, 'zwanane')) $zwananeCount++;
        if (itemMatchesOrigin($item, 'okum')) $okumCount++;
        if (itemMatchesOrigin($item, 'gnresearch')) $gnresearchCount++;
        $ck = $item['course_key'] ?? strtolower((string)($item['course'] ?? ''));
        if ($ck !== '') {
            $courses[$ck] = true;
        }
    }

    echo json_encode([
        'ok'              => true,
        'service'         => 'ILEARN_GATEWAY_V1',
        'gateway_id'      => getGatewayId(),
        'hostname'        => $lan['hostname'],
        'lan_ip'          => $lan['ip'],
        'port'            => (int)($_SERVER['SERVER_PORT'] ?? 80),
        'name'            => 'iLearn Unified Gateway',
        'ssid'            => $lan['ssid'],
        'total_docs'      => count($all),
        'vault_docs'      => $notakCount,
        'zwanane_docs'    => $zwananeCount,
        'okum_docs'       => $okumCount,
        'gnresearch_docs' => $gnresearchCount,
        'courses_count'   => count($courses),
        'signature'       => $pulse['signature'],
        'token_valid'     => ($device !== null),
        'via_cloud'       => isCloudflareTunnelRequest(),
        'server_time'     => time()
    ]);
    exit;
}

// ── 2. ONE-TIME PAIRING (`action=pair`, Strictly LAN Only) ────────────────────
if ($action === 'pair') {
    enforcePairingLocalOnly();
    header('Content-Type: application/json');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'error' => 'Method Not Allowed']);
        exit;
    }

    $rawInput = file_get_contents('php://input');
    $payload = json_decode($rawInput, true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $password    = trim((string)($payload['password'] ?? ''));
    $deviceName  = trim((string)($payload['device_name'] ?? 'Android Device'));
    $deviceModel = trim((string)($payload['device_model'] ?? 'Mobile'));
    $deviceId    = trim((string)($payload['device_id'] ?? ''));

    $masterPassword = getGatewayMasterPassword();
    if ($password === '' || !hash_equals($masterPassword, $password)) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Invalid gateway password']);
        exit;
    }

    if ($deviceId === '') {
        $deviceId = 'ilearn_dev_' . bin2hex(random_bytes(8));
    }

    $rawToken = bin2hex(random_bytes(32)); // 256-bit secure token
    $tokenHash = hash('sha256', $rawToken);
    $now = date('Y-m-d H:i:s');
    $remoteIp = $_SERVER['REMOTE_ADDR'] ?? '';

    $pdo = getMobileDb();
    $stmt = $pdo->prepare("
        INSERT INTO paired_devices (device_id, device_name, device_model, token_hash, last_ip, paired_at, last_seen_at)
        VALUES (?, ?, ?, ?, ?, ?, ?)
        ON CONFLICT(device_id) DO UPDATE SET
            device_name = excluded.device_name,
            device_model = excluded.device_model,
            token_hash = excluded.token_hash,
            last_ip = excluded.last_ip,
            last_seen_at = excluded.last_seen_at
    ");
    $stmt->execute([$deviceId, $deviceName, $deviceModel, $tokenHash, $remoteIp, $now, $now]);

    echo json_encode([
        'ok'         => true,
        'message'    => 'Device paired successfully with iLearn Gateway',
        'gateway_id' => getGatewayId(),
        'device_id'  => $deviceId,
        'token'      => $rawToken
    ]);
    exit;
}

// ── REQUIRE AUTHENTICATION FOR ALL REMAINING ACTIONS ─────────────────────────
$pdo = getMobileDb();
$device = verifyDeviceToken($pdo);
if (!$device) {
    header('Content-Type: application/json');
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized: Invalid or missing device token.']);
    exit;
}

// ── 3. TOKEN VERIFICATION (`action=verify_token`) ────────────────────────────
if ($action === 'verify_token') {
    header('Content-Type: application/json');
    $lan = getServerLanInfo();
    echo json_encode([
        'ok'         => true,
        'valid'      => true,
        'gateway_id' => getGatewayId(),
        'device'     => [
            'device_id'   => $device['device_id'],
            'device_name' => $device['device_name'],
            'paired_at'   => $device['paired_at']
        ],
        'lan_ip'     => $lan['ip']
    ]);
    exit;
}

// ── 3b. THE MORNING PRESS (24h Locked 4-Card Edition for Zwanane/iLearn) ────
if ($action === 'morning_press') {
    header('Content-Type: application/json');
    echo json_encode(loadMorningPressEdition(false), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ── 3c. TIMIO 48H TIMELINE MIRROR (Read-Only from Zwanane) ───────────────────
if ($action === 'timio') {
    header('Content-Type: application/json');
    $horizon = isset($_GET['horizon']) ? (int)$_GET['horizon'] : 48;
    echo json_encode(getTimioTimelineSnapshot($horizon), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ── 4. FULL & DELTA CATALOG (`action=catalog`) ───────────────────────────────
if ($action === 'catalog') {
    header('Content-Type: application/json');
    $since = (int)($_GET['since'] ?? 0);
    $all = loadUnifiedLibrary();
    $pulse = computeBridgePulse();

    $items = [];
    $courseMap = [];

    foreach ($all as $item) {
        $c = trim((string)($item['course'] ?: 'General'));
        $cKey = (string)($item['course_key'] ?? strtolower($c));
        if (!isset($courseMap[$cKey])) {
            $courseMap[$cKey] = [
                'name'        => $c,
                'course_key'  => $cKey,
                'course_code' => (string)($item['course_code'] ?? ''),
                'count'       => 0,
                'notak'       => 0,
                'zwanane'     => 0,
                'okum'        => 0,
                'gnresearch'  => 0
            ];
        }
        $courseMap[$cKey]['count']++;
        if (itemMatchesOrigin($item, 'notak')) $courseMap[$cKey]['notak']++;
        if (itemMatchesOrigin($item, 'zwanane')) $courseMap[$cKey]['zwanane']++;
        if (itemMatchesOrigin($item, 'okum')) $courseMap[$cKey]['okum']++;
        if (itemMatchesOrigin($item, 'gnresearch')) $courseMap[$cKey]['gnresearch']++;

        if ($since > 0 && ($item['updated_at'] ?? 0) < $since) {
            continue;
        }

        // Clean out server absolute paths for client security
        unset($item['path'], $item['search_extra']);
        $items[] = $item;
    }

    $courses = array_values($courseMap);
    usort($courses, fn($a, $b) => $b['count'] <=> $a['count']);

    echo json_encode([
        'ok'          => true,
        'total_count' => count($all),
        'items_count' => count($items),
        'signature'   => $pulse['signature'],
        'courses'     => $courses,
        'items'       => $items,
        'sync_time'   => time()
    ]);
    exit;
}

// ── 5. NOTE / MARKDOWN CONTENT (`action=note_content`) ───────────────────────
if ($action === 'note_content') {
    header('Content-Type: application/json');
    $id = trim($_GET['id'] ?? '');
    $source = trim($_GET['source'] ?? '');

    if ($id === '') {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Missing document or note ID']);
        exit;
    }

    $resolved = resolveUnifiedItem($id, $source);
    if (!$resolved) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Note or document not found']);
        exit;
    }

    if ($resolved['type'] === 'virtual_md') {
        echo json_encode([
            'ok'        => true,
            'id'        => $id,
            'title'     => $resolved['title'],
            'course'    => $resolved['course'],
            'source'    => $resolved['source'],
            'extension' => 'md',
            'content'   => $resolved['content'],
            'size'      => strlen($resolved['content'])
        ]);
        exit;
    }

    $filePath = $resolved['path'];
    if (!$filePath || !is_file($filePath)) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'File not found on storage disk']);
        exit;
    }

    $ext = strtolower($resolved['extension'] ?: pathinfo($filePath, PATHINFO_EXTENSION));
    $readableExts = ['md', 'txt', 'markdown', 'html', 'json', 'py', 'sh', 'sql', 'css', 'js', 'java', 'c', 'cpp', 'xml', 'yaml', 'yml', 'csv', 'log'];
    if (!in_array($ext, $readableExts)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Document is binary; use action=stream to read or download.']);
        exit;
    }

    $content = @file_get_contents($filePath) ?: '';
    echo json_encode([
        'ok'        => true,
        'id'        => $id,
        'title'     => $resolved['title'],
        'course'    => $resolved['course'],
        'source'    => $resolved['source'],
        'extension' => $ext,
        'content'   => $content,
        'size'      => filesize($filePath)
    ]);
    exit;
}

// ── 6. RANGE-SUPPORTED STREAM / DOWNLOAD (`action=stream` / `action=download_file`)
if ($action === 'stream' || $action === 'download_file') {
    $id = trim($_GET['id'] ?? '');
    $source = trim($_GET['source'] ?? '');

    if ($id === '') {
        http_response_code(400);
        echo 'Missing document or file ID';
        exit;
    }

    $resolved = resolveUnifiedItem($id, $source);
    if (!$resolved) {
        http_response_code(404);
        echo 'File not found in unified library';
        exit;
    }

    $isDownload = ($action === 'download_file') || !empty($_GET['download']);
    $disposition = $isDownload ? 'attachment' : 'inline';

    // Virtual Markdown Note from Zwanane
    if ($resolved['type'] === 'virtual_md') {
        $bytes = $resolved['content'];
        $cleanName = preg_replace('/[^a-zA-Z0-9._ -]/', '_', $resolved['file_name']);
        header('Content-Type: text/markdown; charset=utf-8');
        header("Content-Disposition: $disposition; filename=\"$cleanName\"");
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
        exit;
    }

    $filePath = $resolved['path'];
    $real = @realpath($filePath);
    if (!$real || strpos($real, '/home/mphatic/') !== 0 || !is_file($real) || !is_readable($real)) {
        http_response_code(404);
        echo 'File not found or unreadable on storage';
        exit;
    }

    $ext = strtolower($resolved['extension'] ?: pathinfo($real, PATHINFO_EXTENSION));
    $mimes = [
        'pdf'  => 'application/pdf',
        'md'   => 'text/markdown; charset=utf-8',
        'txt'  => 'text/plain; charset=utf-8',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'ppt'  => 'application/vnd.ms-powerpoint',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'doc'  => 'application/msword',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'xls'  => 'application/vnd.ms-excel',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'gif'  => 'image/gif',
        'svg'  => 'image/svg+xml',
        'mp4'  => 'video/mp4',
        'epub' => 'application/epub+zip'
    ];
    $mime = $mimes[$ext] ?? (!empty($resolved['mime_type']) ? $resolved['mime_type'] : 'application/octet-stream');
    $size = filesize($real);
    $cleanName = str_replace('"', '', $resolved['file_name'] ?: basename($real));

    header("Content-Type: $mime");
    header("Content-Disposition: $disposition; filename=\"$cleanName\"");
    header("Accept-Ranges: bytes");

    // Partial Range Request handling
    if (isset($_SERVER['HTTP_RANGE'])) {
        list(, $range) = explode('=', $_SERVER['HTTP_RANGE'], 2);
        if (strpos($range, ',') !== false) {
            $range = explode(',', $range, 2)[0];
        }
        list($startStr, $endStr) = explode('-', $range, 2);
        $start = ($startStr === '') ? 0 : intval($startStr);
        $end   = ($endStr === '') ? ($size - 1) : min($size - 1, intval($endStr));

        if ($start > $end || $start >= $size) {
            header('HTTP/1.1 416 Requested Range Not Satisfiable');
            header("Content-Range: bytes */$size");
            exit;
        }

        $length = $end - $start + 1;
        header('HTTP/1.1 206 Partial Content');
        header("Content-Range: bytes $start-$end/$size");
        header("Content-Length: $length");

        $fh = fopen($real, 'rb');
        fseek($fh, $start);
        $chunkSize = 32768;
        $remaining = $length;
        while ($remaining > 0 && !feof($fh)) {
            if (connection_aborted()) break;
            $toRead = min($chunkSize, $remaining);
            $data = fread($fh, $toRead);
            if ($data === false || $data === '') break;
            echo $data;
            if (ob_get_level() > 0) @ob_flush();
            flush();
            $remaining -= strlen($data);
        }
        fclose($fh);
        exit;
    }

    header("Content-Length: $size");
    $fh = fopen($real, 'rb');
    $chunkSize = 32768;
    while (!feof($fh)) {
        if (connection_aborted()) break;
        $data = fread($fh, $chunkSize);
        if ($data === false || $data === '') break;
        echo $data;
        if (ob_get_level() > 0) @ob_flush();
        flush();
    }
    fclose($fh);
    exit;
}

header('Content-Type: application/json');
http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Unknown action: ' . $action]);
