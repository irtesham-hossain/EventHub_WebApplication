<?php
/**
 * One PDO connection, reused for the whole request.
 * Prepared statements are used everywhere; emulation is off so the
 * database itself keeps data and SQL apart.
 */
require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->exec("SET time_zone = '" . (new DateTime())->format('P') . "'");
    } catch (PDOException $e) {
        http_response_code(500);
        echo '<div style="font-family:system-ui;max-width:600px;margin:80px auto;padding:28px;'
           . 'border-radius:24px;background:#fff;border:2px solid #0D0D0D">'
           . '<h2 style="margin:0 0 10px">Cannot reach the database</h2>'
           . '<p>Start MySQL in XAMPP and import <code>database/eventhub.sql</code> in phpMyAdmin.</p>'
           . '<p style="color:#6B7280;font-size:13px">' . htmlspecialchars($e->getMessage()) . '</p></div>';
        exit;
    }
    return $pdo;
}
