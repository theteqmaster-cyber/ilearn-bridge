<?php
/**
 * bridge_core.php — Unified Knowledge Bridge Core for iLearn Reader, Mobile API, and Cannai • mRead
 * Strictly READ-ONLY on StudyVault (NoTak) and Zwanane:
 *   - Resolves split NoTak & Zwanane courses into ONE canonical course taxonomy
 *   - Excludes synthetic/concurrency test notes
 *   - Deduplicates identical binary files & notes across and within both systems using cached SHA-256
 */

if (!defined('VAULT_DIR'))         define('VAULT_DIR', '/home/mphatic/StudyVault');
if (!defined('VAULT_DB'))          define('VAULT_DB', '/home/mphatic/StudyVault/.metadata/library.db');
if (!defined('ZWANANE_DIR'))       define('ZWANANE_DIR', '/home/mphatic/Zwanane');
if (!defined('ZWANANE_DB'))        define('ZWANANE_DB', '/home/mphatic/Zwanane/zwanane.db');
if (!defined('ZWANANE_LIB_DIR'))   define('ZWANANE_LIB_DIR', '/home/mphatic/Zwanane/library');
if (!defined('ZWANANE_NOTES_DIR')) define('ZWANANE_NOTES_DIR', '/home/mphatic/Zwanane/notes');
if (!defined('ZWANANE_TASKS_DIR')) define('ZWANANE_TASKS_DIR', '/home/mphatic/Zwanane/tasks');
if (!defined('OKUM_DB'))           define('OKUM_DB', '/home/mphatic/.local/share/okum/okum.db');
if (!defined('OKUM_NOTES_DIR'))    define('OKUM_NOTES_DIR', '/home/mphatic/Documents/OkumNotes');
if (!defined('GNRESEARCH_DIR'))    define('GNRESEARCH_DIR', '/home/mphatic/Desktop/gnresearch');
if (!defined('WAKINA_WRITE_DIR'))  define('WAKINA_WRITE_DIR', __DIR__ . '/data/wakina_write');
if (!defined('MBOARD_READS_DIR'))  define('MBOARD_READS_DIR', '/var/www/html/mboard/data/published_reads');
if (!defined('ILEARN_HASH_CACHE')) define('ILEARN_HASH_CACHE', __DIR__ . '/data/hash_cache.json');

/**
 * Open Zwanane SQLite DB in strictly read-only mode, with automatic WAL/SHM fallback
 * so iLearn never fails even if Zwanane Desktop recreates zwanane.db-shm with 0644 perms.
 */
if (!function_exists('getZwananeDb')) {
function getZwananeDb(): ?PDO {
    if (!file_exists(ZWANANE_DB)) return null;

    // 1. Try standard read-only URI
    try {
        $pdo = new PDO('sqlite:file:' . ZWANANE_DB . '?mode=ro');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->query('SELECT 1');
        return $pdo;
    } catch (Exception $e) {}

    // 2. Mirror DB+WAL to /tmp for zero-lock WAL read
    $walPath = ZWANANE_DB . '-wal';
    if (file_exists($walPath) && @filesize($walPath) > 0 && is_readable($walPath)) {
        $tmpDb = '/tmp/ilearn_zwanane_bridge.db';
        $tmpWal = '/tmp/ilearn_zwanane_bridge.db-wal';
        $srcMtime = max((int)@filemtime(ZWANANE_DB), (int)@filemtime($walPath));
        $dstMtime = file_exists($tmpDb) ? (int)@filemtime($tmpDb) : 0;
        if ($srcMtime > $dstMtime || !file_exists($tmpDb)) {
            @copy(ZWANANE_DB, $tmpDb);
            @copy($walPath, $tmpWal);
            @chmod($tmpDb, 0666);
            @chmod($tmpWal, 0666);
        }
        try {
            $pdo = new PDO('sqlite:' . $tmpDb);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->query('SELECT 1');
            return $pdo;
        } catch (Exception $e) {}
    }

    // 3. Immutable read-only fallback
    try {
        $pdo = new PDO('sqlite:file:' . ZWANANE_DB . '?immutable=1');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->query('SELECT 1');
        return $pdo;
    } catch (Exception $e) {
        return null;
    }
}
}

/**
 * Open NoTak StudyVault SQLite DB in strictly read-only mode.
 */
if (!function_exists('getVaultDb')) {
function getVaultDb(): ?PDO {
    if (!file_exists(VAULT_DB)) return null;
    try {
        $pdo = new PDO('sqlite:file:' . VAULT_DB . '?mode=ro');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->query('SELECT 1');
        return $pdo;
    } catch (Exception $e) {
        try {
            $pdo = new PDO('sqlite:file:' . VAULT_DB . '?immutable=1');
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->query('SELECT 1');
            return $pdo;
        } catch (Exception $e2) {
            return null;
        }
    }
}
}

/**
 * Open Okum SQLite DB in strictly read-only mode.
 */
if (!function_exists('getOkumDb')) {
function getOkumDb(): ?PDO {
    if (!file_exists(OKUM_DB)) return null;
    try {
        $pdo = new PDO('sqlite:file:' . OKUM_DB . '?mode=ro');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->query('SELECT 1');
        return $pdo;
    } catch (Exception $e) {
        try {
            $pdo = new PDO('sqlite:file:' . OKUM_DB . '?immutable=1');
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->query('SELECT 1');
            return $pdo;
        } catch (Exception $e2) {
            return null;
        }
    }
}
}

/**
 * Helpers for strictly read-only gnresearch workspace mirroring & safety filtering.
 */
if (!function_exists('isGnresearchIgnoredDir')) {
function isGnresearchIgnoredDir(string $name): bool {
    if ($name === '' || $name === '.' || $name === '..' || $name[0] === '.') return true;
    static $ignored = [
        'build' => true, 'linux' => true, 'android' => true, 'ios' => true,
        'macos' => true, 'web' => true, 'windows' => true, 'lib' => true,
        'test' => true, 'assets' => true, 'gnresearch_vault' => true,
        'node_modules' => true, '__pycache__' => true, 'venv' => true,
        'vendor' => true, 'dist' => true, 'obj' => true, 'bin' => true,
        'target' => true, 'coverage' => true,
    ];
    return isset($ignored[strtolower($name)]);
}
}

if (!function_exists('isGnresearchSensitiveFile')) {
function isGnresearchSensitiveFile(string $filename): bool {
    if ($filename === '' || $filename[0] === '.') return true;
    $low = strtolower($filename);
    if ($low === 'links_queue.json' || $low === 'config.json') return true;
    if (preg_match('/(secret|token|password|credential|private_key|\.env|\.pem|\.key)/i', $low)) return true;
    return false;
}
}

if (!function_exists('isGnresearchReadableDoc')) {
function isGnresearchReadableDoc(string $filename, int $size = 0): bool {
    if (isGnresearchSensitiveFile($filename)) return false;
    if ($size > 25 * 1024 * 1024) return false; // Cap at 25MB to skip giant datasets
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    static $allowed = [
        'md' => true, 'markdown' => true, 'txt' => true, 'pdf' => true,
        'docx' => true, 'doc' => true, 'pptx' => true, 'ppt' => true,
        'html' => true, 'tex' => true,
    ];
    return isset($allowed[$ext]);
}
}

if (!function_exists('gnresearchFormatBytes')) {
function gnresearchFormatBytes(int $bytes): string {
    if ($bytes <= 0) return '0 B';
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = (int)floor(log($bytes, 1024));
    $i = max(0, min($i, count($units) - 1));
    $val = $bytes / (1024 ** $i);
    return ($i === 0 ? (string)$bytes : number_format($val, 1)) . ' ' . $units[$i];
}
}

if (!function_exists('scanGnresearchPulse')) {
function scanGnresearchPulse(): array {
    if (!is_dir(GNRESEARCH_DIR)) {
        return ['latest_mtime' => 0, 'projects' => 0, 'fingerprint' => '0'];
    }
    $rootMtime = (int)@filemtime(GNRESEARCH_DIR);
    $latest = $rootMtime;
    $projCount = 0;
    $parts = [$rootMtime];

    $entries = @scandir(GNRESEARCH_DIR) ?: [];
    foreach ($entries as $entry) {
        if (isGnresearchIgnoredDir($entry)) continue;
        $pPath = GNRESEARCH_DIR . '/' . $entry;
        if (!is_dir($pPath) || is_link($pPath)) continue;
        $projCount++;

        $pm = (int)@filemtime($pPath);
        if ($pm > $latest) $latest = $pm;

        $mf = $pPath . '/.gnresearch.json';
        $mfM = 0;
        $mfSz = 0;
        if (is_file($mf)) {
            $mfM = (int)@filemtime($mf);
            $mfSz = (int)@filesize($mf);
            if ($mfM > $latest) $latest = $mfM;
        }

        // Check immediate 1st-level non-ignored subfolders so newly dropped files in subfolders trigger immediately
        $subMax = $pm;
        $subEntries = @scandir($pPath) ?: [];
        $subCount = 0;
        foreach ($subEntries as $sub) {
            if ($sub === '.' || $sub === '..' || $sub[0] === '.') continue;
            $sPath = $pPath . '/' . $sub;
            if (is_dir($sPath) && !is_link($sPath) && !isGnresearchIgnoredDir($sub)) {
                $subCount++;
                $sm = (int)@filemtime($sPath);
                if ($sm > $subMax) $subMax = $sm;
                if ($sm > $latest) $latest = $sm;
            }
        }
        $parts[] = $entry . ':' . $pm . ':' . $mfM . ':' . $mfSz . ':' . $subMax . ':' . $subCount;
    }

    return [
        'latest_mtime' => $latest,
        'projects'     => $projCount,
        'fingerprint'  => md5(implode('|', $parts)),
    ];
}
}

/**
 * Compute a fast (<2ms) real-time state pulse across NoTak, Zwanane, Okum, and gnresearch.
 */
if (!function_exists('computeBridgePulse')) {
function computeBridgePulse(): array {
    clearstatcache();
    $zDbMtime    = file_exists(ZWANANE_DB) ? (int)@filemtime(ZWANANE_DB) : 0;
    $zWalMtime   = file_exists(ZWANANE_DB . '-wal') ? (int)@filemtime(ZWANANE_DB . '-wal') : 0;
    $zWalSize    = file_exists(ZWANANE_DB . '-wal') ? (int)@filesize(ZWANANE_DB . '-wal') : 0;
    $zLibMtime   = is_dir(ZWANANE_LIB_DIR) ? (int)@filemtime(ZWANANE_LIB_DIR) : 0;
    $zNotesMtime = is_dir(ZWANANE_NOTES_DIR) ? (int)@filemtime(ZWANANE_NOTES_DIR) : 0;

    $vDbMtime  = file_exists(VAULT_DB) ? (int)@filemtime(VAULT_DB) : 0;
    $vDirMtime = is_dir(VAULT_DIR) ? (int)@filemtime(VAULT_DIR) : 0;

    $oDbMtime  = file_exists(OKUM_DB) ? (int)@filemtime(OKUM_DB) : 0;
    $oDbSize   = file_exists(OKUM_DB) ? (int)@filesize(OKUM_DB) : 0;

    $vSubMax = $vDirMtime;
    if (is_dir(VAULT_DIR)) {
        $courses = @scandir(VAULT_DIR) ?: [];
        foreach ($courses as $c) {
            if ($c === '.' || $c === '..' || $c[0] === '.' || $c === '🌍 All Library') continue;
            $cPath = VAULT_DIR . '/' . $c;
            if (!is_dir($cPath)) continue;
            $cm = (int)@filemtime($cPath);
            if ($cm > $vSubMax) $vSubMax = $cm;
            foreach (['Notes', 'PDFs', 'Slides', 'Images', 'Other'] as $cat) {
                $catDir = $cPath . '/' . $cat;
                if (is_dir($catDir)) {
                    $catM = (int)@filemtime($catDir);
                    if ($catM > $vSubMax) $vSubMax = $catM;
                }
            }
        }
    }

    $gnPulse = scanGnresearchPulse();
    $gLatest = (int)$gnPulse['latest_mtime'];

    $wkIdxPath = WAKINA_WRITE_DIR . '/index.json';
    $wkLatest  = is_file($wkIdxPath) ? (int)@filemtime($wkIdxPath) : 0;
    $wkSize    = is_file($wkIdxPath) ? (int)@filesize($wkIdxPath) : 0;

    $mbIdxPath = MBOARD_READS_DIR . '/index.json';
    $mbLatest  = is_file($mbIdxPath) ? (int)@filemtime($mbIdxPath) : 0;
    $mbSize    = is_file($mbIdxPath) ? (int)@filesize($mbIdxPath) : 0;

    $zLatest = max($zDbMtime, $zWalMtime, $zLibMtime, $zNotesMtime);
    $vLatest = max($vDbMtime, $vSubMax);
    $oLatest = $oDbMtime;

    $sig = md5(implode(':', [
        $zLatest, $zWalSize,
        $vLatest, (int)@filesize(VAULT_DB),
        $oLatest, $oDbSize,
        $gLatest, $gnPulse['fingerprint'],
        $wkLatest, $wkSize,
        $mbLatest, $mbSize,
        'unified_v6_mboard'
    ]));
    return [
        'signature'           => $sig,
        'zwanane_mtime'       => $zLatest,
        'notak_mtime'         => $vLatest,
        'okum_mtime'          => $oLatest,
        'gnresearch_mtime'    => $gLatest,
        'wakina_write_mtime'  => $wkLatest,
        'mboard_reads_mtime'  => $mbLatest,
        'gnresearch_projects' => (int)$gnPulse['projects'],
        'latest_mtime'        => max($zLatest, $vLatest, $oLatest, $gLatest, $wkLatest, $mbLatest),
        'server_time'         => time()
    ];
}
}

