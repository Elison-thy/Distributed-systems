<?php
/* ============================================================
   PC-15: PRINT TICKET (browser print-to-PDF)
   Path: participants/print_ticket.php?id=<TicketID>
   No Composer / no Dompdf needed.
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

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

/* ---------- QR PAYLOAD ---------- */
$qrPayload = "EVENTHUB|{$tk['TicketCode']}|EVT:{$tk['EventID']}|TKT:{$tk['TicketID']}";
$qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data='
       . urlencode($qrPayload);

/* ---------- STATUS COLOR ---------- */
$statusColors = [
    'paid'      => ['#ecfdf5', '#059669'],
    'reserved'  => ['#fffbeb', '#d97706'],
    'used'      => ['#eef2ff', '#4f46e5'],
    'cancelled' => ['#fef2f2', '#b91c1c'],
];
[$stBg, $stFg] = $statusColors[$tk['Status']] ?? ['#f1f5f9', '#64748b'];

$issued = date('M d, Y · g:i A', strtotime($tk['IssuedAt']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Ticket <?= htmlspecialchars($tk['TicketCode']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=JetBrains+Mono:wght@400;700;800&display=swap" rel="stylesheet">
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }

    :root {
        --primary: #6366f1;
        --accent: #ec4899;
        --purple: #8b5cf6;
        --text: #0f172a;
        --muted: #64748b;
        --border: #e2e8f0;
    }

    body {
        font-family: 'Inter', sans-serif;
        background: #f1f5f9;
        color: var(--text);
        min-height: 100vh;
        padding: 30px 20px;
        display: flex;
        flex-direction: column;
        align-items: center;
    }

    /* ============ TICKET ============ */
    .ticket {
        background: #fff;
        border-radius: 20px;
        overflow: hidden;
        width: 100%;
        max-width: 720px;
        box-shadow: 0 20px 50px -12px rgba(0,0,0,0.15);
        position: relative;
    }

    /* Top gradient header */
    .ticket-header {
        background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 55%, #ec4899 100%);
        color: #fff;
        padding: 28px 32px 24px;
        position: relative;
        overflow: hidden;
    }
    .ticket-header::before {
        content: '';
        position: absolute;
        inset: 0;
        background:
            radial-gradient(circle at 15% 30%, rgba(255,255,255,0.18) 0%, transparent 40%),
            radial-gradient(circle at 85% 70%, rgba(255,255,255,0.12) 0%, transparent 50%);
        pointer-events: none;
    }
    .brand {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 14px;
        position: relative;
        z-index: 1;
        font-size: 12px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 2px;
        opacity: 0.95;
    }
    .brand-icon {
        width: 30px; height: 30px;
        border-radius: 8px;
        background: rgba(255,255,255,0.25);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
    }
    .event-name {
        font-size: 26px;
        font-weight: 800;
        letter-spacing: -0.6px;
        line-height: 1.2;
        margin-bottom: 10px;
        position: relative;
        z-index: 1;
    }
    .event-meta {
        display: flex;
        flex-wrap: wrap;
        gap: 6px 20px;
        font-size: 13px;
        opacity: 0.95;
        position: relative;
        z-index: 1;
    }

    /* Body: info + QR side by side */
    .ticket-body {
        display: flex;
        border-bottom: 2px dashed var(--border);
    }
    .ticket-info {
        flex: 1;
        padding: 26px 30px;
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 18px 24px;
    }
    .info-block .label {
        font-size: 10px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 1px;
        color: #94a3b8;
        margin-bottom: 6px;
    }
    .info-block .value {
        font-size: 15px;
        font-weight: 700;
        line-height: 1.35;
        word-break: break-word;
    }
    .info-block.full {
        grid-column: 1 / -1;
    }
    .code-value {
        font-family: 'JetBrains Mono', monospace;
        font-size: 22px;
        font-weight: 800;
        color: var(--primary);
        letter-spacing: 3px;
        background: #eef2ff;
        padding: 8px 16px;
        border-radius: 10px;
        display: inline-block;
    }

    /* QR panel */
    .ticket-qr {
        width: 240px;
        padding: 26px 20px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 12px;
        background: #fafbff;
        border-left: 2px dashed var(--border);
    }
    .ticket-qr img {
        width: 180px;
        height: 180px;
        border: 3px solid #e2e8f0;
        border-radius: 12px;
        background: #fff;
        padding: 6px;
    }
    .qr-hint {
        font-size: 10px;
        color: #94a3b8;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 1px;
        text-align: center;
    }

    /* Footer strip */
    .ticket-footer {
        background: #f8fafc;
        padding: 16px 30px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
    }
    .status-badge {
        padding: 6px 14px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        background: <?= $stBg ?>;
        color: <?= $stFg ?>;
    }
    .footer-note {
        font-size: 11px;
        color: #94a3b8;
        text-align: right;
        line-height: 1.5;
    }

    /* Organizer + instructions */
    .extras {
        width: 100%;
        max-width: 720px;
        margin-top: 22px;
    }
    .organizer-box,
    .instructions-box {
        background: #fff;
        border-radius: 14px;
        padding: 18px 22px;
        margin-bottom: 14px;
        box-shadow: 0 4px 12px -8px rgba(0,0,0,0.08);
    }
    .organizer-box {
        border-left: 4px solid var(--primary);
    }
    .instructions-box {
        border-left: 4px solid #f59e0b;
        background: #fffbeb;
    }
    .organizer-box h4,
    .instructions-box h4 {
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 1.2px;
        font-weight: 800;
        margin-bottom: 10px;
    }
    .organizer-box h4 { color: var(--primary); }
    .instructions-box h4 { color: #92400e; }
    .organizer-box p {
        font-size: 13px;
        color: #334155;
        margin-bottom: 4px;
    }
    .organizer-box p strong { color: var(--text); }
    .instructions-box ol {
        margin-left: 18px;
        font-size: 12.5px;
        color: #78350f;
        line-height: 1.75;
    }

    /* ============ ACTION BUTTONS ============ */
    .actions {
        margin-top: 26px;
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
        justify-content: center;
    }
    .btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 13px 26px;
        border-radius: 12px;
        font-size: 14px;
        font-weight: 700;
        font-family: inherit;
        cursor: pointer;
        border: none;
        text-decoration: none;
        transition: all 0.25s;
    }
    .btn-primary {
        background: linear-gradient(135deg, #6366f1, #8b5cf6);
        color: #fff;
        box-shadow: 0 10px 24px -8px rgba(99,102,241,0.7);
    }
    .btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 14px 30px -8px rgba(99,102,241,0.9);
    }
    .btn-ghost {
        background: #fff;
        color: var(--text);
        border: 1.5px solid var(--border);
    }
    .btn-ghost:hover {
        border-color: var(--primary);
        color: var(--primary);
    }
    .btn-hint {
        font-size: 12px;
        color: var(--muted);
        text-align: center;
        margin-top: 14px;
        width: 100%;
        font-weight: 600;
    }
    .btn-hint kbd {
        background: #e2e8f0;
        border-radius: 4px;
        padding: 2px 6px;
        font-family: monospace;
        font-size: 11px;
        font-weight: 700;
        color: #334155;
    }

    /* ============ PRINT STYLES ============ */
    @media print {
        @page {
            size: A4 portrait;
            margin: 15mm;
        }
        body {
            background: #fff;
            padding: 0;
            display: block;
        }
        .ticket {
            box-shadow: none;
            border-radius: 12px;
            border: 2px solid #6366f1;
            max-width: 100%;
            page-break-inside: avoid;
        }
        .actions { display: none !important; }
        .btn-hint { display: none !important; }
        .extras { max-width: 100%; }
        .organizer-box,
        .instructions-box {
            box-shadow: none;
            page-break-inside: avoid;
        }
        /* Force gradient to print */
        .ticket-header {
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .status-badge {
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
    }

    /* ============ RESPONSIVE ============ */
    @media (max-width: 620px) {
        .ticket-body { flex-direction: column; }
        .ticket-info { grid-template-columns: 1fr; }
        .ticket-qr {
            width: 100%;
            border-left: none;
            border-top: 2px dashed var(--border);
        }
        .event-name { font-size: 20px; }
        .ticket-header { padding: 22px 20px; }
    }
</style>
</head>
<body>

<!-- ============ TICKET ============ -->
<div class="ticket">
    <div class="ticket-header">
        <div class="brand">
            <div class="brand-icon">🎟️</div>
            <span>EventHub · Admission Ticket</span>
        </div>
        <div class="event-name"><?= htmlspecialchars($tk['EventName']) ?></div>
        <div class="event-meta">
            <span>📅 <?= date('l, M d, Y', strtotime($tk['EventDate'])) ?></span>
            <span>🕐 <?= date('g:i A', strtotime($tk['StartTime'])) ?> –
                        <?= date('g:i A', strtotime($tk['EndTime'])) ?></span>
            <span>📍 <?= htmlspecialchars($tk['Location']) ?></span>
        </div>
    </div>

    <div class="ticket-body">
        <div class="ticket-info">
            <div class="info-block full">
                <div class="label">Ticket Code</div>
                <div class="code-value"><?= htmlspecialchars($tk['TicketCode']) ?></div>
            </div>

            <div class="info-block">
                <div class="label">Attendee</div>
                <div class="value">
                    <?= htmlspecialchars($tk['FirstName'] . ' ' . $tk['LastName']) ?>
                </div>
            </div>

            <div class="info-block">
                <div class="label">Ticket Type</div>
                <div class="value"><?= htmlspecialchars($tk['TicketName']) ?></div>
            </div>

            <div class="info-block">
                <div class="label">Quantity</div>
                <div class="value">× <?= (int)$tk['Quantity'] ?></div>
            </div>

            <div class="info-block">
                <div class="label">Total Paid</div>
                <div class="value" style="color:#059669;">
                    ₱<?= number_format((float)$tk['TotalPrice'], 2) ?>
                </div>
            </div>

            <?php if ($tk['Email']): ?>
            <div class="info-block">
                <div class="label">Email</div>
                <div class="value" style="font-size:13px;">
                    <?= htmlspecialchars($tk['Email']) ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if ($tk['ContactNumber']): ?>
            <div class="info-block">
                <div class="label">Contact</div>
                <div class="value" style="font-size:13px;">
                    <?= htmlspecialchars($tk['ContactNumber']) ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="ticket-qr">
            <img src="<?= htmlspecialchars($qrUrl) ?>" alt="QR Code">
            <div class="qr-hint">Scan at entrance</div>
        </div>
    </div>

    <div class="ticket-footer">
        <div>
            <div style="font-size:10px;color:#94a3b8;font-weight:800;
                        text-transform:uppercase;letter-spacing:1px;
                        margin-bottom:4px;">
                Status
            </div>
            <span class="status-badge">
                <?= htmlspecialchars($tk['Status']) ?>
            </span>
        </div>
        <div class="footer-note">
            Issued: <?= htmlspecialchars($issued) ?><br>
            Ticket ID: #<?= (int)$tk['TicketID'] ?>
        </div>
    </div>
</div>

<!-- ============ EXTRAS ============ -->
<div class="extras">

    <?php if (!empty($tk['OrganizerName'])): ?>
    <div class="organizer-box">
        <h4>👤 Organized by</h4>
        <p><strong><?= htmlspecialchars($tk['OrganizerName']) ?></strong></p>
        <?php if (!empty($tk['OrganizerEmail'])): ?>
            <p>✉️ <?= htmlspecialchars($tk['OrganizerEmail']) ?></p>
        <?php endif; ?>
        <?php if (!empty($tk['OrganizerPhone'])): ?>
            <p>📞 <?= htmlspecialchars($tk['OrganizerPhone']) ?></p>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="instructions-box">
        <h4>📌 Important Instructions</h4>
        <ol>
            <li>Bring this ticket (printed or on your mobile device) to the venue.</li>
            <li>The QR code will be scanned at the entrance for one-time check-in.</li>
            <li>Please arrive 15 minutes before the event start time.</li>
            <li>This ticket is <strong>non-transferable</strong> and valid for
                the named attendee only.</li>
            <li>For changes, cancellations, or questions, contact the organizer
                directly.</li>
        </ol>
    </div>

</div>

<!-- ============ ACTIONS ============ -->
<div class="actions">
    <button onclick="window.print()" class="btn btn-primary">
        🖨️ Print This Ticket
    </button>
    <a href="my_tickets.php" class="btn btn-ghost">
        ← Back to My Tickets
    </a>
</div>

<div class="btn-hint">
    💡 Tip: In the print dialog, choose <kbd>Save as PDF</kbd> to save a PDF copy.
</div>

<!-- ============ AUTO PRINT (optional) ============ -->
<?php if (isset($_GET['auto']) && $_GET['auto'] === '1'): ?>
<script>
    window.addEventListener('load', () => setTimeout(() => window.print(), 800));
</script>
<?php endif; ?>

</body>
</html>