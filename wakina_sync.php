<?php
/**
 * wakina_sync.php — LAN Delta Receiver for Wakina Write (Pi -> iLearn -> Gateway).
 *
 * Receives note deltas pushed by Wakina Pi (`wakina_write.py`), writes clean Markdown
 * files + an atomic `index.json` mirror into `/var/www/html/reader/data/wakina_write/`,
 * so iLearn (`bridge_core.php`), QLinker, Cannai's mRead, and the Gateway Wakina Write
 * card automatically stay updated without ever needing the Pi to be polled on every page load.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$remoteIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$isLan = (
    $remoteIp === '127.0.0.1' ||
    $remoteIp === '::1' ||
    preg_match('/^(10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.)/', $remoteIp) === 1
);

if (!$isLan) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'LAN-only sync endpoint']);
    exit;
}

$mirrorDir = __DIR__ . '/data/wakina_write';
if (!is_dir($mirrorDir)) {
    @mkdir($mirrorDir, 0777, true);
}
$indexFile = $mirrorDir . '/index.json';

function loadWakinaMirrorIndex(string $indexFile): array {
    if (!is_file($indexFile)) return ['notes' => [], 'last_sync_at' => null];
    $raw = @file_get_contents($indexFile);
    $dec = @json_decode((string)$raw, true);
    if (!is_array($dec) || !isset($dec['notes']) || !is_array($dec['notes'])) {
        return ['notes' => [], 'last_sync_at' => null];
    }
    return $dec;
}

function saveWakinaMirrorIndex(string $indexFile, array $data): void {
    $tmp = $indexFile . '.tmp.' . getmypid();
    @file_put_contents($tmp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    @chmod($tmp, 0666);
    @rename($tmp, $indexFile);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $idx = loadWakinaMirrorIndex($indexFile);
    echo json_encode([
        'ok'           => true,
        'total_notes'  => count($idx['notes']),
        'last_sync_at' => $idx['last_sync_at'] ?? null,
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = @json_decode((string)$rawBody, true);
if (!is_array($payload) || ($payload['action'] ?? '') !== 'push_deltas') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid Wakina sync payload']);
    exit;
}

$incoming = $payload['notes'] ?? [];
if (!is_array($incoming)) $incoming = [];

$idx = loadWakinaMirrorIndex($indexFile);
$notesMap = $idx['notes'];
$applied = 0;

foreach ($incoming as $n) {
    if (!is_array($n)) continue;
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($n['id'] ?? ''));
    if ($id === '') continue;
    $id = substr($id, 0, 64);

    $mdPath = $mirrorDir . '/' . $id . '.md';
    $deletedAt = $n['deleted_at'] ?? null;

    if (!empty($deletedAt)) {
        unset($notesMap[$id]);
        if (is_file($mdPath)) @unlink($mdPath);
        $applied++;
        continue;
    }

    $title   = trim((string)($n['title'] ?? 'Untitled Note')) ?: 'Untitled Note';
    $folder  = trim((string)($n['folder'] ?? 'Inbox')) ?: 'Inbox';
    $color   = trim((string)($n['color'] ?? 'cyan')) ?: 'cyan';
    $content = (string)($n['content'] ?? '');
    $pinned  = !empty($n['pinned']);
    $version = (int)($n['version'] ?? 1);
    $tags    = is_array($n['tags'] ?? null) ? array_values(array_map('strval', $n['tags'])) : [];
    $created = (string)($n['created_at'] ?? date('c'));
    $updated = (string)($n['updated_at'] ?? date('c'));
    $srcDev  = (string)($n['source_device'] ?? 'Wakina');

    // Never overwrite a newer mirrored version with an older stale delta
    if (isset($notesMap[$id]) && (int)($notesMap[$id]['version'] ?? 0) > $version) {
        continue;
    }

    $front = "---\n"
        . "id: {$id}\n"
        . "title: " . json_encode($title, JSON_UNESCAPED_UNICODE) . "\n"
        . "folder: " . json_encode($folder, JSON_UNESCAPED_UNICODE) . "\n"
        . "tags: " . json_encode($tags, JSON_UNESCAPED_UNICODE) . "\n"
        . "color: {$color}\n"
        . "pinned: " . ($pinned ? 'true' : 'false') . "\n"
        . "version: {$version}\n"
        . "created_at: {$created}\n"
        . "updated_at: {$updated}\n"
        . "---\n\n";

    $tmpMd = $mdPath . '.tmp.' . getmypid();
    @file_put_contents($tmpMd, $front . $content);
    @chmod($tmpMd, 0666);
    @rename($tmpMd, $mdPath);

    $plain = trim(preg_replace('/\s+/', ' ', preg_replace('/[#>*`_\[\]\(\)-]+/', ' ', $content)));
    $notesMap[$id] = [
        'id'            => $id,
        'title'         => $title,
        'folder'        => $folder,
        'tags'          => $tags,
        'color'         => $color,
        'pinned'        => $pinned,
        'version'       => $version,
        'source_device' => $srcDev,
        'created_at'    => $created,
        'updated_at'    => $updated,
        'size'          => strlen($content),
        'snippet'       => substr($plain, 0, 180),
        'file'          => $id . '.md',
    ];
    $applied++;
}

$idx['notes'] = $notesMap;
$idx['last_sync_at'] = date('c');
$idx['source'] = 'wakina_pi';
saveWakinaMirrorIndex($indexFile, $idx);

echo json_encode([
    'ok'           => true,
    'applied'      => $applied,
    'total_notes'  => count($notesMap),
    'last_sync_at' => $idx['last_sync_at'],
]);
