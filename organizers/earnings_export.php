<?php
/* ============================================================
   UC-19: EXPORT EARNINGS AS CSV (FIXED)
   Path: organizers/earnings_export.php
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'organizer') {
    http_response_code(403);
    exit("Access denied.");
}
$organizerID = (int)$_SESSION['user_id'];

$from = $_GET['from'] ?? date('Y-m-d', strtotime('-90 days'));
$to   = $_GET['to']   ?? date('Y-m-d');

/* ---------- ASSIGN TO VARIABLES (fix for bind_param) ---------- */
$fromDT = $from . ' 00:00:00';
$toDT   = $to   . ' 23:59:59';

$stmt = $conn->prepare(
    "SELECT p.PaymentID, p.Amount, p.Method, p.ReferenceNo, p.Status, p.PaidAt,
            t.TicketCode, t.Quantity,
            tt.TicketName, tt.Price,
            e.EventName, e.EventDate,
            part.FirstName, part.LastName, part.Email
     FROM Payments p
     JOIN Tickets t ON t.TicketID = p.TicketID
     JOIN TicketTypes tt ON tt.TicketTypeID = t.TicketTypeID
     JOIN Events e ON e.EventID = t.EventID
     JOIN EventOrganizers eo ON eo.EventID = e.EventID
     JOIN Participants part ON part.ParticipantID = t.ParticipantID
     WHERE eo.OrganizerID = ?
       AND p.PaidAt BETWEEN ? AND ?
     ORDER BY p.PaidAt DESC"
);
$stmt->bind_param('iss', $organizerID, $fromDT, $toDT);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$filename = 'earnings_' . $from . '_to_' . $to . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');
fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));  /* UTF-8 BOM */

fputcsv($out, [
    'Payment ID', 'Date', 'Event', 'Event Date',
    'Ticket Type', 'Unit Price', 'Quantity', 'Total',
    'Participant', 'Email',
    'Method', 'Reference', 'Status',
]);

foreach ($rows as $r) {
    fputcsv($out, [
        $r['PaymentID'],
        $r['PaidAt'],
        $r['EventName'],
        $r['EventDate'],
        $r['TicketName'],
        number_format((float)$r['Price'], 2, '.', ''),
        $r['Quantity'],
        number_format((float)$r['Amount'], 2, '.', ''),
        $r['FirstName'] . ' ' . $r['LastName'],
        $r['Email'],
        $r['Method'],
        $r['ReferenceNo'],
        $r['Status'],
    ]);
}

fclose($out);
exit;