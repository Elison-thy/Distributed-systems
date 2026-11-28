<?php
/* ============================================================
   PRINT SINGLE TICKET — with QR code
   Path: organizers/ticket_print.php?id=<TicketID>
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'organizer') {
    header('Location: login.php');
    exit;
}
$organizerID = (int)$_SESSION['user_id'];

$ticketID = (int)($_GET['id'] ?? 0);
if (!$ticketID) { exit("Missing ticket."); }

/* Fetch ticket — verify ownership */
$stmt = $conn->prepare(
    "SELECT t.TicketID, t.TicketCode, t.Quantity, t.TotalPrice,
            t.Status, t.IssuedAt, t.PaidAt,
            tt.TicketName, tt.Price,
            p.FirstName, p.LastName, p.Email, p.ContactNumber,
            e.EventID, e.EventName, e.EventDate, e.StartTime, e.EndTime, e.Location,
            o.OrganizerName
     FROM Tickets t
     JOIN TicketTypes tt ON tt.TicketTypeID = t.TicketTypeID
     JOIN Participants p ON p.ParticipantID = t.ParticipantID
     JOIN Events e ON e.EventID = t.EventID
     JOIN EventOrganizers eo ON eo.EventID = e.EventID
     LEFT JOIN Organizers o ON o.OrganizerID = eo.OrganizerID
     WHERE t.TicketID = ? AND eo.OrganizerID = ?"
);
$stmt->bind_param('ii', $ticketID, $organizerID);
$stmt->execute();
$tk = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$tk) { exit("Ticket not found or access denied."); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Ticket <?= htmlspecialchars($tk['TicketCode']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&family=JetBrains+Mono:wght@400;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/qrcode@1.5.3/build/qrcode.min.js"></script>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
        font-family: 'Inter', sans-serif;
        background: #f1f5f9;
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 20px;
    }

    .ticket {
        background: #fff;
        border-radius: 20px;
        overflow: hidden;
        width: 100%;
        max-width: 720px;
        box-shadow: 0 20px 50px -12px rgba(0,0,0,0.2);
        display: flex;
        flex-direction: column;
    }

    .ticket-top {
        background: linear-gradient(135deg, #6366f1, #8b5cf6, #ec4899);
        color: #fff;
        padding: 28px 32px;
        position: relative;
    }
    .ticket-top::after {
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
        margin-bottom: 16px;
        position: relative;
        z-index: 1;
        font-size: 13px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 1px;
        opacity: 0.9;
    }
    .brand-icon {
        width: 28px; height: 28px;
        border-radius: 8px;
        background: rgba(255,255,255,0.25);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
    }
    .event-name {
        font-size: 24px;
        font-weight: 800;
        letter-spacing: -0.5px;
        margin-bottom: 8px;
        line-height: 1.2;
        position: relative;
        z-index: 1;
    }
    .event-meta {
        display: flex;
        gap: 16px;
        flex-wrap: wrap;
        font-size: 13px;
        opacity: 0.95;
        position: relative;
        z-index: 1;
    }

    .ticket-body {
        display: flex;
        flex-direction: row;
        border-bottom: 2px dashed #e2e8f0;
    }

    .ticket-info {
        flex: 1;
        padding: 28px 32px;
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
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
        color: #0f172a;
        line-height: 1.35;
        word-break: break-word;
    }
    .info-block.full { grid-column: 1 / -1; }

    .code-value {
        font-family: 'JetBrains Mono', monospace;
        font-size: 20px;
        font-weight: 800;
        color: #6366f1;
        letter-spacing: 2px;
    }

    .ticket-qr {
        width: 220px;
        padding: 28px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        gap: 14px;
        border-left: 2px dashed #e2e8f0;
        background: #fafbff;
    }
    .ticket-qr canvas { display: block; border-radius: 8px; }
    .qr-hint {
        font-size: 10px;
        color: #94a3b8;
        text-align: center;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1px;
    }

    .ticket-bottom {
        padding: 20px 32px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: #f8fafc;
        flex-wrap: wrap;
        gap: 14px;
    }
    .status-badge {
        padding: 6px 14px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }
    .status-paid      { background: #ecfdf5; color: #059669; }
    .status-reserved  { background: #fffbeb; color: #d97706; }
    .status-used      { background: #eef2ff; color: #4f46e5; }
    .status-cancelled { background: #fef2f2; color: #b91c1c; }

    .actions {
        display: flex;
        gap: 10px;
        margin-top: 24px;
        justify-content: center;
        flex-wrap: wrap;
    }
    .btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 12px 22px;
        border-radius: 10px;
        font-size: 14px;
        font-weight: 700;
        font-family: inherit;
        cursor: pointer;
        border: none;
        text-decoration: none;
        transition: 0.2s;
    }
    .btn-primary {
        background: linear-gradient(135deg, #6366f1, #8b5cf6);
        color: #fff;
        box-shadow: 0 8px 20px -8px rgba(99,102,241,0.7);
    }
    .btn-primary:hover { transform: translateY(-2px); }
    .btn-ghost {
        background: #fff;
        color: #0f172a;
        border: 1.5px solid #e2e8f0;
    }
    .btn-ghost:hover { border-color: #6366f1; color: #6366f1; }

    /* Print styles */
    @media print {
        body { background: #fff; padding: 0; }
        .ticket { box-shadow: none; max-width: 100%; border-radius: 0; }
        .actions { display: none; }
    }

    @media (max-width: 620px) {
        .ticket-body { flex-direction: column; }
        .ticket-info { grid-template-columns: 1fr; }
        .ticket-qr {
            border-left: none;
            border-top: 2px dashed #e2e8f0;
            width: 100%;
        }
    }
</style>
</head>
<body>

<div>
    <div class="ticket">
        <!-- TOP -->
        <div class="ticket-top">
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

        <!-- BODY -->
        <div class="ticket-body">
            <div class="ticket-info">
                <div class="info-block full">
                    <div class="label">Ticket Code</div>
                    <div class="code-value"><?= htmlspecialchars($tk['TicketCode']) ?></div>
                </div>

                <div class="info-block">
                    <div class="label">Participant</div>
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

                <div class="info-block">
                    <div class="label">Issued</div>
                    <div class="value" style="font-size:13px;">
                        <?= date('M d, Y g:i A', strtotime($tk['IssuedAt'])) ?>
                    </div>
                </div>

                <div class="info-block">
                    <div class="label">Organizer</div>
                    <div class="value" style="font-size:13px;">
                        <?= htmlspecialchars($tk['OrganizerName'] ?? '—') ?>
                    </div>
                </div>
            </div>

            <div class="ticket-qr">
                <canvas id="qrCanvas"></canvas>
                <div class="qr-hint">Scan at entrance</div>
            </div>
        </div>

        <!-- BOTTOM -->
        <div class="ticket-bottom">
            <div>
                <div style="font-size:10px;color:#94a3b8;font-weight:800;
                            text-transform:uppercase;letter-spacing:1px;
                            margin-bottom:4px;">
                    Status
                </div>
                <span class="status-badge status-<?= htmlspecialchars($tk['Status']) ?>">
                    <?= htmlspecialchars($tk['Status']) ?>
                </span>
            </div>

            <div style="font-size:11px;color:#94a3b8;font-weight:600;">
                Bring this ticket (printed or on mobile) to the entrance.
                <br>One QR = one entry. Non-transferable.
            </div>
        </div>
    </div>

    <div class="actions">
        <button onclick="window.print()" class="btn btn-primary">
            🖨️ Print Ticket
        </button>
        <a href="tickets.php?event=<?= (int)$tk['EventID'] ?>" class="btn btn-ghost">
            ← Back to Tickets
        </a>
    </div>
</div>

<script>
    /* Generate QR code — encodes a verification URL */
    const qrValue = <?= json_encode(
        "EVENTHUB-TICKET|" .
        $tk['TicketCode'] . "|" .
        $tk['EventID'] . "|" .
        $tk['TicketID']
    ) ?>;

    QRCode.toCanvas(
        document.getElementById('qrCanvas'),
        qrValue,
        {
            width: 180,
            margin: 1,
            color: { dark: '#0f172a', light: '#ffffff' },
            errorCorrectionLevel: 'H'
        },
        (err) => {
            if (err) console.error('QR error:', err);
        }
    );
</script>

</body>
</html>