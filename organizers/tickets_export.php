<?php
/* ============================================================
   UC-16: EXPORT TICKETS AS CSV
   Path: organizers/tickets_export.php
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'organizer') {
    http_response_code(403);
    exit("Access denied.");
}
$organizerID = (int)$_SESSION['user_id'];

$eventID = (int)($_GET['event'] ?? 0);
if (!$eventID) { exit("Missing event."); }

/* Verify ownership */
$stmt = $conn->prepare(
    "SELECT e.EventName FROM Events e
     JOIN EventOrganizers eo ON eo.EventID = e.EventID
     WHERE e.EventID = ? AND eo.OrganizerID = ?"
);
$stmt->bind_param('ii', $eventID, $organizerID);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$event) { exit("Event not found."); }

/* Fetch tickets */
$stmt = $conn->prepare(
    "SELECT t.TicketCode, tt.TicketName, tt.Price,
            p.FirstName, p.LastName, p.Email, p.ContactNumber,
            t.Quantity, t.TotalPrice, t.Status,
            t.IssuedAt, t.PaidAt, t.UsedAt
     FROM Tickets t
     JOIN TicketTypes tt ON tt.TicketTypeID = t.TicketTypeID
     JOIN Participants p ON p.ParticipantID = t.ParticipantID
     WHERE t.EventID = ?
     ORDER BY t.IssuedAt DESC"
);
$stmt->bind_param('i', $eventID);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* Output CSV */
$filename = 'tickets_' . preg_replace('/[^A-Za-z0-9]+/', '_',
    strtolower($event['EventName'])) . '_' . date('Ymd_His') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$out = fopen('php://output', 'w');

/* UTF-8 BOM for Excel */
fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

/* Header row */
fputcsv($out, [
    'Ticket Code', 'Ticket Type', 'Unit Price',
    'First Name', 'Last Name', 'Email', 'Contact',
    'Quantity', 'Total Price', 'Status',
    'Issued At', 'Paid At', 'Used At',
]);

/* Data rows */
foreach ($rows as $r) {
    fputcsv($out, [
        $r['TicketCode'],
        $r['TicketName'],
        number_format((float)$r['Price'], 2, '.', ''),
        $r['FirstName'],
        $r['LastName'],
        $r['Email'],
        $r['ContactNumber'],
        $r['Quantity'],
        number_format((float)$r['TotalPrice'], 2, '.', ''),
        $r['Status'],
        $r['IssuedAt'],
        $r['PaidAt'],
        $r['UsedAt'],
    ]);
}

fclose($out);
exit;