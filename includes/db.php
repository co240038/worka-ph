<?php
/**
 * WORKA PH — Database Connection
 * Uses MySQLi with prepared statements throughout the app.
 * Edit the constants below to match your local environment.
 */

define('DB_HOST', 'localhost');
define('DB_USER', 'root');       // change to your MySQL username
define('DB_PASS', '');           // change to your MySQL password
define('DB_NAME', 'worka_ph');

function get_db(): mysqli {
    static $conn = null;

    if ($conn === null) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

        if ($conn->connect_error) {
            // In production, log this instead of echoing
            error_log('DB connection failed: ' . $conn->connect_error);
            die(json_encode(['error' => 'Database connection failed. Please try again later.']));
        }

        $conn->set_charset('utf8mb4');
    }

    return $conn;
}
