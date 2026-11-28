<?php
/* ============================================================
   PC-15: DOWNLOAD TICKET AS PDF
   Path: participants/download_ticket.php?id=<TicketID>
   Requires: dompdf/dompdf
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

/* ---------- AUTH ---------- */
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'participant') {
    http_response_code(403);
    exit("Access denied.");
}
$participantID = (int)$_SESSION['user_id'];

$ticketID = (int)($_GET['id'] ?? 0);
if (!$ticketID) {
    http_response_code(400);
    exit("Missing ticket ID.");
}

/* ---------- FETCH TICKET (verify ownership) ---------- */
$stmt = $conn->prepare(
    "SELECT t.TicketID, t.TicketCode, t.Quantity, t.TotalPrice,
            t.Status, t.IssuedAt, t.PaidAt,
            tt.TicketName, tt.Price,
            p.FirstName, p.LastName, p.Email, p.ContactNumber,
            e.EventID, e.EventName, e.EventDate, e.StartTime, e.EndTime, e.Location,
            o.OrganizerName, o.Email AS OrganizerEmail, o.ContactNumber AS OrganizerPhone
     FROM Tickets t
     JOIN TicketTypes tt ON tt.TicketTypeID = t.TicketTypeID
     JOIN Participants p ON p.ParticipantID = t.ParticipantID
     JOIN Events e ON e.EventID = t.EventID
     LEFT JOIN EventOrganizers eo ON eo.EventID = e.EventID
     LEFT JOIN Organizers o ON o.OrganizerID = eo.OrganizerID
     WHERE t.TicketID = ? AND t.ParticipantID = ?
     LIMIT 1"
);
$stmt->bind_param('ii', $ticketID, $participantID);
$stmt->execute();
$tk = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$tk) {
    http_response_code(404);
    exit("Ticket not found or access denied.");
}

/* ---------- BUILD QR PAYLOAD ---------- */
/* What the QR code will encode — can be verified at the venue */
$qrPayload = "EVENTHUB|TICKET|{$tk['TicketCode']}|EVENT:{$tk['EventID']}|TKT:{$tk['TicketID']}";

/* QR code via external API (no extra library needed) — 200x200 PNG */
$qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&data='
       . urlencode($qrPayload);

/* Fallback: if you're offline, use a placeholder SVG */
/* (Dompdf supports images via URL if isRemoteEnabled = true) */

/* ---------- FORMAT ---------- */
$statusColors = [
    'paid'      => ['#ecfdf5', '#059669'],
    'reserved'  => ['#fffbeb', '#d97706'],
    'used'      => ['#eef2ff', '#4f46e5'],
    'cancelled' => ['#fef2f2', '#b91c1c'],
];
[$stBg, $stFg] = $statusColors[$tk['Status']] ?? ['#f1f5f9', '#64748b'];

$issued = date('M d, Y · g:i A', strtotime($tk['IssuedAt']));
$paidAt = $tk['PaidAt'] ? date('M d, Y · g:i A', strtotime($tk['PaidAt'])) : '—';

/* ============================================================
   BUILD HTML
   ============================================================ */