/**
 * Normalize category name for unified filtering ('PDFs', 'Notes', 'Slides', 'Books', 'Media', 'Other').
 */
if (!function_exists('normalizeUnifiedCategory')) {
function normalizeUnifiedCategory(string $rawCat, string $ext): string {
    $ext = strtolower($ext);
    $raw = strtolower(trim($rawCat));
    if ($ext === 'pdf' || $raw === 'pdfs') return 'PDFs';
    if (in_array($ext, ['md', 'txt', 'markdown']) || $raw === 'notes' || $raw === 'lecture' || $raw === 'focus') return 'Notes';
    if (in_array($ext, ['pptx', 'ppt', 'odp', 'key']) || $raw === 'slides') return 'Slides';
    if (in_array($ext, ['epub', 'mobi', 'docx', 'doc', 'xlsx', 'xls']) || $raw === 'books') return 'Books';
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg', 'mp4', 'mp3', 'heic']) || $raw === 'images' || $raw === 'media') return 'Media';
    return 'Other';
}
}

/**
 * Clean Notak timestamp suffixes like `_06_apr_26_sf26` for cleaner display titles while keeping full filename.
 */
if (!function_exists('cleanDisplayTitle')) {
function cleanDisplayTitle(string $rawTitle): string {
    $cleaned = preg_replace('/_[0-9]{2}_[a-z]{3}_[0-9]{2}_sf[0-9]{2}$/i', '', $rawTitle);
    $cleaned = str_replace('_', ' ', $cleaned);
    return trim($cleaned) ?: $rawTitle;
}
}

/**
 * Cached SHA-256 computation for StudyVault files not yet hashed in library.db.
 */
if (!function_exists('getFastFileSha256')) {
function getFastFileSha256(string $filepath, int $size, int $mtime): string {
    static $cache = null;
    static $dirty = false;

    if ($cache === null) {
        $cache = [];
        if (is_file(ILEARN_HASH_CACHE)) {
            $raw = @file_get_contents(ILEARN_HASH_CACHE);
            $dec = $raw ? @json_decode($raw, true) : null;
            if (is_array($dec)) {
                $cache = $dec;
            }
        }
        register_shutdown_function(function () use (&$cache, &$dirty) {
            if ($dirty && is_array($cache)) {
                $dir = dirname(ILEARN_HASH_CACHE);
                if (!is_dir($dir)) {
                    @mkdir($dir, 0777, true);
                }
                $tmp = ILEARN_HASH_CACHE . '.tmp';
                if (@file_put_contents($tmp, json_encode($cache)) !== false) {
                    @chmod($tmp, 0666);
                    @rename($tmp, ILEARN_HASH_CACHE);
                }
                $dirty = false;
            }
        });
    }

    $ent = $cache[$filepath] ?? null;
    if (is_array($ent) && (int)($ent['sz'] ?? -1) === $size && (int)($ent['mt'] ?? -1) === $mtime && !empty($ent['sha'])) {
        return (string)$ent['sha'];
    }
    if (!is_file($filepath) || !is_readable($filepath)) {
        return '';
    }
    $sha = @hash_file('sha256', $filepath) ?: '';
    if ($sha !== '') {
        $cache[$filepath] = ['sz' => $size, 'mt' => $mtime, 'sha' => $sha];
        $dirty = true;
    }
    return $sha;
}
}

/**
 * Reject synthetic benchmark / concurrency test artifacts so neither iLearn nor mRead is polluted.
 */
if (!function_exists('isIgnoredTestItem')) {
function isIgnoredTestItem(string $id, string $title, string $body = ''): bool {
    $idLow = strtolower(trim($id));
    if (strpos($idLow, 'concurrent-note-') !== false) {
        return true;
    }
    $tTrim = trim($title);
    $tLow  = strtolower($tTrim);
    $bTrim = trim($body);
    if (preg_match('/^Note\s+\d+$/i', $tTrim) && preg_match('/^Content for concurrency test\b/i', $bTrim)) {
        return true;
    }
    if ($tLow === 'test1' && preg_match('/^i am test$/i', $bTrim)) {
        return true;
    }
    if (in_array($tLow, ['autosave verification', 'my brand new note', 'test bhuru', 'test bh', 'test bhi', 'test90'], true)) {
        return true;
    }
    if ($bTrim === 'Content that should never be lost') {
        return true;
    }
    return false;
}
}

/**
 * Load dynamic course code -> descriptive name mappings from Zwanane `courses` table + curated academic map.
 */
if (!function_exists('loadCanonicalCourseRegistry')) {
function loadCanonicalCourseRegistry(): array {
    static $registry = null;
    if ($registry !== null) return $registry;

    // Known human-friendly titles (preserving exact academic context across NoTak & Zwanane)
    $registry = [
        'SCS 2110' => 'Research Methods',
        'SCS 2201' => 'Object-Oriented Software Concepts',
        'SCS 2203' => 'Adv. Math Structures',
        'SCS 2209' => 'Computational Modelling',
        'SCS 2210' => 'Mobile App Dev',
        'SCS 2211' => 'Software Project Mgmt',
        'SCS 2212' => 'Algorithms Design & Analysis',
        'SCS 2214' => 'Group Project',
    ];

    $zDb = getZwananeDb();
    if ($zDb) {
        try {
            $stmt = $zDb->query("SELECT code, name FROM courses");
            while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $rawCode = strtoupper(preg_replace('/\s+/', ' ', trim((string)($r['code'] ?? ''))));
                $rawName = trim((string)($r['name'] ?? ''));
                if ($rawCode === '') continue;
                if (preg_match('/^([A-Z]{2,4})\s*[-_]?\s*(\d{4})$/', $rawCode, $m)) {
                    $normCode = $m[1] . ' ' . $m[2];
                    if (!isset($registry[$normCode]) && $rawName !== '' && strcasecmp($rawName, $rawCode) !== 0 && strcasecmp($rawName, $normCode) !== 0) {
                        $registry[$normCode] = $rawName;
                    } elseif (!isset($registry[$normCode])) {
                        $registry[$normCode] = '';
                    }
                }
            }
        } catch (Exception $e) {}
    }

    return $registry;
}
}

if (!function_exists('slugifyCourseKey')) {
function slugifyCourseKey(string $label): string {
    $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $label) ?: $label;
    $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', trim($ascii)));
    return trim($slug, '_') ?: 'general';
}
}

/**
 * Resolve any raw NoTak folder or Zwanane course_code into ONE unified canonical course:
 *   ['course' => Display Name, 'course_key' => stable_slug, 'course_code' => 'SCS 2211' | '']
 */
if (!function_exists('resolveCanonicalCourse')) {
function resolveCanonicalCourse(string $rawCourse, string $title = '', string $fileName = ''): array {
    $registry = loadCanonicalCourseRegistry();
    $cleanRaw = preg_replace('/\s+/', ' ', trim($rawCourse));
    $lowerRaw = strtolower($cleanRaw);

    $formatCodeResult = function (string $prefix, string $digits) use ($registry): array {
        $normCode = strtoupper($prefix) . ' ' . $digits;
        $labelName = $registry[$normCode] ?? '';
        $display = $labelName !== '' ? ($normCode . ' — ' . $labelName) : $normCode;
        return [
            'course'      => $display,
            'course_key'  => strtolower($prefix) . '_' . $digits,
            'course_code' => $normCode,
        ];
    };

    // 0. Preserve gnresearch live workspace category collections cleanly
    if (stripos($cleanRaw, 'gnresearch') === 0) {
        return [
            'course'      => $cleanRaw,
            'course_key'  => slugifyCourseKey($cleanRaw),
            'course_code' => '',
        ];
    }

    // 1. Confirmed explicit cross-system & messy-folder aliases
    if ($lowerRaw === '' || in_array($lowerRaw, ['general', '🌍 all library', 'uncategorized', 'sources'], true)) {
        // Check if file title/name carries an explicit course code (auto-associate misplaced generic files)
        if (preg_match('/\b(SCS|SCI|SIA)\s*[-_]?\s*(\d{4})\b/i', $title . ' ' . $fileName, $m)) {
            $codeU = strtoupper($m[1]);
            $dig = $m[2];
            if (($codeU === 'SCI' || $codeU === 'SIA') && $dig === '2101') {
                return $formatCodeResult('SCS', '2110');
            }
            return $formatCodeResult($codeU, $dig);
        }
        return ['course' => 'General', 'course_key' => 'general', 'course_code' => ''];
    }

    if (in_array($lowerRaw, ['ull ulwazi local library', 'ulwazi in zwanane'], true)) {
        if (preg_match('/\b(SCS|SCI|SIA)\s*[-_]?\s*(\d{4})\b/i', $title . ' ' . $fileName, $m)) {
            return $formatCodeResult(strtoupper($m[1]), $m[2]);
        }
        return ['course' => 'Ulwazi Library', 'course_key' => 'ulwazi_library', 'course_code' => ''];
    }

    if (strpos($lowerRaw, 'object oriented software concepts') !== false || preg_match('/^scs\s*2201\b/i', $cleanRaw)) {
        return $formatCodeResult('SCS', '2201');
    }

    if (strpos($lowerRaw, 'texpo') === 0 || $lowerRaw === 'texpo hackathon') {
        return ['course' => 'TEXPO Hackathon', 'course_key' => 'texpo_hackathon', 'course_code' => ''];
    }

    if ($lowerRaw === 'elcz' || $lowerRaw === 'lutheran') {
        return ['course' => 'ELCZ Lutheran', 'course_key' => 'elcz_lutheran', 'course_code' => ''];
    }

    if (strpos($lowerRaw, 'rsearch methods') !== false || strpos($lowerRaw, 'research methods') !== false || preg_match('/\bscs\s*2110\b/i', $cleanRaw)) {
        return $formatCodeResult('SCS', '2110');
    }

    // 2. Match explicit course codes anywhere in the folder/course label (e.g. scs2211, SCS 2214)
    if (preg_match('/\b([A-Za-z]{2,4})\s*[-_]?\s*(\d{4})\b/', $cleanRaw, $m)) {
        return $formatCodeResult(strtoupper($m[1]), $m[2]);
    }

    // 3. Clean known minor capitalization / spelling variations
    $prettyMap = [
        'syste analysis and design'                 => 'Systems Analysis & Design',
        'data communications and computer networks' => 'Data Communications & Computer Networks',
        'artificial intelligence'                   => 'Artificial Intelligence',
        'web development'                           => 'Web Development',
        'statistics intro'                          => 'Statistics Intro',
        'dev research'                              => 'Dev Research',
        'glopkit ui bible'                          => 'Glopkit UI Bible',
        'bankabc hackathon'                         => 'BankABC Hackathon',
        'focus workspace'                           => 'Focus Workspace',
        'zwanane tasks'                             => 'Zwanane Tasks',
        'okum notes'                                => 'Okum Notes',
        'wakina write'                              => 'Wakina Write',
        'mboard notes'                              => 'mBoard Notes',
    ];
    if (($lowerRaw === 'okum notes' || $lowerRaw === 'wakina write' || $lowerRaw === 'mboard notes') && preg_match('/\b(SCS|SCI|SIA)\s*[-_]?\s*(\d{4})\b/i', $title . ' ' . $fileName, $m)) {
        $codeU = strtoupper($m[1]);
        $dig = $m[2];
        if (($codeU === 'SCI' || $codeU === 'SIA') && $dig === '2101') {
            return $formatCodeResult('SCS', '2110');
        }
        return $formatCodeResult($codeU, $dig);
    }
    if (isset($prettyMap[$lowerRaw])) {
        $disp = $prettyMap[$lowerRaw];
        return ['course' => $disp, 'course_key' => slugifyCourseKey($disp), 'course_code' => ''];
    }

    // Title-case purely lowercase folder names nicely while keeping acronyms uppercase
    $display = ($cleanRaw === $lowerRaw) ? ucwords($cleanRaw) : $cleanRaw;
    return [
        'course'      => $display,
        'course_key'  => slugifyCourseKey($display),
        'course_code' => '',
    ];
}
}

/**
 * Helper used by iLearn origin filters ('ALL' | 'notak' | 'zwanane') across deduplicated items.
 */
if (!function_exists('itemMatchesOrigin')) {
function itemMatchesOrigin(array $item, string $origin): bool {
    if ($origin === '' || $origin === 'ALL') return true;
    if (($item['source'] ?? '') === $origin) return true;
    return in_array($origin, $item['sources'] ?? [], true);
}
}

/**
 * Gather all NoTak (StudyVault) items in real time by combining live filesystem scan
 * of /home/mphatic/StudyVault with library.db metadata.
 */
