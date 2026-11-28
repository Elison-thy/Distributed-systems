<?php
/* ============================================================
   SHARED DATABASE CONNECTION
   Uses MySQLi (object-oriented)
   Include this file in any page that needs DB access:
       require_once __DIR__ . '/../config/db.php';
   ============================================================ */

// ---------- DATABASE CREDENTIALS ----------
$DB_HOST = 'localhost';
$DB_USER = 'root';       // change if needed
$DB_PASS = '';           // change if needed (XAMPP default = empty)
$DB_NAME = 'event';

// ---------- ENABLE STRICT ERROR MODE ----------
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// ---------- CONNECT ----------
try {
    $conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    die(
        "<div style='font-family:sans-serif;padding:40px;max-width:600px;margin:auto;'>" .
        "<h2 style='color:#dc2626;'>Database Connection Failed</h2>" .
        "<p style='color:#666;'>" . htmlspecialchars($e->getMessage()) . "</p>" .
        "<p style='color:#666;font-size:13px;margin-top:20px;'>" .
        "Check your credentials in <code>config/db.php</code>. " .
        "Make sure MariaDB/MySQL is running and the <code>event</code> database exists." .
        "</p></div>"
    );
}

// ---------- START SESSION (if not already started) ----------
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}