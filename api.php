<?php
require_once('/var/www/html/ci_guard.php');
require_once __DIR__ . '/bridge_core.php';

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

/**
 * iLearn Reader API — Real-Time Read-Only Knowledge Bridge (NoTak + Zwanane)
 * Consumes unified courses & deduplicated items directly from bridge_core.php.
 */

$action = $_GET['action'] ?? '';

// ── 1. REAL-TIME BRIDGE PULSE (<2ms) ─────────────────────────────────────────
if ($action === 'pulse') {
    header('Content-Type: application/json');
    echo json_encode(['success' => true] + computeBridgePulse());
    exit;
}

// ── 1b. TIMIO 48H TIMELINE MIRROR (Read-Only from Zwanane) ───────────────────
if ($action === 'timio') {
    header('Content-Type: application/json');
    $horizon = isset($_GET['horizon']) ? (int)$_GET['horizon'] : 48;
    echo json_encode(getTimioTimelineSnapshot($horizon), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ── 1c. QPRINT BUSINESS SNAPSHOT (Read-Only from Zwanane) ────────────────────
if ($action === 'qprint') {
    header('Content-Type: application/json');
    $rate = isset($_GET['rate']) ? (float)$_GET['rate'] : 15.0;
    echo json_encode(getQprintBusinessSnapshot($rate), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ── 2. UNIFIED STATS ─────────────────────────────────────────────────────────
if ($action === 'stats') {
    header('Content-Type: application/json');
    $all = loadUnifiedLibrary();
    $pulse = computeBridgePulse();

    $notakCount      = 0;
    $zwananeCount    = 0;
    $okumCount       = 0;
    $gnresearchCount = 0;
    $wakinaWriteCount = 0;
    $mboardCount     = 0;
    $gnProjectsCount = 0;
    $pdfsCount       = 0;
    $notesCount      = 0;
    $slidesCount     = 0;
    $courses         = [];

    foreach ($all as $item) {
        if (itemMatchesOrigin($item, 'notak')) $notakCount++;
        if (itemMatchesOrigin($item, 'zwanane')) $zwananeCount++;
        if (itemMatchesOrigin($item, 'okum')) $okumCount++;
        if (itemMatchesOrigin($item, 'wakina_write')) $wakinaWriteCount++;
        if (itemMatchesOrigin($item, 'mboard')) $mboardCount++;
        if (itemMatchesOrigin($item, 'gnresearch')) {
            $gnresearchCount++;
            if (!empty($item['gn_is_project'])) $gnProjectsCount++;
        }

        if ($item['category'] === 'PDFs') $pdfsCount++;
        elseif ($item['category'] === 'Notes') $notesCount++;
        elseif ($item['category'] === 'Slides') $slidesCount++;

        $ck = $item['course_key'] ?? strtolower((string)($item['course'] ?? ''));
        if ($ck !== '') {
            $courses[$ck] = $item['course'];
        }
    }

    echo json_encode([
        'success'             => true,
        'total_docs'          => count($all),
        'vault_docs'          => $notakCount,
        'zwanane_docs'        => $zwananeCount,
        'okum_docs'           => $okumCount,
        'gnresearch_docs'     => $gnresearchCount,
        'wakina_write_docs'   => $wakinaWriteCount,
        'mboard_docs'         => $mboardCount,
        'gnresearch_projects' => $gnProjectsCount,
        'pdfs_count'          => $pdfsCount,
        'notes_count'         => $notesCount,
        'slides_count'        => $slidesCount,
        'courses_count'       => count($courses),
        'signature'           => $pulse['signature'],
        'latest_mtime'        => $pulse['latest_mtime'],
        'gnresearch_mtime'    => $pulse['gnresearch_mtime'] ?? 0,
        'mboard_reads_mtime'  => $pulse['mboard_reads_mtime'] ?? 0,
    ]);
    exit;
}

// ── 3. UNIFIED COURSES ───────────────────────────────────────────────────────
if ($action === 'courses') {
    header('Content-Type: application/json');
    $originFilter = trim($_GET['origin'] ?? 'ALL');
    $all = loadUnifiedLibrary();
    $courseMap = [];

    foreach ($all as $item) {
        if (!itemMatchesOrigin($item, $originFilter)) continue;
        $c = trim((string)($item['course'] ?: 'General'));
        $key = (string)($item['course_key'] ?? strtolower($c));
        if (!isset($courseMap[$key])) {
            $courseMap[$key] = [
                'name'        => $c,
                'course_key'  => $key,
                'course_code' => (string)($item['course_code'] ?? ''),
                'count'       => 0,
                'notak'       => 0,
                'zwanane'     => 0,
                'okum'         => 0,
                'gnresearch'   => 0,
                'wakina_write' => 0,
                'mboard'       => 0
            ];
        }
        $courseMap[$key]['count']++;
        if (itemMatchesOrigin($item, 'notak')) $courseMap[$key]['notak']++;
        if (itemMatchesOrigin($item, 'zwanane')) $courseMap[$key]['zwanane']++;
        if (itemMatchesOrigin($item, 'okum')) $courseMap[$key]['okum']++;
        if (itemMatchesOrigin($item, 'gnresearch')) $courseMap[$key]['gnresearch']++;
        if (itemMatchesOrigin($item, 'wakina_write')) $courseMap[$key]['wakina_write']++;
        if (itemMatchesOrigin($item, 'mboard')) $courseMap[$key]['mboard']++;
    }

    $courses = array_values($courseMap);
    usort($courses, fn($a, $b) => $b['count'] <=> $a['count']);

    echo json_encode(['success' => true, 'courses' => $courses]);
    exit;
}

// ── 4. UNIFIED DOCUMENTS & NOTES QUERY ───────────────────────────────────────
if ($action === 'docs') {
    header('Content-Type: application/json');
    $course = trim($_GET['course'] ?? 'ALL');
    $cat    = trim($_GET['cat'] ?? 'ALL');
    $origin = trim($_GET['origin'] ?? 'ALL'); // 'ALL' | 'notak' | 'zwanane'
    $search = trim($_GET['search'] ?? '');
    $limit  = max(1, min(1500, (int)($_GET['limit'] ?? 250)));

    $all = loadUnifiedLibrary();
    $pulse = computeBridgePulse();

    // Optional FTS5 content match ids from NoTak's library.db
    $notakContentMatchPaths = [];
    if ($search !== '') {
        $vDb = getVaultDb();
        if ($vDb) {
            try {
                $ftsStmt = $vDb->prepare("
                    SELECT f.path
                    FROM search_index
                    JOIN files f ON search_index.file_id = f.id
                    WHERE search_index MATCH ? AND f.deleted_at IS NULL
                    LIMIT 100
                ");
                $ftsStmt->execute(['"' . str_replace('"', '', $search) . '"*']);
                while ($fr = $ftsStmt->fetch(PDO::FETCH_ASSOC)) {
                    $notakContentMatchPaths[$fr['path']] = true;
                }
            } catch (Exception $e) {}
        }
    }

    $filtered = [];
    $qLower = strtolower($search);
    $courseFilterNorm = strtolower($course);

    foreach ($all as $item) {
        if (!itemMatchesOrigin($item, $origin)) {
            continue;
        }
        if ($course !== '' && $course !== 'ALL') {
            $matchName = strcasecmp((string)$item['course'], $course) === 0;
            $matchKey  = strtolower((string)($item['course_key'] ?? '')) === $courseFilterNorm;
            $matchCode = !empty($item['course_code']) && strcasecmp((string)$item['course_code'], $course) === 0;
            $matchRaw  = !empty($item['raw_course']) && strcasecmp((string)$item['raw_course'], $course) === 0;
            if (!$matchName && !$matchKey && !$matchCode && !$matchRaw) {
                continue;
            }
        }
        if ($cat !== '' && $cat !== 'ALL' && strcasecmp($item['category'], $cat) !== 0) {
            continue;
        }
        if ($qLower !== '') {
            $haystack = strtolower(
                ($item['title'] ?? '') . ' ' .
                ($item['file_name'] ?? '') . ' ' .
                ($item['course'] ?? '') . ' ' .
                ($item['course_code'] ?? '') . ' ' .
                ($item['topic'] ?? '') . ' ' .
                ($item['lecturer'] ?? '') . ' ' .
                ($item['snippet'] ?? '') . ' ' .
                ($item['raw_category'] ?? '') . ' ' .
                ($item['search_extra'] ?? '')
            );
            $matched = (strpos($haystack, $qLower) !== false);
            if (!$matched && !empty($item['path']) && isset($notakContentMatchPaths[$item['path']])) {
                $matched = true;
            }
            if (!$matched) continue;
        }

        // Remove internal filesystem path and auxiliary search index text before returning to client
        unset($item['path'], $item['search_extra']);
        $filtered[] = $item;
        if (count($filtered) >= $limit) break;
    }

    echo json_encode([
        'success'   => true,
        'count'     => count($filtered),
        'signature' => $pulse['signature'],
        'items'     => $filtered
    ]);
    exit;
}

// ── 5. READ NOTE / MARKDOWN CONTENT ──────────────────────────────────────────
if ($action === 'note_content') {
    header('Content-Type: application/json');
    $id = $_GET['id'] ?? '';
    $source = $_GET['source'] ?? '';
    $resolved = resolveUnifiedItem($id, $source);

    if (!$resolved) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Note or document not found.']);
        exit;
    }

    if ($resolved['type'] === 'virtual_md') {
        echo json_encode([
            'success'   => true,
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
        echo json_encode(['success' => false, 'error' => 'Note file not found on disk.']);
        exit;
    }

    $ext = strtolower($resolved['extension'] ?: pathinfo($filePath, PATHINFO_EXTENSION));
    $readableExts = ['md', 'txt', 'markdown', 'html', 'json', 'py', 'sh', 'sql', 'css', 'js', 'java', 'c', 'cpp', 'xml', 'yaml', 'yml', 'csv', 'log'];
    if (!in_array($ext, $readableExts)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'File is binary; open in Stream Viewer instead.']);
        exit;
    }

    $content = @file_get_contents($filePath) ?: '';
    echo json_encode([
        'success'   => true,
        'title'     => $resolved['title'],
        'course'    => $resolved['course'],
        'source'    => $resolved['source'],
        'extension' => $ext,
        'content'   => $content,
        'size'      => filesize($filePath)
    ]);
    exit;
}

// ── 5B. USER-INITIATED PUSH TO MASTER PI OFFLINE LIBRARY (25 MB CAP) ─────────
if ($action === 'push_to_pi_library') {
    header('Content-Type: application/json; charset=utf-8');
    $rawBody = file_get_contents('php://input');
    $body = $rawBody ? @json_decode($rawBody, true) : [];
    if (!is_array($body)) $body = [];

    $id = trim((string)($body['id'] ?? $_POST['id'] ?? $_GET['id'] ?? ''));
    $source = trim((string)($body['source'] ?? $_POST['source'] ?? $_GET['source'] ?? ''));
    if ($id === '') {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Missing document ID.']);
        exit;
    }

    $resolved = resolveUnifiedItem($id, $source);
    if (!$resolved) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Document not found in iLearn library.']);
        exit;
    }

    // Discover Master Pi IP via UDP 45458 (fallback to cached /tmp/master_pi_last.json)
    $piUrl = '';
    if (function_exists('socket_create')) {
        $sock = @socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);
        if ($sock) {
            @socket_set_option($sock, SOL_SOCKET, SO_BROADCAST, 1);
            @socket_set_option($sock, SOL_SOCKET, SO_RCVTIMEO, ['sec' => 0, 'usec' => 600000]);
            $msg = 'MASTERPI_DISCOVER_V1';
            @socket_sendto($sock, $msg, strlen($msg), 0, '255.255.255.255', 45458);
            $buf = ''; $from = ''; $port = 0;
            if (@socket_recvfrom($sock, $buf, 2048, 0, $from, $port) > 0) {
                $dec = @json_decode($buf, true);
                if (is_array($dec) && !empty($dec['ok']) && !empty($dec['lan_ip'])) {
                    $piUrl = rtrim((string)($dec['url'] ?? ('http://' . $dec['lan_ip'])), '/');
                }
            }
            @socket_close($sock);
        }
    }
    if ($piUrl === '' && is_file('/tmp/master_pi_last.json')) {
        $cached = @json_decode((string)@file_get_contents('/tmp/master_pi_last.json'), true);
        if (is_array($cached) && !empty($cached['url'])) {
            $piUrl = rtrim((string)$cached['url'], '/');
        }
    }
    if ($piUrl === '') {
        http_response_code(503);
        echo json_encode(['success' => false, 'error' => 'Master Pi is offline or unreachable on Wi-Fi. Power on your Pi and retry.']);
        exit;
    }

    $maxBytes = 25 * 1024 * 1024; // 25 MB per-file safety cap
    $ext = 'md';
    $fileName = '';
    $rawBytes = '';

    if (($resolved['type'] ?? '') === 'virtual_md') {
        $rawBytes = (string)($resolved['content'] ?? '');
        $ext = 'md';
        $safeBase = preg_replace('/[^a-zA-Z0-9._-]+/', '_', (string)($resolved['title'] ?? $id));
        $fileName = trim($safeBase, '_') . '.md';
    } else {
        $filePath = $resolved['path'] ?? '';
        if (!$filePath || !is_file($filePath)) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'File not found on disk.']);
            exit;
        }
        $sz = (int)filesize($filePath);
        if ($sz > $maxBytes) {
            http_response_code(413);
            echo json_encode(['success' => false, 'error' => 'File exceeds the 25 MB Pi Library safety cap (' . round($sz / 1048576, 1) . ' MB).']);
            exit;
        }
        $rawBytes = (string)@file_get_contents($filePath);
        $ext = strtolower((string)($resolved['extension'] ?: pathinfo($filePath, PATHINFO_EXTENSION)));
        $fileName = basename($filePath);
    }

    if (strlen($rawBytes) > $maxBytes) {
        http_response_code(413);
        echo json_encode(['success' => false, 'error' => 'Document exceeds the 25 MB Pi Library cap.']);
        exit;
    }

    $payload = json_encode([
        'id'           => $id,
        'title'        => (string)($resolved['title'] ?? $fileName),
        'course'       => (string)($resolved['course'] ?? 'General'),
        'source'       => (string)($resolved['source'] ?? 'ilearn'),
        'category'     => (string)($resolved['category'] ?? 'Notes'),
        'extension'    => $ext,
        'file_name'    => $fileName,
        'size'         => strlen($rawBytes),
        'content_b64'  => base64_encode($rawBytes),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $ch = curl_init($piUrl . '/api/pi_library/import');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 20,
    ]);
    $resp = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($resp === false || $httpCode < 200 || $httpCode >= 300) {
        $errMsg = $curlErr ?: 'Master Pi unreachable — ensure it is powered on.';
        $decResp = $resp ? @json_decode($resp, true) : null;
        if (is_array($decResp) && !empty($decResp['error'])) {
            $errMsg = $decResp['error'];
        }
        http_response_code(502);
        echo json_encode(['success' => false, 'error' => $errMsg]);
        exit;
    }

    $decResp = @json_decode($resp, true);
    echo json_encode([
        'success' => true,
        'pi_url'  => $piUrl,
        'item'    => is_array($decResp) ? ($decResp['item'] ?? null) : null,
        'message' => 'Saved to Master Pi Offline Library!',
    ]);
    exit;
}