if (!function_exists('loadNotakItems')) {
function loadNotakItems(): array {
    $itemsByPath = [];
    $vaultDb = getVaultDb();

    // 1. Read indexed records from library.db
    if ($vaultDb) {
        try {
            $stmt = $vaultDb->query("SELECT id, path, file_hash, course, category, created_at FROM files WHERE deleted_at IS NULL");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $p = $row['path'] ?? '';
                if (!$p || !is_file($p)) continue;
                $base = basename($p);
                if ($base[0] === '.') continue;
                $ext = strtolower(pathinfo($base, PATHINFO_EXTENSION));
                $mtime = (int)@filemtime($p);
                $size = (int)@filesize($p);
                $createdTs = !empty($row['created_at']) ? (int)strtotime($row['created_at']) : $mtime;
                $ts = max($mtime, $createdTs);
                $rawCat = $row['category'] ?: 'Other';
                $title = cleanDisplayTitle(pathinfo($base, PATHINFO_FILENAME));
                $rawCourse = trim($row['course'] ?: 'General');
                $hash = trim((string)($row['file_hash'] ?? ''));
                if ($hash === '') {
                    $hash = getFastFileSha256($p, $size, $mtime);
                }

                $itemsByPath[$p] = [
                    'id'           => 'vault:' . $row['id'],
                    'raw_id'       => (string)$row['id'],
                    'source'       => 'notak',
                    'source_label' => 'NoTak Vault',
                    'title'        => $title,
                    'file_name'    => $base,
                    'extension'    => $ext ?: 'file',
                    'category'     => normalizeUnifiedCategory($rawCat, $ext),
                    'raw_category' => $rawCat,
                    'raw_course'   => $rawCourse,
                    'course'       => $rawCourse,
                    'topic'        => '',
                    'lecturer'     => '',
                    'size'         => $size,
                    'file_hash'    => $hash,
                    'dedup_key'    => $hash !== '' ? ('sha256:' . strtolower($hash)) : ('path:' . $p),
                    'updated_at'   => $ts,
                    'path'         => $p,
                    'exists'       => true
                ];
            }
        } catch (Exception $e) {}
    }

    // 2. Live scan of /home/mphatic/StudyVault so files added/edited in real time appear immediately
    if (is_dir(VAULT_DIR)) {
        $courses = @scandir(VAULT_DIR) ?: [];
        foreach ($courses as $courseDir) {
            if ($courseDir === '.' || $courseDir === '..' || $courseDir[0] === '.' || $courseDir === '🌍 All Library') continue;
            $cFull = VAULT_DIR . '/' . $courseDir;
            if (!is_dir($cFull)) continue;

            $subEntries = @scandir($cFull) ?: [];
            foreach ($subEntries as $sub) {
                if ($sub === '.' || $sub === '..' || $sub[0] === '.') continue;
                $subFull = $cFull . '/' . $sub;
                if (is_dir($subFull)) {
                    $files = @scandir($subFull) ?: [];
                    foreach ($files as $f) {
                        if ($f === '.' || $f === '..' || $f[0] === '.') continue;
                        $fPath = $subFull . '/' . $f;
                        if (!is_file($fPath) || isset($itemsByPath[$fPath])) continue;
                        $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
                        $mtime = (int)@filemtime($fPath);
                        $size = (int)@filesize($fPath);
                        $hash = getFastFileSha256($fPath, $size, $mtime);
                        $itemsByPath[$fPath] = [
                            'id'           => 'vpath:' . base64_encode($fPath),
                            'raw_id'       => base64_encode($fPath),
                            'source'       => 'notak',
                            'source_label' => 'NoTak Vault',
                            'title'        => cleanDisplayTitle(pathinfo($f, PATHINFO_FILENAME)),
                            'file_name'    => $f,
                            'extension'    => $ext ?: 'file',
                            'category'     => normalizeUnifiedCategory($sub, $ext),
                            'raw_category' => $sub,
                            'raw_course'   => $courseDir,
                            'course'       => $courseDir,
                            'topic'        => '',
                            'lecturer'     => '',
                            'size'         => $size,
                            'file_hash'    => $hash,
                            'dedup_key'    => $hash !== '' ? ('sha256:' . strtolower($hash)) : ('path:' . $fPath),
                            'updated_at'   => $mtime,
                            'path'         => $fPath,
                            'exists'       => true
                        ];
                    }
                } elseif (is_file($subFull) && !isset($itemsByPath[$subFull])) {
                    $ext = strtolower(pathinfo($sub, PATHINFO_EXTENSION));
                    $mtime = (int)@filemtime($subFull);
                    $size = (int)@filesize($subFull);
                    $hash = getFastFileSha256($subFull, $size, $mtime);
                    $itemsByPath[$subFull] = [
                        'id'           => 'vpath:' . base64_encode($subFull),
                        'raw_id'       => base64_encode($subFull),
                        'source'       => 'notak',
                        'source_label' => 'NoTak Vault',
                        'title'        => cleanDisplayTitle(pathinfo($sub, PATHINFO_FILENAME)),
                        'file_name'    => $sub,
                        'extension'    => $ext ?: 'file',
                        'category'     => normalizeUnifiedCategory('Other', $ext),
                        'raw_category' => 'Course Material',
                        'raw_course'   => $courseDir,
                        'course'       => $courseDir,
                        'topic'        => '',
                        'lecturer'     => '',
                        'size'         => $size,
                        'file_hash'    => $hash,
                        'dedup_key'    => $hash !== '' ? ('sha256:' . strtolower($hash)) : ('path:' . $subFull),
                        'updated_at'   => $mtime,
                        'path'         => $subFull,
                        'exists'       => true
                    ];
                }
            }
        }
    }

    return array_values($itemsByPath);
}
}

/**
 * Resolve physical path of a Zwanane document using its content-addressed SHA256 file_hash.
 */
if (!function_exists('resolveZwananeDocPath')) {
function resolveZwananeDocPath(string $hash, string $fileName = ''): ?string {
    if ($hash !== '') {
        $hashPath = ZWANANE_LIB_DIR . '/' . $hash;
        if (is_file($hashPath)) return $hashPath;
    }
    if ($fileName !== '') {
        $candidates = [
            ZWANANE_LIB_DIR . '/' . $fileName,
            '/home/mphatic/Documents/' . $fileName,
            '/home/mphatic/Downloads/' . $fileName,
            VAULT_DIR . '/' . $fileName
        ];
        foreach ($candidates as $cand) {
            if (is_file($cand)) return $cand;
        }
    }
    return null;
}
}

/**
 * Gather all Zwanane items in real time while filtering out synthetic concurrency/test artifacts.
 */
if (!function_exists('loadZwananeItems')) {
function loadZwananeItems(): array {
    $items = [];
    $zDb = getZwananeDb();
    if (!$zDb) return $items;

    // 1. Zwanane Documents (Ulwazi Library)
    try {
        $stmt = $zDb->query("SELECT id, title, file_name, file_size, mime_type, file_hash, course_code, topic, category, created_at, updated_at FROM documents WHERE is_deleted = 0");
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $hash = trim((string)($r['file_hash'] ?? ''));
            $fileName = $r['file_name'] ?: ($r['title'] . '.pdf');
            $title = $r['title'] ?: pathinfo($fileName, PATHINFO_FILENAME);
            if (isIgnoredTestItem('zdoc:' . $r['id'], $title)) continue;

            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            if (!$ext && !empty($r['mime_type'])) {
                if (strpos($r['mime_type'], 'pdf') !== false) $ext = 'pdf';
                elseif (strpos($r['mime_type'], 'presentation') !== false) $ext = 'pptx';
                elseif (strpos($r['mime_type'], 'word') !== false) $ext = 'docx';
                elseif (strpos($r['mime_type'], 'sheet') !== false) $ext = 'xlsx';
                elseif (strpos($r['mime_type'], 'png') !== false) $ext = 'png';
                elseif (strpos($r['mime_type'], 'jpeg') !== false) $ext = 'jpg';
            }
            $physPath = resolveZwananeDocPath($hash, $fileName);
            $tsMs = max((int)($r['updated_at'] ?? 0), (int)($r['created_at'] ?? 0));
            $ts = $tsMs > 2000000000 ? (int)floor($tsMs / 1000) : $tsMs;
            $sz = (int)($r['file_size'] ?: ($physPath ? @filesize($physPath) : 0));
            if ($physPath && is_file($physPath)) {
                $ts = max($ts, (int)@filemtime($physPath));
                if ($hash === '') {
                    $hash = getFastFileSha256($physPath, $sz, (int)@filemtime($physPath));
                }
            }
            $rawCat = $r['category'] ?: 'Books';
            $rawCourse = trim($r['course_code'] ?: 'GENERAL');
            $items[] = [
                'id'           => 'zdoc:' . $r['id'],
                'raw_id'       => (string)$r['id'],
                'source'       => 'zwanane',
                'source_label' => 'Zwanane Ulwazi',
                'title'        => $title,
                'file_name'    => $fileName,
                'extension'    => $ext ?: 'pdf',
                'category'     => normalizeUnifiedCategory($rawCat, $ext),
                'raw_category' => $rawCat,
                'raw_course'   => $rawCourse,
                'course'       => $rawCourse,
                'topic'        => trim($r['topic'] ?? ''),
                'lecturer'     => '',
                'size'         => $sz,
                'file_hash'    => $hash,
                'dedup_key'    => $hash !== '' ? ('sha256:' . strtolower($hash)) : ('id:zdoc:' . $r['id']),
                'updated_at'   => $ts ?: time(),
                'path'         => $physPath ?: '',
                'exists'       => ($physPath !== null)
            ];
        }
    } catch (Exception $e) {}

    // 2. Zwanane Notes (filters out concurrency test fixtures!)
    try {
        $stmt = $zDb->query("SELECT id, title, content, course_code, topic, lecturer, tags, created_at, updated_at FROM notes WHERE is_deleted = 0");
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $content = (string)($r['content'] ?? '');
            $title = trim($r['title'] ?: 'Untitled Zwanane Note');
            if (isIgnoredTestItem('znote:' . $r['id'], $title, $content)) continue;

            $tsMs = max((int)($r['updated_at'] ?? 0), (int)($r['created_at'] ?? 0));
            $ts = $tsMs > 2000000000 ? (int)floor($tsMs / 1000) : $tsMs;
            $rawCourse = trim($r['course_code'] ?: 'GENERAL');
            $normHash = md5(strtolower(trim($title) . '|' . preg_replace('/\s+/', ' ', trim($content))));
            $items[] = [
                'id'           => 'znote:' . $r['id'],
                'raw_id'       => (string)$r['id'],
                'source'       => 'zwanane',
                'source_label' => 'Zwanane Notes',
                'title'        => $title,
                'file_name'    => $title . '.md',
                'extension'    => 'md',
                'category'     => 'Notes',
                'raw_category' => 'Zwanane Note',
                'raw_course'   => $rawCourse,
                'course'       => $rawCourse,
                'topic'        => trim($r['topic'] ?? ''),
                'lecturer'     => trim($r['lecturer'] ?? ''),
                'size'         => strlen($content),
                'file_hash'    => '',
                'dedup_key'    => 'vmd:' . $normHash,
                'updated_at'   => $ts ?: time(),
                'snippet'      => substr(preg_replace('/\s+/', ' ', strip_tags($content)), 0, 180),
                'exists'       => true
            ];
        }
    } catch (Exception $e) {}

    // 3. Zwanane Lecture Logs
    try {
        $stmt = $zDb->query("SELECT id, course_code, topic, description, venue, lecturer_name, lecture_date, created_at, updated_at FROM lecture_logs WHERE is_deleted = 0");
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $topic = trim($r['topic'] ?: 'Lecture Log');
            $desc = (string)($r['description'] ?? '');
            if (isIgnoredTestItem('zlec:' . $r['id'], $topic, $desc)) continue;

            $tsMs = max((int)($r['updated_at'] ?? 0), (int)($r['created_at'] ?? 0), (int)($r['lecture_date'] ?? 0));
            $ts = $tsMs > 2000000000 ? (int)floor($tsMs / 1000) : $tsMs;
            $rawCourse = trim($r['course_code'] ?: 'GENERAL');
            $items[] = [
                'id'           => 'zlec:' . $r['id'],
                'raw_id'       => (string)$r['id'],
                'source'       => 'zwanane',
                'source_label' => 'Zwanane Lecture',
                'title'        => 'Lecture: ' . $topic,
                'file_name'    => $topic . '.md',
                'extension'    => 'md',
                'category'     => 'Notes',
                'raw_category' => 'Lecture Log',
                'raw_course'   => $rawCourse,
                'course'       => $rawCourse,
                'topic'        => $topic,
                'lecturer'     => trim($r['lecturer_name'] ?? ''),
                'size'         => strlen($desc) + strlen($topic) + 64,
                'file_hash'    => '',
                'dedup_key'    => 'vmd:' . md5(strtolower($rawCourse . '|' . $topic . '|' . preg_replace('/\s+/', ' ', trim($desc)))),
                'updated_at'   => $ts ?: time(),
                'snippet'      => substr(preg_replace('/\s+/', ' ', $desc), 0, 180),
                'exists'       => true
            ];
        }
    } catch (Exception $e) {}

    // 4. Zwanane Focus Workspace Docs
    try {
        $stmt = $zDb->query("SELECT id, title, status, doc_content, created_at, updated_at FROM focus_tasks WHERE is_deleted = 0 AND doc_content IS NOT NULL AND TRIM(doc_content) != ''");
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $content = (string)$r['doc_content'];
            $title = trim($r['title'] ?: 'Focus Document');
            if (isIgnoredTestItem('zfocus:' . $r['id'], $title, $content)) continue;

            $tsMs = max((int)($r['updated_at'] ?? 0), (int)($r['created_at'] ?? 0));
            $ts = $tsMs > 2000000000 ? (int)floor($tsMs / 1000) : $tsMs;
            $items[] = [
                'id'           => 'zfocus:' . $r['id'],
                'raw_id'       => (string)$r['id'],
                'source'       => 'zwanane',
                'source_label' => 'Zwanane Focus',
                'title'        => $title,
                'file_name'    => $title . '.md',
                'extension'    => 'md',
                'category'     => 'Notes',
                'raw_category' => 'Focus Doc',
                'raw_course'   => 'FOCUS WORKSPACE',
                'course'       => 'FOCUS WORKSPACE',
                'topic'        => $r['status'] ?? '',
                'lecturer'     => '',
                'size'         => strlen($content),
                'file_hash'    => '',
                'dedup_key'    => 'vmd:' . md5(strtolower($title . '|' . preg_replace('/\s+/', ' ', trim($content)))),
                'updated_at'   => $ts ?: time(),
                'snippet'      => substr(preg_replace('/\s+/', ' ', $content), 0, 180),
                'exists'       => true
            ];
        }
    } catch (Exception $e) {}

    // 5. Zwanane Tasks with Markdown Document Content
    try {
        $stmt = $zDb->query("SELECT id, title, priority, doc_content, created_at, updated_at FROM tasks WHERE is_deleted = 0 AND doc_content IS NOT NULL AND TRIM(doc_content) != ''");
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $content = (string)$r['doc_content'];
            $title = trim($r['title'] ?: 'Task Document');
            if (isIgnoredTestItem('ztask:' . $r['id'], $title, $content)) continue;

            $tsMs = max((int)($r['updated_at'] ?? 0), (int)($r['created_at'] ?? 0));
            $ts = $tsMs > 2000000000 ? (int)floor($tsMs / 1000) : $tsMs;
            $items[] = [
                'id'           => 'ztask:' . $r['id'],
                'raw_id'       => (string)$r['id'],
                'source'       => 'zwanane',
                'source_label' => 'Zwanane Task Doc',
                'title'        => $title,
                'file_name'    => $title . '.md',
                'extension'    => 'md',
                'category'     => 'Notes',
                'raw_category' => 'Task Doc',
                'raw_course'   => 'ZWANANE TASKS',
                'course'       => 'ZWANANE TASKS',
                'topic'        => $r['priority'] ?? '',
                'lecturer'     => '',
                'size'         => strlen($content),
                'file_hash'    => '',
                'dedup_key'    => 'vmd:' . md5(strtolower($title . '|' . preg_replace('/\s+/', ' ', trim($content)))),
                'updated_at'   => $ts ?: time(),
                'snippet'      => substr(preg_replace('/\s+/', ' ', $content), 0, 180),
                'exists'       => true
            ];
        }
    } catch (Exception $e) {}

    // 6. Zwanane Qprint Business Dossiers (Read-Only Live Pool for iLearn Bridge)
    try {
        $qp = getQprintBusinessSnapshot();
        if (!empty($qp['ok']) && ($qp['summary']['total_jobs'] > 0 || $qp['summary']['total_clients'] > 0)) {
            $qpTs = (int)($qp['latest_updated_at'] ?? time());
            $dossiers = [
                [
                    'id'      => 'zqprint:summary',
                    'title'   => 'Qprint Business Summary & P&L Dossier',
                    'topic'   => 'Revenue, Cash, Supplies & Net Profit',
                    'snippet' => sprintf(
                        'Jobs: %d · Billed: R%.0f ($%.2f) · Collected: R%.0f · Unpaid: R%.0f · Net Cash: R%.0f',
                        $qp['summary']['fulfilled_jobs'],
                        $qp['summary']['gross_billed_zar'],
                        $qp['summary']['gross_billed_usd'],
                        $qp['summary']['cash_collected_zar'],
                        $qp['summary']['unpaid_debt_zar'],
                        $qp['summary']['net_cash_profit_zar']
                    ),
                ],
                [
                    'id'      => 'zqprint:ledger',
                    'title'   => 'Qprint Print Jobs Ledger (Full History)',
                    'topic'   => 'All Fulfilled Jobs, Receipts & Balances',
                    'snippet' => sprintf(
                        '%d total records across %d unique clients (rate: $1 = R15).',
                        $qp['summary']['total_jobs'],
                        $qp['summary']['total_clients']
                    ),
                ],
                [
                    'id'      => 'zqprint:clients',
                    'title'   => 'Qprint Client CRM & Repeat Directory',
                    'topic'   => 'Clients, Visit Counts & Balances',
                    'snippet' => sprintf(
                        '%d clients tracked · %d repeat customers · R%.0f unpaid receivable.',
                        $qp['summary']['total_clients'],
                        $qp['summary']['repeat_clients'],
                        $qp['summary']['unpaid_debt_zar']
                    ),
                ],
                [
                    'id'      => 'zqprint:lost_demand',
                    'title'   => 'Qprint Inquiries & Unavailable Demand Log',
                    'topic'   => 'Curious Quotes & Lost Outage Demand',
                    'snippet' => sprintf(
                        '%d inquiries · %d unavailable/missed (R%.0f lost demand).',
                        $qp['summary']['inquiries_count'],
                        $qp['summary']['unavailable_count'],
                        $qp['summary']['lost_demand_zar']
                    ),
                ],
            ];
            foreach ($dossiers as $d) {
                $items[] = [
                    'id'           => $d['id'],
                    'raw_id'       => $d['id'],
                    'source'       => 'zwanane',
                    'source_label' => 'Zwanane Qprint',
                    'title'        => $d['title'],
                    'file_name'    => $d['title'] . '.md',
                    'extension'    => 'md',
                    'category'     => 'Notes',
                    'raw_category' => 'Qprint Data',
                    'raw_course'   => 'QPRINT BUSINESS',
                    'course'       => 'QPRINT BUSINESS',
                    'topic'        => $d['topic'],
                    'lecturer'     => 'Qprint Officer',
                    'size'         => 2048,
                    'file_hash'    => '',
                    'dedup_key'    => 'id:' . $d['id'],
                    'updated_at'   => $qpTs > 0 ? $qpTs : time(),
                    'snippet'      => $d['snippet'],
                    'exists'       => true,
                ];
            }
        }
    } catch (Exception $e) {}

    return $items;
}
}

