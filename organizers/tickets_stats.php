<?php
/* ============================================================
   TICKET STATS — AJAX JSON
   Path: organizers/tickets_stats.php?event=<id>
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'organizer') {
    echo json_encode(['ok' => false, 'error' => 'Auth required.']);
    exit;
}
$organizerID = (int)$_SESSION['user_id'];

$eventID = (int)($_GET['event'] ?? 0);
if (!$eventID) { echo json_encode(['ok' => false, 'error' => 'Missing event.']); exit; }

/* Verify ownership */
$stmt = $conn->prepare(
    "SELECT 1 FROM EventOrganizers WHERE EventID = ? AND OrganizerID = ?"
);
$stmt->bind_param('ii', $eventID, $organizerID);
$stmt->execute();
if (!$stmt->get_result()->fetch_assoc()) {
    $stmt->close();
    echo json_encode(['ok' => false, 'error' => 'Access denied.']);
    exit;
}
$stmt->close();

/* Summary */
$stmt = $conn->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN Status IN ('paid','used') THEN Quantity END), 0) AS Sold,
        COALESCE(SUM(CASE WHEN Status IN ('paid','used') THEN TotalPrice END), 0) AS Revenue,
        COALESCE(SUM(CASE WHEN Status = 'reserved' THEN 1 END), 0) AS Reserved,
        COALESCE(SUM(CASE WHEN Status = 'cancelled' THEN 1 END), 0) AS Cancelled
     FROM Tickets WHERE EventID = ?"
);
$stmt->bind_param('i', $eventID);
$stmt->execute();
$summary = $stmt->get_result()->fetch_assoc();
$stmt->close();

/* Per-type breakdown */
$stmt = $conn->prepare(
    "SELECT tt.TicketName, tt.Price, tt.QuantityTotal, tt.QuantitySold,
            COALESCE(SUM(CASE WHEN t.Status IN ('paid','used')
                              THEN t.TotalPrice END), 0) AS Revenue
     FROM TicketTypes tt
     LEFT JOIN Tickets t ON t.TicketTypeID = tt.TicketTypeID
     WHERE tt.EventID = ?
     GROUP BY tt.TicketTypeID
     ORDER BY tt.Price DESC"
);
$stmt->bind_param('i', $eventID);
$stmt->execute();
$types = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

echo json_encode([
    'ok'      => true,
    'summary' => $summary,
    'types'   => $types,
]);
?>