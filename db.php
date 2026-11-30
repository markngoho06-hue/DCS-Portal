<?php
/**
 * Database connection (PDO, MySQL).
 * Call db() anywhere to get the single shared PDO instance.
 */

$configFile = __DIR__ . '/../config/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Configuration missing: copy config/config.example.php to config/config.php and set your database credentials.');
}
require_once $configFile;

date_default_timezone_set(defined('APP_TIMEZONE') ? APP_TIMEZONE : 'Asia/Manila');

if (defined('APP_DEBUG') && APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

/**
 * Returns the shared PDO connection.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
        DB_HOST,
        defined('DB_PORT') ? DB_PORT : 3306,
        DB_NAME
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        // Keep MySQL timestamps in Philippine time (UTC+8)
        $pdo->exec("SET time_zone = '+08:00'");
    } catch (PDOException $ex) {
        error_log('DB connection failed: ' . $ex->getMessage());
        http_response_code(500);
        // Never echo credentials or the raw error in production
        exit(defined('APP_DEBUG') && APP_DEBUG
            ? 'Database connection failed: ' . htmlspecialchars($ex->getMessage())
            : 'Database connection failed. Please try again later.');
    }

    return $pdo;
}