/**
 * Gather all Okum Desktop Assistant notes from ~/.local/share/okum/okum.db (read-only)
 * while filtering out empty drafts and synthetic auto-save test notes.
 */
if (!function_exists('loadOkumItems')) {
function loadOkumItems(): array {
    $items = [];
    $oDb = getOkumDb();
    if (!$oDb) return $items;

    try {
        $stmt = $oDb->query("SELECT id, title, category, content, pinned, created_at, updated_at FROM notes ORDER BY pinned DESC, updated_at DESC");
        $seenContentHashes = [];
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $content = (string)($r['content'] ?? '');
            $cleanBody = trim($content);
            if ($cleanBody === '') continue;

            $title = trim((string)($r['title'] ?: 'Untitled Okum Note'));
            if (isIgnoredTestItem('oknote:' . $r['id'], $title, $content)) continue;

            // Collapse identical body drafts created during title typing
            $bodyHash = md5(preg_replace('/\s+/', ' ', strtolower($cleanBody)));
            if (isset($seenContentHashes[$bodyHash])) continue;
            $seenContentHashes[$bodyHash] = true;

            $ts = !empty($r['updated_at']) ? (int)strtotime($r['updated_at']) : (!empty($r['created_at']) ? (int)strtotime($r['created_at']) : time());
            if ($ts <= 0) $ts = time();

            $cat = trim((string)($r['category'] ?: 'General'));
            $normHash = md5(strtolower(trim($title) . '|' . preg_replace('/\s+/', ' ', $cleanBody)));

            $items[] = [
                'id'           => 'oknote:' . $r['id'],
                'raw_id'       => (string)$r['id'],
                'source'       => 'okum',
                'source_label' => 'Okum Notes',
                'title'        => $title,
                'file_name'    => $title . '.md',
                'extension'    => 'md',
                'category'     => 'Notes',
                'raw_category' => 'Okum • ' . $cat,
                'raw_course'   => 'Okum Notes',
                'course'       => 'Okum Notes',
                'topic'        => $cat,
                'lecturer'     => '',
                'size'         => strlen($content),
                'file_hash'    => '',
                'dedup_key'    => 'vmd:' . $normHash,
                'updated_at'   => $ts,
                'snippet'      => substr(preg_replace('/\s+/', ' ', strip_tags($content)), 0, 180),
                'exists'       => true
            ];
        }
    } catch (Exception $e) {}

    return $items;
}
}

/**
 * Gather all Wakina Write notes synced from Wakina Pi into `/var/www/html/reader/data/wakina_write/`.
 */
if (!function_exists('loadWakinaWriteItems')) {
function loadWakinaWriteItems(): array {
    $items = [];
    $idxPath = WAKINA_WRITE_DIR . '/index.json';
    if (!is_file($idxPath) || !is_readable($idxPath)) return $items;
    $dec = @json_decode((string)@file_get_contents($idxPath), true);
    if (!is_array($dec) || empty($dec['notes']) || !is_array($dec['notes'])) return $items;

    foreach ($dec['notes'] as $nid => $meta) {
        if (!is_array($meta)) continue;
        $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($meta['id'] ?? $nid));
        if ($safeId === '') continue;
        $title = trim((string)($meta['title'] ?? 'Untitled Wakina Note')) ?: 'Untitled Wakina Note';
        $folder = trim((string)($meta['folder'] ?? 'Inbox')) ?: 'Inbox';
        $rawCourse = (strtolower($folder) === 'inbox') ? 'Wakina Write' : $folder;
        $ts = !empty($meta['updated_at']) ? (int)strtotime((string)$meta['updated_at']) : time();
        if ($ts <= 0) $ts = time();
        $snippet = (string)($meta['snippet'] ?? '');
        $size = (int)($meta['size'] ?? strlen($snippet));

        $items[] = [
            'id'           => 'wkwrite:' . $safeId,
            'raw_id'       => $safeId,
            'source'       => 'wakina_write',
            'source_label' => 'Wakina Write',
            'title'        => $title,
            'file_name'    => $title . '.md',
            'extension'    => 'md',
            'category'     => 'Notes',
            'raw_category' => 'Wakina Write • ' . $folder,
            'raw_course'   => $rawCourse,
            'course'       => $rawCourse,
            'topic'        => $folder,
            'lecturer'     => '',
            'size'         => $size,
            'file_hash'    => '',
            'dedup_key'    => 'wkwrite:' . $safeId,
            'updated_at'   => $ts,
            'snippet'      => $snippet,
            'pinned'       => !empty($meta['pinned']),
            'exists'       => true,
        ];
    }
    return $items;
}
}

/**
 * Gather all human-approved mBoard readable board transcripts published by assRead
 * into `/var/www/html/mboard/data/published_reads/`.
 */
if (!function_exists('loadMBoardItems')) {
function loadMBoardItems(): array {
    $items = [];
    $idxPath = MBOARD_READS_DIR . '/index.json';
    if (!is_file($idxPath) || !is_readable($idxPath)) return $items;
    $dec = @json_decode((string)@file_get_contents($idxPath), true);
    if (!is_array($dec) || empty($dec['notes']) || !is_array($dec['notes'])) return $items;

    foreach ($dec['notes'] as $bid => $meta) {
        if (!is_array($meta)) continue;
        $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($meta['id'] ?? $bid));
        if ($safeId === '') continue;
        $title = trim((string)($meta['title'] ?? 'Untitled mBoard')) ?: 'Untitled mBoard';
        $courseTag = trim((string)($meta['course_tag'] ?? ''));
        $rawCourse = $courseTag !== '' ? $courseTag : 'mBoard Notes';
        $ts = !empty($meta['updated_at']) ? (int)strtotime((string)$meta['updated_at']) : time();
        if ($ts <= 0) $ts = time();
        $snippet = (string)($meta['snippet'] ?? '');
        $size = (int)($meta['size'] ?? strlen($snippet));

        $items[] = [
            'id'           => 'mboard:' . $safeId,
            'raw_id'       => $safeId,
            'source'       => 'mboard',
            'source_label' => 'mBoard Notes',
            'title'        => $title,
            'file_name'    => $title . '.md',
            'extension'    => 'md',
            'category'     => 'Notes',
            'raw_category' => 'mBoard Notes • ' . ($courseTag ?: 'Whiteboard'),
            'raw_course'   => $rawCourse,
            'course'       => $rawCourse,
            'topic'        => $courseTag ?: 'Whiteboard Transcript',
            'lecturer'     => '',
            'size'         => $size,
            'file_hash'    => '',
            'dedup_key'    => 'mboard:' . $safeId,
            'updated_at'   => $ts,
            'snippet'      => $snippet,
            'pinned'       => false,
            'exists'       => true,
        ];
    }
    return $items;
}
}

/**
 * Render a neat, structured, live Markdown dossier for a gnresearch project directory.
 */
