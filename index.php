<?php
declare(strict_types=1);
// Generic hosting-only health check. No application data, credentials or email.
@ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
$checks = [
    'php84' => PHP_VERSION_ID >= 80400 && PHP_VERSION_ID < 80500,
    'openssl' => extension_loaded('openssl'),
    'pdo_sqlite' => extension_loaded('pdo_sqlite'),
    'sqlite_transaction_reopen' => false,
    'file_lock' => false,
];
$dir = null;
$db = null;
$lock = null;
try {
    $candidate = dirname(__DIR__) . '/php84-probe-' . bin2hex(random_bytes(12));
    if (mkdir($candidate, 0700)) {
        $dir = $candidate;
        $db = new PDO('sqlite:' . $dir . '/probe.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $db->exec('CREATE TABLE probe (id INTEGER PRIMARY KEY, message TEXT UNIQUE)');
        $db->beginTransaction();
        $db->exec("INSERT INTO probe VALUES (1, 'synthetic')");
        $db->commit();
        $db = null;
        $db = new PDO('sqlite:' . $dir . '/probe.sqlite');
        $checks['sqlite_transaction_reopen'] = (int)$db->query('SELECT COUNT(*) FROM probe')->fetchColumn() === 1;
        $db = null;
        $lock = fopen($dir . '/probe.lock', 'x+');
        if (is_resource($lock)) {
            $checks['file_lock'] = flock($lock, LOCK_EX | LOCK_NB);
            flock($lock, LOCK_UN);
        }
    }
} catch (Throwable $e) {
    // Do not expose paths, exceptions, configuration or hosting details.
} finally {
    $db = null;
    if (is_resource($lock)) fclose($lock);
    if ($dir !== null) {
        foreach (['probe.sqlite', 'probe.sqlite-journal', 'probe.sqlite-wal', 'probe.sqlite-shm', 'probe.lock'] as $name) {
            if (is_file($dir . '/' . $name)) @unlink($dir . '/' . $name);
        }
        @rmdir($dir);
    }
}
$ok = !in_array(false, $checks, true);
http_response_code($ok ? 200 : 503);
echo json_encode(['ok' => $ok, 'php' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, 'checks' => $checks], JSON_UNESCAPED_SLASHES);
