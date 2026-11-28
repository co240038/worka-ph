<?php
/**
 * WORKA PH — Database Connection
 * Uses MySQLi with prepared statements throughout the app.
 * The constants read DB_* environment variables with local defaults.
 */

define('DB_HOST', getenv('DB_HOST') !== false ? getenv('DB_HOST') : 'localhost');
define('DB_USER', getenv('DB_USER') !== false ? getenv('DB_USER') : 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
define('DB_NAME', getenv('DB_NAME') !== false ? getenv('DB_NAME') : 'worka_ph');
define('DB_PORT', (int) (getenv('DB_PORT') !== false ? getenv('DB_PORT') : 3306));

function get_db(): mysqli {
    static $conn = null;

    if ($conn === null) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);

        if ($conn->connect_error) {
            // In production, log this instead of echoing
            error_log('DB connection failed: ' . $conn->connect_error);
            die(json_encode(['error' => 'Database connection failed. Please try again later.']));
        }

        $conn->set_charset('utf8mb4');
    }

    return $conn;
}