if (!function_exists('renderGnresearchProjectMarkdown')) {
function renderGnresearchProjectMarkdown(string $folderName, string $dirPath, ?array $manifest): string {
    $hasManifest = is_array($manifest) && !empty($manifest);
    $name = trim((string)($manifest['name'] ?? '')) ?: ucwords(str_replace(['_', '-'], ' ', $folderName));
    $category = trim((string)($manifest['category'] ?? '')) ?: 'Workspace';
    $subcat = trim((string)($manifest['subcategory'] ?? ''));
    $statusRaw = strtolower(trim((string)($manifest['status'] ?? ($hasManifest ? 'active' : 'live'))));
    $statusUpper = strtoupper($statusRaw ?: 'LIVE');
    $pct = isset($manifest['completion_pct']) && is_numeric($manifest['completion_pct']) ? (int)$manifest['completion_pct'] : null;

    $updatedStr = trim((string)($manifest['updated_at'] ?? ''));
    $updatedTs = $updatedStr !== '' ? (int)@strtotime($updatedStr) : (int)@filemtime($dirPath);
    if ($updatedTs <= 0) $updatedTs = (int)@filemtime($dirPath);
    $updatedFmt = $updatedTs > 0 ? date('Y-m-d H:i', $updatedTs) : 'Live';

    $md = "# {$name}\n\n";
    $meta = [
        "**Source:** `gnresearch Live Mirror (Read-Only)`",
        "**Status:** `{$statusUpper}`",
    ];
    if ($pct !== null) {
        $meta[] = "**Completion:** `{$pct}%`";
    }
    $meta[] = "**Category:** `{$category}`" . ($subcat !== '' ? " ({$subcat})" : '');
    $meta[] = "**Updated:** `{$updatedFmt}`";
    $meta[] = "**Folder:** `gnresearch/{$folderName}`";
    $md .= implode(' • ', $meta) . "\n\n---\n\n";

    if ($hasManifest) {
        $summary = trim((string)($manifest['summary'] ?? ''));
        if ($summary !== '') {
            $md .= "> {$summary}\n\n";
        }
        $problem = trim((string)($manifest['problem'] ?? ''));
        if ($problem !== '') {
            $md .= "## Problem\n\n{$problem}\n\n";
        }
        $solution = trim((string)($manifest['solution'] ?? ''));
        if ($solution !== '') {
            $md .= "## Architecture & Solution\n\n{$solution}\n\n";
        }
        $impact = trim((string)($manifest['impact'] ?? ''));
        if ($impact !== '') {
            $md .= "## Current State & Impact\n\n{$impact}\n\n";
        }
        $stack = is_array($manifest['stack'] ?? null) ? array_values(array_filter(array_map('trim', $manifest['stack']))) : [];
        if (!empty($stack)) {
            $stackBadges = implode(' • ', array_map(fn($s) => "`{$s}`", $stack));
            $md .= "## Tech Stack\n\n{$stackBadges}\n\n";
        }
        $nextSteps = is_array($manifest['next_steps'] ?? null) ? array_values(array_filter(array_map('trim', $manifest['next_steps']))) : [];
        if (!empty($nextSteps)) {
            $md .= "## Next Steps\n\n";
            foreach ($nextSteps as $step) {
                $md .= "- [ ] {$step}\n";
            }
            $md .= "\n";
        }
        $keyFiles = is_array($manifest['key_files'] ?? null) ? array_values(array_filter(array_map('trim', $manifest['key_files']))) : [];
        if (!empty($keyFiles)) {
            $md .= "## Highlighted Key Files\n\n";
            foreach ($keyFiles as $kf) {
                $md .= "- `{$kf}`\n";
            }
            $md .= "\n";
        }
        $tags = is_array($manifest['tags'] ?? null) ? array_values(array_filter(array_map('trim', $manifest['tags']))) : [];
        if (!empty($tags)) {
            $md .= "**Tags:** " . implode(', ', array_map(fn($t) => "`#{$t}`", $tags)) . "\n\n";
        }
    } else {
        $md .= "> Live workspace folder automatically mirrored from `/home/mphatic/Desktop/gnresearch/{$folderName}`. Add a `.gnresearch.json` manifest to enrich this dossier with structured summary, problem, solution, and impact.\n\n";
    }

    // Live Disk Inventory (real-time files & immediate subfolders)
    $md .= "---\n\n## Live Files & Subfolders\n\n";
    $entries = @scandir($dirPath) ?: [];
    $rows = [];
    $subSummaries = [];

    foreach ($entries as $e) {
        if ($e === '.' || $e === '..' || $e[0] === '.') continue;
        $full = $dirPath . '/' . $e;
        if (is_link($full)) continue;
        if (is_dir($full)) {
            if (isGnresearchIgnoredDir($e)) continue;
            $subItems = array_values(array_filter(@scandir($full) ?: [], fn($x) => $x !== '.' && $x !== '..' && $x[0] !== '.'));
            $cnt = count($subItems);
            $mt = (int)@filemtime($full);
            $rows[] = [
                'name' => "`{$e}/`",
                'type' => 'Folder',
                'size' => "{$cnt} item" . ($cnt === 1 ? '' : 's'),
                'mtime' => $mt,
                'date' => $mt > 0 ? date('Y-m-d H:i', $mt) : '-',
            ];
            if ($cnt > 0) {
                $previewFiles = [];
                foreach ($subItems as $sf) {
                    if (isGnresearchSensitiveFile($sf)) continue;
                    $sFull = $full . '/' . $sf;
                    if (is_file($sFull)) {
                        $previewFiles[] = "`{$sf}` (" . gnresearchFormatBytes((int)@filesize($sFull)) . ")";
                    } elseif (is_dir($sFull) && !isGnresearchIgnoredDir($sf)) {
                        $previewFiles[] = "`{$sf}/`";
                    }
                    if (count($previewFiles) >= 12) break;
                }
                if (!empty($previewFiles)) {
                    $more = ($cnt > count($previewFiles)) ? ' _…and more_' : '';
                    $subSummaries[] = "- **`{$e}/`**: " . implode(', ', $previewFiles) . $more;
                }
            }
        } elseif (is_file($full)) {
            if (isGnresearchSensitiveFile($e)) continue;
            $ext = strtoupper(pathinfo($e, PATHINFO_EXTENSION)) ?: 'FILE';
            $sz = (int)@filesize($full);
            $mt = (int)@filemtime($full);
            $rows[] = [
                'name' => "`{$e}`",
                'type' => $ext,
                'size' => gnresearchFormatBytes($sz),
                'mtime' => $mt,
                'date' => $mt > 0 ? date('Y-m-d H:i', $mt) : '-',
            ];
        }
    }

    usort($rows, fn($a, $b) => ($b['mtime'] <=> $a['mtime']));

    if (empty($rows)) {
        $md .= "_Folder is currently empty — any file or subfolder you create will appear here automatically._\n";
    } else {
        $md .= "| Entry | Type | Size | Last Modified |\n| :--- | :---: | ---: | :---: |\n";
        foreach (array_slice($rows, 0, 80) as $r) {
            $md .= "| {$r['name']} | {$r['type']} | {$r['size']} | {$r['date']} |\n";
        }
        if (count($rows) > 80) {
            $rem = count($rows) - 80;
            $md .= "\n_…plus {$rem} additional entries on disk._\n";
        }
        if (!empty($subSummaries)) {
            $md .= "\n### Inside Subfolders\n\n" . implode("\n", array_slice($subSummaries, 0, 20)) . "\n";
        }
    }

    return $md;
}
}

/**
 * Gather all live gnresearch projects (as neat virtual Markdown dossiers) plus curated
 * readable project documents (depth 1 & depth 2) in strictly read-only mode.
 */
if (!function_exists('loadGnresearchItems')) {
function loadGnresearchItems(): array {
    $items = [];
    if (!is_dir(GNRESEARCH_DIR)) return $items;

    $folders = @scandir(GNRESEARCH_DIR) ?: [];
    foreach ($folders as $folder) {
        if (isGnresearchIgnoredDir($folder)) continue;
        $dirPath = GNRESEARCH_DIR . '/' . $folder;
        if (!is_dir($dirPath) || is_link($dirPath)) continue;

        $manifestPath = $dirPath . '/.gnresearch.json';
        $manifest = null;
        $manifestMtime = 0;
        if (is_file($manifestPath) && is_readable($manifestPath)) {
            $manifestMtime = (int)@filemtime($manifestPath);
            $decoded = @json_decode((string)@file_get_contents($manifestPath), true);
            if (is_array($decoded)) {
                $manifest = $decoded;
            }
        }

        $projName = trim((string)($manifest['name'] ?? '')) ?: ucwords(str_replace(['_', '-'], ' ', $folder));
        $catName = trim((string)($manifest['category'] ?? '')) ?: 'Workspace';
        $courseLabel = 'gnresearch • ' . $catName;
        $subcat = trim((string)($manifest['subcategory'] ?? ''));
        $status = strtolower(trim((string)($manifest['status'] ?? ($manifest ? 'active' : 'live'))));
        $pct = isset($manifest['completion_pct']) && is_numeric($manifest['completion_pct']) ? (int)$manifest['completion_pct'] : null;
        $summary = trim((string)($manifest['summary'] ?? ''));
        $stack = is_array($manifest['stack'] ?? null) ? array_values(array_filter(array_map('trim', $manifest['stack']))) : [];
        $tags = is_array($manifest['tags'] ?? null) ? array_values(array_filter(array_map('trim', $manifest['tags']))) : [];

        $latestTs = max((int)@filemtime($dirPath), $manifestMtime);
        if (!empty($manifest['updated_at'])) {
            $mTs = (int)@strtotime((string)$manifest['updated_at']);
            if ($mTs > 0 && $mTs <= time() + 86400) {
                $latestTs = max($latestTs, $mTs);
            }
        }

        $fileCount = 0;
        $subdirCount = 0;
        $childNames = [];
        $entries = @scandir($dirPath) ?: [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry[0] === '.') continue;
            $full = $dirPath . '/' . $entry;
            if (is_link($full)) continue;

            if (is_dir($full)) {
                if (isGnresearchIgnoredDir($entry)) continue;
                $subdirCount++;
                $childNames[] = $entry;
                $sm = (int)@filemtime($full);
                if ($sm > $latestTs) $latestTs = $sm;

                // Depth-2 curated readable docs inside immediate subfolders
                $subFiles = @scandir($full) ?: [];
                foreach ($subFiles as $sf) {
                    if ($sf === '.' || $sf === '..' || $sf[0] === '.') continue;
                    $sFull = $full . '/' . $sf;
                    if (!is_file($sFull) || is_link($sFull)) continue;
                    $sz = (int)@filesize($sFull);
                    $mt = (int)@filemtime($sFull);
                    if ($mt > $latestTs) $latestTs = $mt;
                    if (!isGnresearchReadableDoc($sf, $sz)) continue;

                    $ext = strtolower(pathinfo($sf, PATHINFO_EXTENSION));
                    $relPath = $folder . '/' . $entry . '/' . $sf;
                    $hash = getFastFileSha256($sFull, $sz, $mt);
                    $docTitle = cleanDisplayTitle(pathinfo($sf, PATHINFO_FILENAME));
                    $docCourse = $courseLabel;
                    if (preg_match('/\b(SCS|SCI|SIA)\s*[-_]?\s*(\d{4})\b/i', $sf . ' ' . $docTitle, $cm)) {
                        $docCourse = strtoupper($cm[1]) . ' ' . $cm[2];
                    }
                    $items[] = [
                        'id'           => 'gnfile:' . base64_encode($relPath),
                        'raw_id'       => $relPath,
                        'source'       => 'gnresearch',
                        'source_label' => 'gnresearch Doc',
                        'title'        => $docTitle,
                        'file_name'    => $sf,
                        'extension'    => $ext ?: 'file',
                        'category'     => normalizeUnifiedCategory('Other', $ext),
                        'raw_category' => $projName . ' / ' . $entry,
                        'raw_course'   => $docCourse,
                        'course'       => $docCourse,
                        'topic'        => $projName,
                        'lecturer'     => '',
                        'size'         => $sz,
                        'file_hash'    => $hash,
                        'dedup_key'    => $hash !== '' ? ('sha256:' . strtolower($hash)) : ('gnfile:' . $relPath),
                        'updated_at'   => $mt ?: $latestTs,
                        'path'         => $sFull,
                        'search_extra' => implode(' ', [$folder, $projName, $entry, $catName, $subcat]),
                        'exists'       => true,
                    ];
                }
            } elseif (is_file($full)) {
                if (isGnresearchSensitiveFile($entry)) continue;
                $fileCount++;
                $childNames[] = $entry;
                $sz = (int)@filesize($full);
                $mt = (int)@filemtime($full);
                if ($mt > $latestTs) $latestTs = $mt;

                if (isGnresearchReadableDoc($entry, $sz)) {
                    $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                    $relPath = $folder . '/' . $entry;
                    $hash = getFastFileSha256($full, $sz, $mt);
                    $docTitle = cleanDisplayTitle(pathinfo($entry, PATHINFO_FILENAME));
                    $docCourse = $courseLabel;
                    if (preg_match('/\b(SCS|SCI|SIA)\s*[-_]?\s*(\d{4})\b/i', $entry . ' ' . $docTitle, $cm)) {
                        $docCourse = strtoupper($cm[1]) . ' ' . $cm[2];
                    }
                    $items[] = [
                        'id'           => 'gnfile:' . base64_encode($relPath),
                        'raw_id'       => $relPath,
                        'source'       => 'gnresearch',
                        'source_label' => 'gnresearch Doc',
                        'title'        => $docTitle,
                        'file_name'    => $entry,
                        'extension'    => $ext ?: 'file',
                        'category'     => normalizeUnifiedCategory('Other', $ext),
                        'raw_category' => $projName . ' • ' . strtoupper($ext),
                        'raw_course'   => $docCourse,
                        'course'       => $docCourse,
                        'topic'        => $projName,
                        'lecturer'     => '',
                        'size'         => $sz,
                        'file_hash'    => $hash,
                        'dedup_key'    => $hash !== '' ? ('sha256:' . strtolower($hash)) : ('gnfile:' . $relPath),
                        'updated_at'   => $mt ?: $latestTs,
                        'path'         => $full,
                        'search_extra' => implode(' ', [$folder, $projName, $catName, $subcat]),
                        'exists'       => true,
                    ];
                }
            }
        }

        $statusMeta = strtoupper($status);
        if ($pct !== null) {
            $statusMeta .= " • {$pct}%";
        }
        $invSummary = "{$fileCount} file" . ($fileCount === 1 ? '' : 's') . ($subdirCount > 0 ? " • {$subdirCount} dir" . ($subdirCount === 1 ? '' : 's') : '');
        $snippet = $summary !== ''
            ? $summary
            : "Live gnresearch workspace project ({$invSummary}). Automatically mirrored read-only from disk.";
        $approxSize = $manifestPath && is_file($manifestPath) ? ((int)@filesize($manifestPath) + ($fileCount * 48) + 256) : (320 + ($fileCount * 48));

        $items[] = [
            'id'             => 'gnproj:' . base64_encode($folder),
            'raw_id'         => $folder,
            'source'         => 'gnresearch',
            'source_label'   => 'gnresearch Project',
            'title'          => $projName,
            'file_name'      => $projName . ' (Live Dossier).md',
            'extension'      => 'md',
            'category'       => 'Notes',
            'raw_category'   => "{$statusMeta} • {$invSummary}",
            'raw_course'     => $courseLabel,
            'course'         => $courseLabel,
            'topic'          => $subcat !== '' ? $subcat : $folder,
            'lecturer'       => '',
            'size'           => $approxSize,
            'file_hash'      => '',
            'dedup_key'      => 'gnproj:' . strtolower($folder),
            'updated_at'     => $latestTs ?: time(),
            'snippet'        => substr(preg_replace('/\s+/', ' ', $snippet), 0, 210),
            'gn_is_project'  => true,
            'gn_status'      => $status,
            'gn_completion'  => $pct,
            'gn_files_count' => $fileCount,
            'gn_dirs_count'  => $subdirCount,
            'search_extra'   => implode(' ', array_merge(
                [$folder, $projName, $catName, $subcat, $status, $summary],
                [trim((string)($manifest['problem'] ?? '')), trim((string)($manifest['solution'] ?? '')), trim((string)($manifest['impact'] ?? ''))],
                $stack,
                $tags,
                array_slice($childNames, 0, 40)
            )),
            'exists'         => true,
        ];
    }

    return $items;
}
}

