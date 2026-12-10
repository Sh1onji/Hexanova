<?php
require_once __DIR__ . '/config.php';

/**
 * One shared PDO connection.
 * SECURITY: ATTR_EMULATE_PREPARES = false makes MySQL itself prepare every query, so user input is sent
 * separately from the SQL text and can never change the query (SQL-injection prevention).
 * RULE FOR THE TEAM: never concatenate variables into SQL. Always use ->prepare() + placeholders.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $ex) {
            error_log('DB connection failed: ' . $ex->getMessage());   // details go to the log, not the browser
            http_response_code(500);
            exit('Database connection failed. Check includes/config.php and that MySQL is running.');
        }
    }
    return $pdo;
}