// ── 6. STREAM / SERVE / DOWNLOAD FILE OR VIRTUAL NOTE ────────────────────────
if ($action === 'serve' || $action === 'stream') {
    $id = $_GET['id'] ?? '';
    $source = $_GET['source'] ?? '';
    $resolved = resolveUnifiedItem($id, $source);

    if (!$resolved) {
        http_response_code(404);
        echo 'File not found in NoTak or Zwanane storage.';
        exit;
    }

    $isDownload = isset($_GET['download']);
    $disposition = $isDownload ? 'attachment' : 'inline';

    // Virtual Markdown Note from Zwanane DB
    if ($resolved['type'] === 'virtual_md') {
        $bytes = $resolved['content'];
        $filename = preg_replace('/[^a-zA-Z0-9._ -]/', '_', $resolved['file_name']);
        header('Content-Type: text/markdown; charset=utf-8');
        header("Content-Disposition: $disposition; filename=\"$filename\"");
        header('Content-Length: ' . strlen($bytes));
        echo $bytes;
        exit;
    }

    $filePath = $resolved['path'];
    $real = @realpath($filePath);
    if (!$real || strpos($real, '/home/mphatic/') !== 0 || !is_file($real) || !is_readable($real)) {
        http_response_code(404);
        echo 'File not found or unreadable on storage.';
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
    $filename = str_replace('"', '', $resolved['file_name'] ?: basename($real));

    header("Content-Type: $mime");
    header("Content-Disposition: $disposition; filename=\"$filename\"");
    header("Accept-Ranges: bytes");

    if (isset($_SERVER['HTTP_RANGE'])) {
        [, $range] = explode('=', $_SERVER['HTTP_RANGE'], 2);
        [$start, $end] = explode('-', $range, 2);
        $start = intval($start);
        $end = ($end !== '') ? intval($end) : ($size - 1);
        $length = $end - $start + 1;

        header('HTTP/1.1 206 Partial Content');
        header("Content-Range: bytes $start-$end/$size");
        header("Content-Length: $length");

        $fp = fopen($real, 'rb');
        fseek($fp, $start);
        $buffer = 8192;
        $remaining = $length;
        while ($remaining > 0 && !feof($fp)) {
            if (connection_aborted()) break;
            $toRead = min($buffer, $remaining);
            echo fread($fp, $toRead);
            @ob_flush();
            flush();
            $remaining -= $toRead;
        }
        fclose($fp);
        exit;
    }

    header("Content-Length: $size");
    readfile($real);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Invalid action parameter']);