/**
 * Score duplicate item placements so canonical course-coded copies win cleanly over misc folders.
 */
if (!function_exists('scoreUnifiedCanonicalItem')) {
function scoreUnifiedCanonicalItem(array $item): int {
    $score = 0;
    $ck = (string)($item['course_key'] ?? '');
    if (!empty($item['course_code'])) {
        $score += 600;
    }
    if (!in_array($ck, ['general', 'ulwazi_library', 'inbox'], true)) {
        $score += 200;
    }
    $id = (string)($item['id'] ?? '');
    if (strpos($id, 'vault:') === 0 || strpos($id, 'zdoc:') === 0 || strpos($id, 'znote:') === 0 || strpos($id, 'oknote:') === 0 || strpos($id, 'gnproj:') === 0 || strpos($id, 'wkwrite:') === 0) {
        $score += 180;
    }
    if (!empty($item['snippet'])) {
        $score += 20;
    }
    if (!empty($item['exists'])) {
        $score += 50;
    }
    $score += max(0, 100 - min(100, (int)floor(strlen((string)($item['path'] ?? '')) / 4)));
    return $score;
}
}

/**
 * Load unified items from NoTak, Zwanane, Okum, and gnresearch:
 *   1. Normalize every course into one canonical taxonomy (`course`, `course_key`, `course_code`).
 *   2. Deduplicate identical binary/text items across & within systems while preserving provenance (`sources`, `bridged_both`).
 */
if (!function_exists('loadUnifiedLibrary')) {
function loadUnifiedLibrary(): array {
    $rawAll = array_merge(loadZwananeItems(), loadNotakItems(), loadOkumItems(), loadGnresearchItems(), loadWakinaWriteItems(), loadMBoardItems());
    $groups = [];

    foreach ($rawAll as $item) {
        $cInfo = resolveCanonicalCourse(
            (string)($item['raw_course'] ?? $item['course'] ?? 'General'),
            (string)($item['title'] ?? ''),
            (string)($item['file_name'] ?? '')
        );
        $item['course'] = $cInfo['course'];
        $item['course_key'] = $cInfo['course_key'];
        $item['course_code'] = $cInfo['course_code'];
        $item['_score'] = scoreUnifiedCanonicalItem($item);

        $dKey = (string)($item['dedup_key'] ?? ('id:' . ($item['id'] ?? uniqid())));
        $groups[$dKey][] = $item;
    }

    $unified = [];
    foreach ($groups as $grp) {
        usort($grp, fn($a, $b) => ($b['_score'] <=> $a['_score']) ?: (($b['updated_at'] ?? 0) <=> ($a['updated_at'] ?? 0)));
        $winner = $grp[0];
        unset($winner['_score']);

        $sources = [];
        $alsoIn = [];
        $maxUpdated = (int)($winner['updated_at'] ?? 0);

        foreach ($grp as $idx => $cand) {
            $src = (string)($cand['source'] ?? 'notak');
            $sources[$src] = true;
            $maxUpdated = max($maxUpdated, (int)($cand['updated_at'] ?? 0));
            if ($idx > 0) {
                $alsoIn[] = [
                    'id'         => $cand['id'],
                    'source'     => $src,
                    'raw_course' => $cand['raw_course'] ?? $cand['course'],
                ];
            }
        }

        $sourceList = array_keys($sources);
        $winner['sources'] = $sourceList;
        $winner['bridged_both'] = count($sourceList) > 1;
        $winner['duplicate_copies_collapsed'] = count($grp) - 1;
        if (!empty($alsoIn)) {
            $winner['also_in'] = $alsoIn;
        }
        $winner['updated_at'] = $maxUpdated;

        // If present in multiple sources, expose clear combined badge label in UI while keeping primary source
        if ($winner['bridged_both']) {
            $prettySrc = [
                'notak'        => 'NoTak',
                'zwanane'      => 'Zwanane',
                'okum'         => 'Okum',
                'gnresearch'   => 'gnresearch',
                'wakina_write' => 'Wakina Write',
                'mboard'       => 'mBoard Notes',
            ];
            $labels = array_map(fn($s) => $prettySrc[$s] ?? ucfirst($s), $sourceList);
            $winner['source_label'] = implode(' + ', $labels);
        }

        $unified[] = $winner;
    }

    usort($unified, fn($a, $b) => ($b['updated_at'] <=> $a['updated_at']));
    return $unified;
}
}

/**
 * Resolve any item ID (`vault:12`, `vpath:...`, `zdoc:...`, `znote:...`, `zlec:...`, `zfocus:...`, `ztask:...`)
 * or legacy `(source, id)` into either a physical file descriptor or virtual markdown descriptor.
 */
