<?php
require_once __DIR__ . '/../includes/security.php';
date_default_timezone_set('Asia/Kolkata');

function vmsEnv(string $key, ?string $default = null): ?string {
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return $val;
    }
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return (string)$_ENV[$key];
    }
    return $default;
}

$host    = vmsEnv('MYSQLHOST') ?? vmsEnv('DB_HOST') ?? '127.0.0.1';
$port    = vmsEnv('MYSQLPORT') ?? vmsEnv('DB_PORT') ?? '3306';
$db      = vmsEnv('MYSQLDATABASE') ?? vmsEnv('DB_NAME') ?? 'vms_db';
$user    = vmsEnv('MYSQLUSER') ?? vmsEnv('DB_USER') ?? 'root';
$pass    = vmsEnv('MYSQLPASSWORD') ?? vmsEnv('DB_PASS') ?? '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;port=$port;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

if (getenv('MYSQLHOST') || getenv('DB_HOST')) {
    $caPath = '/etc/ssl/certs/ca-certificates.crt';
    if (is_file($caPath) && defined('PDO::MYSQL_ATTR_SSL_CA')) {
        $options[PDO::MYSQL_ATTR_SSL_CA] = $caPath;
    }
}

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
    $pdo->exec("SET time_zone = '+05:30'");
} catch (\PDOException $e) {
    error_log('Database connection failed: ' . $e->getMessage());
    http_response_code(500);
    die('Database connection unavailable.');
}
?>