ob_start();
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
    @page {
        size: A4 portrait;
        margin: 20mm 15mm 20mm 15mm;
    }

    * { box-sizing: border-box; }

    body {
        font-family: 'DejaVu Sans', Arial, sans-serif;
        color: #0f172a;
        font-size: 11px;
        line-height: 1.45;
        margin: 0;
    }

    /* ============ TICKET CARD ============ */
    .ticket {
        border: 2px solid #6366f1;
        border-radius: 12px;
        overflow: hidden;
        margin-bottom: 20px;
    }

    /* Header */
    .ticket-header {
        background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 55%, #ec4899 100%);
        color: #ffffff;
        padding: 18px 24px 16px;
        position: relative;
    }
    .brand {
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 2px;
        opacity: 0.95;
        margin-bottom: 8px;
    }
    .event-name {
        font-size: 22px;
        font-weight: 800;
        letter-spacing: -0.5px;
        margin: 0 0 8px 0;
        line-height: 1.2;
    }
    .event-meta {
        font-size: 10px;
        opacity: 0.95;
        line-height: 1.55;
    }

    /* Body split into 2 columns: info + QR */
    .ticket-body {
        display: table;
        width: 100%;
        border-collapse: collapse;
    }
    .ticket-info {
        display: table-cell;
        width: 70%;
        padding: 18px 22px;
        vertical-align: top;
        border-right: 1px dashed #cbd5e1;
    }
    .ticket-qr {
        display: table-cell;
        width: 30%;
        padding: 18px;
        text-align: center;
        vertical-align: middle;
        background: #fafbff;
    }

    /* Info grid */
    .info-row {
        display: table;
        width: 100%;
        margin-bottom: 10px;
    }
    .info-item {
        display: table-cell;
        width: 50%;
        vertical-align: top;
        padding-right: 12px;
    }
    .info-item.full { display: block; width: 100%; padding-right: 0; margin-bottom: 12px; }
    .info-label {
        font-size: 8.5px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 1px;
        color: #94a3b8;
        margin-bottom: 3px;
    }
    .info-value {
        font-size: 12px;
        font-weight: 700;
        color: #0f172a;
        line-height: 1.35;
        word-wrap: break-word;
    }
    .info-value.small { font-size: 10px; font-weight: 500; color: #475569; }
    .code {
        font-family: 'DejaVu Sans Mono', monospace;
        font-size: 16px;
        font-weight: 800;
        color: #6366f1;
        background: #eef2ff;
        padding: 6px 12px;
        border-radius: 6px;
        display: inline-block;
        letter-spacing: 1.5px;
    }

    /* QR block */
    .qr-img {
        width: 150px;
        height: 150px;
        border: 3px solid #e2e8f0;
        border-radius: 8px;
        background: #ffffff;
        padding: 4px;
    }
    .qr-hint {
        font-size: 8px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 1px;
        color: #94a3b8;
        margin-top: 8px;
    }

    /* Footer */
    .ticket-footer {
        background: #f8fafc;
        border-top: 2px dashed #cbd5e1;
        padding: 12px 22px;
        display: table;
        width: 100%;
    }
    .footer-cell {
        display: table-cell;
        vertical-align: middle;
    }
    .footer-cell.right { text-align: right; }

    .status-badge {
        display: inline-block;
        background: <?= $stBg ?>;
        color: <?= $stFg ?>;
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 9px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .footer-note {
        font-size: 8.5px;
        color: #94a3b8;
        line-height: 1.5;
    }

    /* ============ INSTRUCTIONS ============ */
    .instructions {
        margin-top: 14px;
        padding: 14px 18px;
        background: #fffbeb;
        border-left: 4px solid #f59e0b;
        border-radius: 6px;
    }
    .instructions h3 {
        font-size: 11px;
        font-weight: 800;
        color: #92400e;
        margin: 0 0 8px 0;
        text-transform: uppercase;
        letter-spacing: 1px;
    }
    .instructions ol {
        margin: 0;
        padding-left: 18px;
        font-size: 10px;
        color: #78350f;
        line-height: 1.7;
    }

    /* ============ ORGANIZER BLOCK ============ */
    .organizer {
        margin-top: 14px;
        padding: 12px 16px;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        background: #f8fafc;
    }
    .organizer h4 {
        font-size: 9px;
        text-transform: uppercase;
        letter-spacing: 1px;
        color: #94a3b8;
        font-weight: 800;
        margin: 0 0 6px 0;
    }
    .organizer p {
        margin: 0 0 2px 0;
        font-size: 10.5px;
        color: #334155;
    }
    .organizer strong { color: #0f172a; }

    /* ============ FOOTER ============ */
    .pdf-footer {
        margin-top: 24px;
        padding-top: 10px;
        border-top: 1px solid #e2e8f0;
        text-align: center;
        font-size: 8.5px;
        color: #94a3b8;
    }
</style>
</head>
<body>

<!-- ============ TICKET CARD ============ -->
<div class="ticket">
    <div class="ticket-header">
        <div class="brand">🎟️ EventHub · Admission Ticket</div>
        <div class="event-name"><?= htmlspecialchars($tk['EventName']) ?></div>
        <div class="event-meta">
            📅 <?= date('l, F d, Y', strtotime($tk['EventDate'])) ?><br>
            🕐 <?= date('g:i A', strtotime($tk['StartTime'])) ?> –
                <?= date('g:i A', strtotime($tk['EndTime'])) ?><br>
            📍 <?= htmlspecialchars($tk['Location']) ?>
        </div>
    </div>

    <div class="ticket-body">
        <div class="ticket-info">
            <div class="info-item full">
                <div class="info-label">Ticket Code</div>
                <div class="code"><?= htmlspecialchars($tk['TicketCode']) ?></div>
            </div>

            <div class="info-row">
                <div class="info-item">
                    <div class="info-label">Attendee</div>
                    <div class="info-value">
                        <?= htmlspecialchars($tk['FirstName'] . ' ' . $tk['LastName']) ?>
                    </div>
                </div>
                <div class="info-item">
                    <div class="info-label">Ticket Type</div>
                    <div class="info-value"><?= htmlspecialchars($tk['TicketName']) ?></div>
                </div>
            </div>

            <div class="info-row">
                <div class="info-item">
                    <div class="info-label">Quantity</div>
                    <div class="info-value">× <?= (int)$tk['Quantity'] ?></div>
                </div>
                <div class="info-item">
                    <div class="info-label">Total Paid</div>
                    <div class="info-value" style="color:#059669;">
                        ₱<?= number_format((float)$tk['TotalPrice'], 2) ?>
                    </div>
                </div>
            </div>

            <?php if ($tk['Email']): ?>
                <div class="info-item full">
                    <div class="info-label">Email</div>
                    <div class="info-value small"><?= htmlspecialchars($tk['Email']) ?></div>
                </div>
            <?php endif; ?>
        </div>

        <div class="ticket-qr">
            <img class="qr-img"
                 src="<?= htmlspecialchars($qrUrl) ?>"
                 alt="QR Code">
            <div class="qr-hint">Scan at entrance</div>
        </div>
    </div>

    <div class="ticket-footer">
        <div class="footer-cell">
            <div class="info-label">Status</div>
            <span class="status-badge">
                <?= htmlspecialchars($tk['Status']) ?>
            </span>
        </div>
        <div class="footer-cell right">
            <div class="footer-note">
                Issued: <?= htmlspecialchars($issued) ?><br>
                <?php if ($tk['PaidAt']): ?>
                    Paid: <?= htmlspecialchars($paidAt) ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ============ ORGANIZER INFO ============ -->
<?php if (!empty($tk['OrganizerName'])): ?>
    <div class="organizer">
        <h4>Organized by</h4>
        <p><strong><?= htmlspecialchars($tk['OrganizerName']) ?></strong></p>
        <?php if (!empty($tk['OrganizerEmail'])): ?>
            <p>✉️ <?= htmlspecialchars($tk['OrganizerEmail']) ?></p>
        <?php endif; ?>
        <?php if (!empty($tk['OrganizerPhone'])): ?>
            <p>📞 <?= htmlspecialchars($tk['OrganizerPhone']) ?></p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<!-- ============ INSTRUCTIONS ============ -->
<div class="instructions">
    <h3>📌 Important Instructions</h3>
    <ol>
        <li>Bring this ticket (printed or on your mobile device) to the venue.</li>
        <li>The QR code will be scanned at the entrance for one-time check-in.</li>
        <li>Please arrive 15 minutes before the event start time.</li>
        <li>This ticket is <strong>non-transferable</strong> and valid for the named attendee only.</li>
        <li>For changes, cancellations, or questions, contact the organizer directly.</li>
    </ol>
</div>

<!-- ============ PDF FOOTER ============ -->
<div class="pdf-footer">
    Generated by EventHub · <?= date('F d, Y g:i A') ?> ·
    Ticket ID #<?= (int)$tk['TicketID'] ?>
</div>

</body>
</html>
<?php
$html = ob_get_clean();

/* ============================================================
   RENDER PDF
   ============================================================ */
$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$options->set('isRemoteEnabled',      true);   /* for QR image URL */
$options->set('defaultFont',          'DejaVu Sans');

$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

$filename = 'ticket_' . preg_replace('/[^A-Za-z0-9\-]/', '',
    $tk['TicketCode']) . '.pdf';

$dompdf->stream($filename, ['Attachment' => true]);
exit;