if (!function_exists('resolveUnifiedItem')) {
function resolveUnifiedItem(string $id, string $fallbackSource = ''): ?array {
    if (strpos($id, ':') === false) {
        $id = ($fallbackSource === 'zwanane' ? 'zdoc:' : 'vault:') . $id;
    }

    [$prefix, $rawId] = explode(':', $id, 2);

    if ($prefix === 'vault') {
        $vDb = getVaultDb();
        if (!$vDb) return null;
        $stmt = $vDb->prepare("SELECT path, course, category FROM files WHERE id = ? AND deleted_at IS NULL");
        $stmt->execute([$rawId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row && !empty($row['path']) && is_file($row['path'])) {
            $p = $row['path'];
            $title = cleanDisplayTitle(pathinfo($p, PATHINFO_FILENAME));
            $cInfo = resolveCanonicalCourse((string)($row['course'] ?: 'General'), $title, basename($p));
            return [
                'type'      => 'file',
                'path'      => $p,
                'file_name' => basename($p),
                'title'     => $title,
                'extension' => strtolower(pathinfo($p, PATHINFO_EXTENSION)),
                'course'    => $cInfo['course'],
                'source'    => 'NoTak Vault'
            ];
        }
        return null;
    }

    if ($prefix === 'vpath') {
        $p = base64_decode($rawId, true);
        if (!$p) return null;
        $real = realpath($p);
        if ($real && strpos($real, VAULT_DIR) === 0 && is_file($real)) {
            $title = cleanDisplayTitle(pathinfo($real, PATHINFO_FILENAME));
            $cInfo = resolveCanonicalCourse(basename(dirname(dirname($real))), $title, basename($real));
            return [
                'type'      => 'file',
                'path'      => $real,
                'file_name' => basename($real),
                'title'     => $title,
                'extension' => strtolower(pathinfo($real, PATHINFO_EXTENSION)),
                'course'    => $cInfo['course'],
                'source'    => 'NoTak Vault'
            ];
        }
        return null;
    }

    if ($prefix === 'zdoc') {
        $zDb = getZwananeDb();
        if (!$zDb) return null;
        $stmt = $zDb->prepare("SELECT title, file_name, mime_type, file_hash, course_code FROM documents WHERE id = ?");
        $stmt->execute([$rawId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $fileName = $row['file_name'] ?: ($row['title'] . '.pdf');
        $physPath = resolveZwananeDocPath($row['file_hash'] ?? '', $fileName);
        if (!$physPath || !is_file($physPath)) return null;
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION)) ?: 'pdf';
        $title = $row['title'] ?: pathinfo($fileName, PATHINFO_FILENAME);
        $cInfo = resolveCanonicalCourse((string)($row['course_code'] ?: 'GENERAL'), $title, $fileName);
        return [
            'type'      => 'file',
            'path'      => $physPath,
            'file_name' => $fileName,
            'mime_type' => $row['mime_type'] ?? '',
            'title'     => $title,
            'extension' => $ext,
            'course'    => $cInfo['course'],
            'source'    => 'Zwanane Ulwazi'
        ];
    }

    if ($prefix === 'znote') {
        $zDb = getZwananeDb();
        if (!$zDb) return null;
        $stmt = $zDb->prepare("SELECT title, content, course_code, topic, lecturer, tags, updated_at FROM notes WHERE id = ?");
        $stmt->execute([$rawId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $title = $row['title'] ?: 'Zwanane Note';
        $cInfo = resolveCanonicalCourse((string)($row['course_code'] ?: 'GENERAL'), $title, '');
        $metaHeader = [];
        $metaHeader[] = "**Course:** `{$cInfo['course']}`";
        if (!empty($row['topic']))    $metaHeader[] = "**Topic:** {$row['topic']}";
        if (!empty($row['lecturer'])) $metaHeader[] = "**Lecturer:** {$row['lecturer']}";
        $headerMd = implode(' • ', $metaHeader) . "\n\n---\n\n";
        return [
            'type'      => 'virtual_md',
            'file_name' => $title . '.md',
            'title'     => $title,
            'extension' => 'md',
            'course'    => $cInfo['course'],
            'source'    => 'Zwanane Notes',
            'content'   => "# " . $title . "\n\n" . $headerMd . ($row['content'] ?? '')
        ];
    }

    if ($prefix === 'zlec') {
        $zDb = getZwananeDb();
        if (!$zDb) return null;
        $stmt = $zDb->prepare("SELECT course_code, topic, description, venue, lecturer_name, lecture_date FROM lecture_logs WHERE id = ?");
        $stmt->execute([$rawId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $topic = $row['topic'] ?: 'Lecture Log';
        $cInfo = resolveCanonicalCourse((string)($row['course_code'] ?: 'GENERAL'), $topic, '');
        $md = "# Lecture: {$topic}\n\n";
        $meta = ["**Course:** `{$cInfo['course']}`"];
        if (!empty($row['lecturer_name'])) $meta[] = "**Lecturer:** {$row['lecturer_name']}";
        if (!empty($row['venue']))         $meta[] = "**Venue:** {$row['venue']}";
        $md .= implode(' • ', $meta) . "\n\n---\n\n" . ($row['description'] ?? '');
        return [
            'type'      => 'virtual_md',
            'file_name' => $topic . '.md',
            'title'     => 'Lecture: ' . $topic,
            'extension' => 'md',
            'course'    => $cInfo['course'],
            'source'    => 'Zwanane Lecture',
            'content'   => $md
        ];
    }

    if ($prefix === 'zfocus') {
        $zDb = getZwananeDb();
        if (!$zDb) return null;
        $stmt = $zDb->prepare("SELECT title, status, doc_content FROM focus_tasks WHERE id = ?");
        $stmt->execute([$rawId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $title = $row['title'] ?: 'Focus Document';
        return [
            'type'      => 'virtual_md',
            'file_name' => $title . '.md',
            'title'     => $title,
            'extension' => 'md',
            'course'    => 'Focus Workspace',
            'source'    => 'Zwanane Focus',
            'content'   => (string)($row['doc_content'] ?? '')
        ];
    }

    if ($prefix === 'ztask') {
        $zDb = getZwananeDb();
        if (!$zDb) return null;
        $stmt = $zDb->prepare("SELECT title, priority, doc_content FROM tasks WHERE id = ?");
        $stmt->execute([$rawId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $title = $row['title'] ?: 'Task Document';
        return [
            'type'      => 'virtual_md',
            'file_name' => $title . '.md',
            'title'     => $title,
            'extension' => 'md',
            'course'    => 'Zwanane Tasks',
            'source'    => 'Zwanane Task Doc',
            'content'   => (string)($row['doc_content'] ?? '')
        ];
    }

    if ($prefix === 'zqprint') {
        $md = renderQprintDossierMarkdown($rawId);
        if ($md === null) return null;
        $titles = [
            'summary'     => 'Qprint Business Summary & P&L Dossier',
            'ledger'      => 'Qprint Print Jobs Ledger (Full History)',
            'clients'     => 'Qprint Client CRM & Repeat Directory',
            'lost_demand' => 'Qprint Inquiries & Unavailable Demand Log',
        ];
        $title = $titles[$rawId] ?? 'Qprint Business Dossier';
        return [
            'type'      => 'virtual_md',
            'file_name' => $title . '.md',
            'title'     => $title,
            'extension' => 'md',
            'course'    => 'Qprint Business',
            'source'    => 'Zwanane Qprint',
            'content'   => $md,
        ];
    }

    if ($prefix === 'wkwrite') {
        $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '', $rawId);
        if ($safeId === '') return null;
        $mdPath = WAKINA_WRITE_DIR . '/' . $safeId . '.md';
        $idxPath = WAKINA_WRITE_DIR . '/index.json';
        $meta = null;
        if (is_file($idxPath)) {
            $dec = @json_decode((string)@file_get_contents($idxPath), true);
            if (is_array($dec) && isset($dec['notes'][$safeId])) {
                $meta = $dec['notes'][$safeId];
            }
        }
        if (!is_file($mdPath) && !$meta) return null;
        $rawContent = is_file($mdPath) ? (string)@file_get_contents($mdPath) : '';
        // Strip YAML frontmatter for clean reading view
        $body = preg_replace('/\A---\R[\s\S]*?\R---\R*/', '', $rawContent);
        $title = trim((string)($meta['title'] ?? $safeId)) ?: 'Wakina Write Note';
        $folder = trim((string)($meta['folder'] ?? 'Inbox')) ?: 'Inbox';
        $rawCourse = (strtolower($folder) === 'inbox') ? 'Wakina Write' : $folder;
        $cInfo = resolveCanonicalCourse($rawCourse, $title, '');
        $updated = (string)($meta['updated_at'] ?? '');
        $headerMd = "**Source:** `Wakina Write (Pi-First)` • **Folder:** {$folder}" . ($updated ? " • **Updated:** `{$updated}`" : "") . "\n\n---\n\n";
        return [
            'type'      => 'virtual_md',
            'file_name' => $title . '.md',
            'title'     => $title,
            'extension' => 'md',
            'course'    => $cInfo['course'],
            'source'    => 'Wakina Write',
            'content'   => "# " . $title . "\n\n" . $headerMd . $body,
        ];
    }

    if ($prefix === 'mboard') {
        $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '', $rawId);
        if ($safeId === '') return null;
        $mdPath = MBOARD_READS_DIR . '/' . $safeId . '.md';
        $idxPath = MBOARD_READS_DIR . '/index.json';
        $meta = null;
        if (is_file($idxPath)) {
            $dec = @json_decode((string)@file_get_contents($idxPath), true);
            if (is_array($dec) && isset($dec['notes'][$safeId])) {
                $meta = $dec['notes'][$safeId];
            }
        }
        if (!is_file($mdPath) && !$meta) return null;
        $body = is_file($mdPath) ? (string)@file_get_contents($mdPath) : '';
        $title = trim((string)($meta['title'] ?? $safeId)) ?: 'mBoard Transcript';
        $courseTag = trim((string)($meta['course_tag'] ?? ''));
        $rawCourse = $courseTag !== '' ? $courseTag : 'mBoard Notes';
        $cInfo = resolveCanonicalCourse($rawCourse, $title, '');
        $updated = (string)($meta['updated_at'] ?? '');
        $boardLink = (string)($meta['board_url'] ?? ('/mboard/#board=' . rawurlencode($safeId)));
        $headerMd = "**Source:** `mBoard Notes (assRead Verified)` • [Open Visual Board]({$boardLink})" . ($updated ? " • **Approved:** `{$updated}`" : "") . "\n\n---\n\n";
        return [
            'type'      => 'virtual_md',
            'file_name' => $title . '.md',
            'title'     => $title,
            'extension' => 'md',
            'course'    => $cInfo['course'],
            'source'    => 'mBoard Notes',
            'content'   => "# " . $title . "\n\n" . $headerMd . $body,
        ];
    }

    if ($prefix === 'oknote') {
        $oDb = getOkumDb();
        if (!$oDb) return null;
        $stmt = $oDb->prepare("SELECT title, category, content, updated_at FROM notes WHERE id = ?");
        $stmt->execute([$rawId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return null;
        $title = $row['title'] ?: 'Okum Note';
        $cInfo = resolveCanonicalCourse('Okum Notes', $title, '');
        $cat = trim((string)($row['category'] ?: 'General'));
        $headerMd = "**Source:** `Okum Notes` • **Category:** {$cat}\n\n---\n\n";
        return [
            'type'      => 'virtual_md',
            'file_name' => $title . '.md',
            'title'     => $title,
            'extension' => 'md',
            'course'    => $cInfo['course'],
            'source'    => 'Okum Notes',
            'content'   => "# " . $title . "\n\n" . $headerMd . ($row['content'] ?? '')
        ];
    }

    if ($prefix === 'gnproj') {
        $folder = base64_decode($rawId, true);
        if (!$folder || basename($folder) !== $folder || isGnresearchIgnoredDir($folder)) return null;
        $rootReal = realpath(GNRESEARCH_DIR);
        $dirReal = realpath(GNRESEARCH_DIR . '/' . $folder);
        if (!$rootReal || !$dirReal || strpos($dirReal, $rootReal . '/') !== 0 || !is_dir($dirReal)) {
            return null;
        }
        $manifestPath = $dirReal . '/.gnresearch.json';
        $manifest = null;
        if (is_file($manifestPath) && is_readable($manifestPath)) {
            $dec = @json_decode((string)@file_get_contents($manifestPath), true);
            if (is_array($dec)) $manifest = $dec;
        }
        $projName = trim((string)($manifest['name'] ?? '')) ?: ucwords(str_replace(['_', '-'], ' ', $folder));
        $catName = trim((string)($manifest['category'] ?? '')) ?: 'Workspace';
        $content = renderGnresearchProjectMarkdown($folder, $dirReal, $manifest);
        return [
            'type'      => 'virtual_md',
            'file_name' => $projName . ' (Live Dossier).md',
            'title'     => $projName,
            'extension' => 'md',
            'course'    => 'gnresearch • ' . $catName,
            'source'    => 'gnresearch Project',
            'content'   => $content,
        ];
    }

    if ($prefix === 'gnfile') {
        $relPath = base64_decode($rawId, true);
        if (!$relPath || strpos($relPath, '..') !== false) return null;
        $rootReal = realpath(GNRESEARCH_DIR);
        $fileReal = realpath(GNRESEARCH_DIR . '/' . ltrim($relPath, '/'));
        if (!$rootReal || !$fileReal || strpos($fileReal, $rootReal . '/') !== 0 || !is_file($fileReal)) {
            return null;
        }
        $base = basename($fileReal);
        if (isGnresearchSensitiveFile($base)) return null;
        $parts = explode('/', ltrim(substr($fileReal, strlen($rootReal) + 1), '/'));
        $folder = $parts[0] ?? '';
        $catName = 'Workspace';
        if ($folder !== '' && is_file($rootReal . '/' . $folder . '/.gnresearch.json')) {
            $mf = @json_decode((string)@file_get_contents($rootReal . '/' . $folder . '/.gnresearch.json'), true);
            if (is_array($mf) && !empty($mf['category'])) {
                $catName = trim((string)$mf['category']);
            }
        }
        return [
            'type'      => 'file',
            'path'      => $fileReal,
            'file_name' => $base,
            'title'     => cleanDisplayTitle(pathinfo($base, PATHINFO_FILENAME)),
            'extension' => strtolower(pathinfo($base, PATHINFO_EXTENSION)),
            'course'    => 'gnresearch • ' . $catName,
            'source'    => 'gnresearch Doc',
        ];
    }

    return null;
}
}

/**
 * Strictly READ-ONLY Timio 48-hour timeline snapshot sourced from Zwanane's `timio_blocks` table.
 * Powers the standard non-intrusive Timio mirror across Gateway, iLearn, Okum, and Master Pi Hub.
 */
if (!function_exists('getTimioTimelineSnapshot')) {
function getTimioTimelineSnapshot(int $horizonHours = 48): array {
    $horizonHours = max(1, min(48, $horizonHours));
    $nowMs = (int)round(microtime(true) * 1000);
    $todayStartMs = strtotime('today 00:00:00') * 1000;
    $capMs = $nowMs + ($horizonHours * 3600 * 1000);

    $catMeta = [
        'study'  => ['label' => 'Study',         'color' => '#8B5CF6'],
        'coding' => ['label' => 'Build / Code',  'color' => '#0EA5E9'],
        'class'  => ['label' => 'Lecture',       'color' => '#818CF8'],
        'focus'  => ['label' => 'Deep Focus',    'color' => '#F59E0B'],
        'errand' => ['label' => 'Errand / Task', 'color' => '#10B981'],
        'rest'   => ['label' => 'Rest / Reset',  'color' => '#F472B6'],
    ];

    $emptyPayload = [
        'ok'             => true,
        'source'         => 'zwanane_timio',
        'horizon_hours'  => $horizonHours,
        'server_time_ms' => $nowMs,
        'active'         => null,
        'next'           => null,
        'upcoming_count' => 0,
        'is_empty'       => true,
        'is_running_low' => false,
        'blocks'         => [],
    ];

    $pdo = getZwananeDb();
    if (!$pdo) {
        return $emptyPayload;
    }

    try {
        $hasTable = (bool)$pdo->query(
            "SELECT 1 FROM sqlite_master WHERE type='table' AND name='timio_blocks' LIMIT 1"
        )->fetchColumn();
        if (!$hasTable) {
            return $emptyPayload;
        }

        $stmt = $pdo->prepare("
            SELECT id, title, category, notes, start_time, end_time, status, created_at, updated_at
            FROM timio_blocks
            WHERE is_deleted = 0
              AND end_time >= :day_start
              AND start_time <= :cap_ms
            ORDER BY start_time ASC
            LIMIT 200
        ");
        $stmt->execute([
            ':day_start' => $todayStartMs,
            ':cap_ms'    => $capMs,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $blocks = [];
        $active = null;
        $next = null;
        $upcomingCount = 0;

        foreach ($rows as $row) {
            $catId = strtolower(trim((string)($row['category'] ?? 'study')));
            $meta = $catMeta[$catId] ?? $catMeta['study'];
            $startMs = (int)($row['start_time'] ?? 0);
            $endMs = (int)($row['end_time'] ?? 0);
            $status = trim((string)($row['status'] ?? 'scheduled'));
            $isScheduled = ($status === 'scheduled');

            $isActive = $isScheduled && $nowMs >= $startMs && $nowMs < $endMs;
            $isUpcoming = $isScheduled && $startMs > $nowMs;
            if ($isActive || $isUpcoming) {
                $upcomingCount++;
            }

            $totalMs = max(1, $endMs - $startMs);
            $progress = max(0.0, min(1.0, ($nowMs - $startMs) / $totalMs));
            $remainingMin = max(0, (int)ceil(($endMs - $nowMs) / 60000));
            $durationMin = max(1, (int)round($totalMs / 60000));

            $entry = [
                'id'             => (string)$row['id'],
                'title'          => (string)($row['title'] ?? 'Focus Block'),
                'category'       => $catId,
                'category_label' => $meta['label'],
                'color'          => $meta['color'],
                'notes'          => (string)($row['notes'] ?? ''),
                'start_time'     => $startMs,
                'end_time'       => $endMs,
                'status'         => $status,
                'is_active'      => $isActive,
                'is_upcoming'    => $isUpcoming,
                'progress'       => round($progress, 4),
                'remaining_min'  => $remainingMin,
                'duration_min'   => $durationMin,
                'updated_at'     => (int)($row['updated_at'] ?? $nowMs),
            ];
            $blocks[] = $entry;

            if ($isActive && $active === null) {
                $active = $entry;
            } elseif ($isUpcoming && $next === null) {
                $next = $entry;
            }
        }

        return [
            'ok'             => true,
            'source'         => 'zwanane_timio',
            'horizon_hours'  => $horizonHours,
            'server_time_ms' => $nowMs,
            'active'         => $active,
            'next'           => $next,
            'upcoming_count' => $upcomingCount,
            'is_empty'       => ($upcomingCount === 0),
            'is_running_low' => ($upcomingCount > 0 && $upcomingCount <= 1),
            'blocks'         => $blocks,
        ];
    } catch (Exception $e) {
        return $emptyPayload;
    }
}
}

/**
 * Strictly READ-ONLY Qprint business telemetry snapshot sourced from Zwanane's SQLite DB.
 * Standard rate: $1 = R15; services: B&W R2, Colour R5, Typing+Print R5, CV R15, Photo R5, Project Custom.
 */
if (!function_exists('getQprintBusinessSnapshot')) {
function getQprintBusinessSnapshot(float $exchangeRate = 15.0): array {
    $rate = $exchangeRate > 0 ? $exchangeRate : 15.0;
    $serviceLabels = [
        0 => 'Black & White Print',
        1 => 'Colour Print',
        2 => 'Typing + Print',
        3 => 'CV Creation',
        4 => 'Photo / Copy',
        5 => 'Project / Custom',
    ];
    $statusLabels = [
        0 => 'Inquiry / Quote',
        1 => 'Printing',
        2 => 'Ready for Collection',
        3 => 'Completed',
        4 => 'Unavailable / Lost',
    ];
    $resourceLabels = [
        0 => 'Black Ink Bottle (500ml)',
        1 => 'Colour Ink Bottle (500ml)',
        2 => 'Paper Ream (500 sheets)',
        3 => 'Other Supply',
        4 => 'Red Ink Bottle (500ml)',
        5 => 'Blue Ink Bottle (500ml)',
        6 => 'Yellow Ink Bottle (500ml)',
    ];

    $empty = [
        'ok'                => true,
        'source'            => 'zwanane_qprint',
        'exchange_rate_zar' => $rate,
        'generated_at'      => date('c'),
        'latest_updated_at' => 0,
        'summary'           => [
            'total_jobs'          => 0,
            'fulfilled_jobs'      => 0,
            'inquiries_count'     => 0,
            'unavailable_count'   => 0,
            'total_clients'       => 0,
            'repeat_clients'      => 0,
            'total_copies'        => 0,
            'gross_billed_zar'    => 0.0,
            'gross_billed_usd'    => 0.0,
            'cash_collected_zar'  => 0.0,
            'unpaid_debt_zar'     => 0.0,
            'supply_spend_zar'    => 0.0,
            'withdrawals_zar'     => 0.0,
            'net_cash_profit_zar' => 0.0,
            'lost_demand_zar'     => 0.0,
        ],
        'service_breakdown' => [],
        'lost_reasons'      => [],
        'clients'           => [],
        'jobs'              => [],
        'resources'         => [],
        'withdrawals'       => [],
    ];

    $pdo = getZwananeDb();
    if (!$pdo) return $empty;

    try {
        $hasJobs = (bool)$pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='print_jobs' LIMIT 1")->fetchColumn();
        if (!$hasJobs) return $empty;

        $jobRows = $pdo->query("SELECT * FROM print_jobs WHERE is_deleted = 0 ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $resRows = $pdo->query("SELECT * FROM print_resources WHERE is_deleted = 0 ORDER BY purchased_at DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $wdRows  = $pdo->query("SELECT * FROM print_withdrawals WHERE is_deleted = 0 ORDER BY withdrawn_at DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $latestTs = 0;
        $gross = 0.0;
        $collected = 0.0;
        $unpaid = 0.0;
        $lostVal = 0.0;
        $copies = 0;
        $fulfilled = 0;
        $inquiries = 0;
        $unavailable = 0;

        $serviceMap = [];
        $clientMap = [];
        $lostMap = [];
        $jobsOut = [];

        foreach ($jobRows as $r) {
            $st = (int)($r['status'] ?? 0);
            $sv = (int)($r['service_type'] ?? 0);
            $qty = (int)($r['quantity'] ?? 1);
            $total = (float)($r['total_price'] ?? 0);
            $paid = (float)($r['amount_paid'] ?? 0);
            $bal = max(0.0, $total - $paid);
            $uMs = max((int)($r['updated_at'] ?? 0), (int)($r['created_at'] ?? 0));
            $uSec = $uMs > 2000000000 ? (int)floor($uMs / 1000) : $uMs;
            if ($uSec > $latestTs) $latestTs = $uSec;

            $cMs = (int)($r['created_at'] ?? 0);
            $cSec = $cMs > 2000000000 ? (int)floor($cMs / 1000) : $cMs;
            $clientName = trim((string)($r['client_name'] ?? 'Walk-in Client')) ?: 'Walk-in Client';
            $clientKey = strtolower($clientName);

            $jobsOut[] = [
                'id'                => (string)$r['id'],
                'client_name'       => $clientName,
                'client_phone'      => (string)($r['client_phone'] ?? ''),
                'service_type'      => $serviceLabels[$sv] ?? 'Black & White Print',
                'quantity'          => $qty,
                'price_per_unit'    => (float)($r['price_per_unit'] ?? 0),
                'total_price_zar'   => $total,
                'total_price_usd'   => round($total / $rate, 2),
                'amount_paid_zar'   => $paid,
                'balance_zar'       => $bal,
                'status'            => $statusLabels[$st] ?? 'Completed',
                'notes'             => (string)($r['notes'] ?? ''),
                'lost_reason'       => (string)($r['lost_reason'] ?? ''),
                'doc_source'        => (string)($r['doc_source'] ?? 'phone'),
                'original_returned' => isset($r['original_returned']) ? ((int)$r['original_returned'] === 1) : true,
                'created_at'        => $cSec > 0 ? date('Y-m-d H:i', $cSec) : '',
            ];

            if ($st === 4) {
                $unavailable++;
                $lostVal += $total;
                $reason = trim((string)($r['lost_reason'] ?? '')) ?: 'Service Unavailable';
                if (!isset($lostMap[$reason])) $lostMap[$reason] = ['reason' => $reason, 'count' => 0, 'zar' => 0.0];
                $lostMap[$reason]['count']++;
                $lostMap[$reason]['zar'] += $total;
                continue;
            }
            if ($st === 0) {
                $inquiries++;
                continue;
            }

            $fulfilled++;
            $gross += $total;
            $collected += $paid;
            $unpaid += $bal;
            $copies += $qty;

            $svName = $serviceLabels[$sv] ?? 'Other';
            if (!isset($serviceMap[$svName])) {
                $serviceMap[$svName] = ['service' => $svName, 'jobs' => 0, 'copies' => 0, 'revenue_zar' => 0.0];
            }
            $serviceMap[$svName]['jobs']++;
            $serviceMap[$svName]['copies'] += $qty;
            $serviceMap[$svName]['revenue_zar'] += $total;

            if (!isset($clientMap[$clientKey])) {
                $clientMap[$clientKey] = [
                    'name'        => $clientName,
                    'phone'       => (string)($r['client_phone'] ?? ''),
                    'visits'      => 0,
                    'copies'      => 0,
                    'spend_zar'   => 0.0,
                    'paid_zar'    => 0.0,
                    'balance_zar' => 0.0,
                ];
            }
            $clientMap[$clientKey]['visits']++;
            $clientMap[$clientKey]['copies'] += $qty;
            $clientMap[$clientKey]['spend_zar'] += $total;
            $clientMap[$clientKey]['paid_zar'] += $paid;
            $clientMap[$clientKey]['balance_zar'] += $bal;
        }

        $supplySpend = 0.0;
        $resourcesOut = [];
        foreach ($resRows as $rr) {
            $cost = (float)($rr['total_cost'] ?? 0);
            $supplySpend += $cost;
            $rt = (int)($rr['resource_type'] ?? 0);
            $pMs = (int)($rr['purchased_at'] ?? 0);
            $pSec = $pMs > 2000000000 ? (int)floor($pMs / 1000) : $pMs;
            $resourcesOut[] = [
                'type'         => $resourceLabels[$rt] ?? 'Supply',
                'quantity'     => (int)($rr['quantity'] ?? 1),
                'unit_cost'    => (float)($rr['unit_cost'] ?? 0),
                'total_cost'   => $cost,
                'purchased_at' => $pSec > 0 ? date('Y-m-d', $pSec) : '',
            ];
        }

        $withdrawalsTotal = 0.0;
        $wdOut = [];
        foreach ($wdRows as $wr) {
            $amt = (float)($wr['amount'] ?? 0);
            $withdrawalsTotal += $amt;
            $wMs = (int)($wr['withdrawn_at'] ?? 0);
            $wSec = $wMs > 2000000000 ? (int)floor($wMs / 1000) : $wMs;
            $wdOut[] = [
                'amount_zar'   => $amt,
                'reason'       => (string)($wr['reason'] ?? 'Withdrawal'),
                'withdrawn_at' => $wSec > 0 ? date('Y-m-d', $wSec) : '',
            ];
        }

        $clientsOut = array_values($clientMap);
        usort($clientsOut, fn($a, $b) => $b['spend_zar'] <=> $a['spend_zar']);
        $repeatClients = count(array_filter($clientsOut, fn($c) => $c['visits'] >= 2));

        $servicesOut = array_values($serviceMap);
        usort($servicesOut, fn($a, $b) => $b['revenue_zar'] <=> $a['revenue_zar']);

        $netCash = $collected - $supplySpend - $withdrawalsTotal;

        return [
            'ok'                => true,
            'source'            => 'zwanane_qprint',
            'exchange_rate_zar' => $rate,
            'generated_at'      => date('c'),
            'latest_updated_at' => $latestTs,
            'summary'           => [
                'total_jobs'          => count($jobRows),
                'fulfilled_jobs'      => $fulfilled,
                'inquiries_count'     => $inquiries,
                'unavailable_count'   => $unavailable,
                'total_clients'       => count($clientsOut),
                'repeat_clients'      => $repeatClients,
                'total_copies'        => $copies,
                'gross_billed_zar'    => round($gross, 2),
                'gross_billed_usd'    => round($gross / $rate, 2),
                'cash_collected_zar'  => round($collected, 2),
                'unpaid_debt_zar'     => round($unpaid, 2),
                'supply_spend_zar'    => round($supplySpend, 2),
                'withdrawals_zar'     => round($withdrawalsTotal, 2),
                'net_cash_profit_zar' => round($netCash, 2),
                'lost_demand_zar'     => round($lostVal, 2),
            ],
            'service_breakdown' => $servicesOut,
            'lost_reasons'      => array_values($lostMap),
            'clients'           => $clientsOut,
            'jobs'              => $jobsOut,
            'resources'         => $resourcesOut,
            'withdrawals'       => $wdOut,
        ];
    } catch (Exception $e) {
        return $empty;
    }
}
}

if (!function_exists('renderQprintDossierMarkdown')) {
function renderQprintDossierMarkdown(string $section): ?string {
    $snap = getQprintBusinessSnapshot();
    $s = $snap['summary'];
    $rate = $snap['exchange_rate_zar'];

    if ($section === 'summary') {
        $md = "# Qprint Business Summary & P&L Dossier\n\n";
        $md .= "**Source:** `Zwanane Qprint (Live Read-Only)` • **Rate:** `\$1 = R{$rate}` • **Updated:** `" . date('Y-m-d H:i') . "`\n\n---\n\n";
        $md .= "| Metric | ZAR | USD |\n| --- | ---: | ---: |\n";
        $md .= sprintf("| Gross Billed (%d jobs) | R%.2f | \$%.2f |\n", $s['fulfilled_jobs'], $s['gross_billed_zar'], $s['gross_billed_zar'] / $rate);
        $md .= sprintf("| Cash Collected | R%.2f | \$%.2f |\n", $s['cash_collected_zar'], $s['cash_collected_zar'] / $rate);
        $md .= sprintf("| Unpaid Client Balances | R%.2f | \$%.2f |\n", $s['unpaid_debt_zar'], $s['unpaid_debt_zar'] / $rate);
        $md .= sprintf("| Ink & Paper Supplies | R%.2f | \$%.2f |\n", $s['supply_spend_zar'], $s['supply_spend_zar'] / $rate);
        $md .= sprintf("| Owner Withdrawals | R%.2f | \$%.2f |\n", $s['withdrawals_zar'], $s['withdrawals_zar'] / $rate);
        $md .= sprintf("| **Net Cash Profit** | **R%.2f** | **\$%.2f** |\n\n", $s['net_cash_profit_zar'], $s['net_cash_profit_zar'] / $rate);
        $md .= "## Service Mix\n\n| Service | Jobs | Copies | Revenue |\n| --- | ---: | ---: | ---: |\n";
        foreach ($snap['service_breakdown'] as $sv) {
            $md .= sprintf("| %s | %d | %d | R%.2f |\n", $sv['service'], $sv['jobs'], $sv['copies'], $sv['revenue_zar']);
        }
        return $md;
    }

    if ($section === 'ledger') {
        $md = "# Qprint Print Jobs Ledger\n\n";
        $md .= "| Date | Client | Service | Qty | Total | Paid | Balance | Status | Description |\n";
        $md .= "| --- | --- | --- | ---: | ---: | ---: | ---: | --- | --- |\n";
        foreach ($snap['jobs'] as $j) {
            $desc = str_replace('|', '/', $j['notes'] ?: ($j['lost_reason'] ?: '-'));
            $md .= sprintf(
                "| %s | %s | %s | %d | R%.2f | R%.2f | R%.2f | %s | %s |\n",
                $j['created_at'], $j['client_name'], $j['service_type'], $j['quantity'],
                $j['total_price_zar'], $j['amount_paid_zar'], $j['balance_zar'], $j['status'], $desc
            );
        }
        return $md;
    }

    if ($section === 'clients') {
        $md = "# Qprint Client CRM & Repeat Directory\n\n";
        $md .= sprintf("**Total Clients:** %d • **Repeat Clients:** %d\n\n", $s['total_clients'], $s['repeat_clients']);
        $md .= "| Client | Visits | Copies | Total Spend | Paid | Balance |\n| --- | ---: | ---: | ---: | ---: | ---: |\n";
        foreach ($snap['clients'] as $c) {
            $md .= sprintf(
                "| %s | %d | %d | R%.2f | R%.2f | R%.2f |\n",
                $c['name'], $c['visits'], $c['copies'], $c['spend_zar'], $c['paid_zar'], $c['balance_zar']
            );
        }
        return $md;
    }

    if ($section === 'lost_demand') {
        $md = "# Qprint Inquiries & Unavailable Demand Log\n\n";
        $md .= sprintf("**Curious Inquiries:** %d • **Unavailable / Lost Jobs:** %d • **Lost Demand Value:** R%.2f (\$%.2f)\n\n", $s['inquiries_count'], $s['unavailable_count'], $s['lost_demand_zar'], $s['lost_demand_zar'] / $rate);
        if (!empty($snap['lost_reasons'])) {
            $md .= "## Outage Reasons\n\n| Reason | Missed Clients | Lost Revenue |\n| --- | ---: | ---: |\n";
            foreach ($snap['lost_reasons'] as $lr) {
                $md .= sprintf("| %s | %d | R%.2f |\n", $lr['reason'], $lr['count'], $lr['zar']);
            }
        }
        return $md;
    }

    return null;
}
}
