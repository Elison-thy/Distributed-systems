<?php
/* ============================================================
   WISHLIST COUNT — AJAX Endpoint
   Returns JSON: { ok: true, count: <int> }
   Path: participants/wishlist_count.php
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'participant') {
    echo json_encode(['ok' => false, 'count' => 0]);
    exit;
}
$participantID = (int)$_SESSION['user_id'];

try {
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS c FROM Wishlist WHERE ParticipantID = ?"
    );
    $stmt->bind_param('i', $participantID);
    $stmt->execute();
    $count = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();

    echo json_encode(['ok' => true, 'count' => $count]);

} catch (mysqli_sql_exception $e) {
    echo json_encode(['ok' => false, 'count' => 0]);
}