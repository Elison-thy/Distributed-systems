<?php
/* ============================================================
   PC-08 / PC-15: MY TICKETS
   Path: participants/my_tickets.php
   ============================================================ */
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'participant') {
    header('Location: login.php');
    exit;
}
$participantID = (int)$_SESSION['user_id'];

// Handle cancel/refund (PC-09)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'cancel_ticket') {
    $tid = (int)($_POST['TicketID'] ?? 0);
    try {
        $conn->begin_transaction();

        $stmt = $conn->prepare(
            "SELECT t.TicketID, t.TicketTypeID, t.Quantity, t.TotalPrice, t.Status,
                    e.EventDate
             FROM Tickets t
             JOIN Events e ON e.EventID = t.EventID
             WHERE t.TicketID = ? AND t.ParticipantID = ?"
        );
        $stmt->bind_param('ii', $tid, $participantID);
        $stmt->execute();
        $tk = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$tk) {
            throw new Exception("Ticket not found.");
        }
        if ($tk['Status'] === 'cancelled') {
            throw new Exception("Already cancelled.");
        }
        if (strtotime($tk['EventDate']) < strtotime('today')) {
            throw new Exception("Cannot cancel after event has passed.");
        }
        if ($tk['Status'] === 'used') {
            throw new Exception("Cannot cancel a used ticket.");
        }

        $stmt = $conn->prepare("UPDATE Tickets SET Status = 'cancelled' WHERE TicketID = ?");
        $stmt->bind_param('i', $tid);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare(
            "UPDATE TicketTypes SET QuantitySold = GREATEST(0, QuantitySold - ?)
             WHERE TicketTypeID = ?"
        );
        $stmt->bind_param('ii', $tk['Quantity'], $tk['TicketTypeID']);
        $stmt->execute();
        $stmt->close();

        if ($tk['Status'] === 'paid' && (float)$tk['TotalPrice'] > 0) {
            $neg = -1 * (float)$tk['TotalPrice'];
            $stmt = $conn->prepare(
                "INSERT INTO Payments (TicketID, Amount, Method, Status)
                 VALUES (?, ?, 'other', 'refunded')"
            );
            $stmt->bind_param('id', $tid, $neg);
            $stmt->execute();
            $stmt->close();
        }

        $conn->commit();
        $_SESSION['flash_success'] = "Ticket cancelled. Refund recorded.";
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['flash_error'] = $e->getMessage();
    } catch (mysqli_sql_exception $e) {
        $conn->rollback();
        $_SESSION['flash_error'] = "DB error: " . $e->getMessage();
    }
    header('Location: my_tickets.php');
    exit;
}

$success = $_SESSION['flash_success'] ?? '';
$error   = $_SESSION['flash_error']   ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

// Fetch tickets
$stmt = $conn->prepare(
    "SELECT t.TicketID, t.TicketCode, t.Quantity, t.TotalPrice, t.Status,
            t.IssuedAt, t.PaidAt, t.UsedAt,
            tt.TicketName, tt.Price,
            e.EventID, e.EventName, e.EventDate, e.StartTime, e.EndTime, e.Location
     FROM Tickets t
     JOIN TicketTypes tt ON tt.TicketTypeID = t.TicketTypeID
     JOIN Events e ON e.EventID = t.EventID
     WHERE t.ParticipantID = ?
     ORDER BY e.EventDate DESC, t.IssuedAt DESC"
);
$stmt->bind_param('i', $participantID);
$stmt->execute();
$tickets = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Group
$upcoming = $past = $cancelled = [];
$today = strtotime('today');
foreach ($tickets as $t) {
    if ($t['Status'] === 'cancelled') {
        $cancelled[] = $t;
    } elseif (strtotime($t['EventDate']) >= $today) {
        $upcoming[] = $t;
    } else {
        $past[] = $t;
    }
}

$pageTitle = 'My Tickets';
$activeNav = 'my_tickets';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <h2>🎟️ My Tickets</h2>
        <p><?= count($tickets) ?> total ticket<?= count($tickets) === 1 ? '' : 's' ?></p>
    </div>
</div>

<?php if ($success): ?>
    <div class="alert alert-success">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
             stroke-linecap="round" stroke-linejoin="round">
            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
            <polyline points="22 4 12 14.01 9 11.01"/>
        </svg>
        <div><?= htmlspecialchars($success) ?></div>
    </div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-error">
        <span><?= htmlspecialchars($error) ?></span>
    </div>
<?php endif; ?>

<!-- Tabs -->
<div style="display:flex;gap:8px;margin-bottom:20px;flex-wrap:wrap;">
    <?php foreach ([
        ['upcoming', '🟢 Upcoming', count($upcoming)],
        ['past',     '⚪ Past',     count($past)],
        ['cancelled','🔴 Cancelled',count($cancelled)],
    ] as [$key, $label, $cnt]): ?>
        <button type="button"
                class="tab-btn <?= $key === 'upcoming' ? 'active' : '' ?>"
                data-tab="<?= $key ?>"
                style="padding:10px 18px;border-radius:10px;border:1.5px solid var(--border);
                       background:#fff;font-weight:700;cursor:pointer;font-family:inherit;
                       font-size:13.5px;transition:0.2s;">
            <?= $label ?> · <?= $cnt ?>
        </button>
    <?php endforeach; ?>
</div>

<?php
$renderTicket = function($t) {
    $isUpcoming = strtotime($t['EventDate']) >= strtotime('today');
    $statusColors = [
        'paid'      => ['#ecfdf5','#059669'],
        'reserved'  => ['#fffbeb','#d97706'],
        'used'      => ['#eef2ff','#4f46e5'],
        'cancelled' => ['#fef2f2','#b91c1c'],
    ];
    [$bg, $fg] = $statusColors[$t['Status']] ?? ['#f1f5f9','#64748b'];
    ?>
    <div class="ticket-card" style="background:#fff;border-radius:16px;
                                    padding:20px;box-shadow:0 1px 3px rgba(0,0,0,0.04),
                                    0 8px 24px -12px rgba(0,0,0,0.08);
                                    display:flex;gap:20px;flex-wrap:wrap;
                                    border-left:5px solid <?= $fg ?>;">
        <!-- Left: QR placeholder -->
        <div style="width:120px;height:120px;background:#f8fafc;border-radius:12px;
                    display:flex;align-items:center;justify-content:center;
                    flex-shrink:0;border:2px dashed #cbd5e1;">
            <div style="text-align:center;">
                <div style="font-size:32px;">🎟️</div>
                <div style="font-size:9px;color:var(--muted);font-weight:700;
                            margin-top:4px;text-transform:uppercase;">
                    QR Code
                </div>
            </div>
        </div>

        <!-- Middle: info -->
        <div style="flex:1;min-width:220px;">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;
                        gap:10px;margin-bottom:10px;">
                <strong style="font-size:16px;line-height:1.3;flex:1;">
                    <?= htmlspecialchars($t['EventName']) ?>
                </strong>
                <span style="background:<?= $bg ?>;color:<?= $fg ?>;padding:4px 10px;
                             border-radius:20px;font-size:10.5px;font-weight:800;
                             text-transform:uppercase;white-space:nowrap;">
                    <?= htmlspecialchars($t['Status']) ?>
                </span>
            </div>

            <div style="font-size:12.5px;color:var(--muted);margin-bottom:12px;
                        display:flex;flex-direction:column;gap:4px;">
                <span>📅 <?= date('l, M d, Y', strtotime($t['EventDate'])) ?>
                       · 🕐 <?= date('g:i A', strtotime($t['StartTime'])) ?></span>
                <span>📍 <?= htmlspecialchars($t['Location']) ?></span>
                <span>🎫 <?= htmlspecialchars($t['TicketName']) ?>
                       × <?= (int)$t['Quantity'] ?></span>
            </div>

            <div style="background:#f8fafc;border-radius:10px;padding:10px 14px;
                        font-family:monospace;font-size:13px;font-weight:700;
                        color:#6366f1;letter-spacing:0.5px;display:inline-block;">
                <?= htmlspecialchars($t['TicketCode']) ?>
            </div>
        </div>

        <!-- Right: actions -->
        <div style="display:flex;flex-direction:column;gap:8px;
                    justify-content:center;min-width:130px;">
<?php if (in_array($t['Status'], ['paid','used','reserved'], true)): ?>
    <a href="print_ticket.php?id=<?= (int)$t['TicketID'] ?>"
       target="_blank"
       class="btn btn-primary btn-sm">
        🖨️ Print
    </a>
<?php endif; ?>

            <?php if ($isUpcoming && in_array($t['Status'], ['paid','reserved'])): ?>
                <form method="POST"
                      onsubmit="return confirm('Cancel this ticket and request refund?');">
                    <input type="hidden" name="action" value="cancel_ticket">
                    <input type="hidden" name="TicketID" value="<?= (int)$t['TicketID'] ?>">
                    <button class="btn btn-danger btn-sm" type="submit"
                            style="width:100%;justify-content:center;">
                        ❌ Cancel
                    </button>
                </form>
            <?php endif; ?>

            <a href="event_details.php?id=<?= (int)$t['EventID'] ?>"
               class="btn btn-ghost btn-sm" style="justify-content:center;">
                View Event
            </a>
        </div>
    </div>
    <?php
};
?>

<!-- Upcoming -->
<div class="tab-panel" data-panel="upcoming" style="display:block;">
    <?php if ($upcoming): ?>
        <div style="display:grid;gap:14px;">
            <?php foreach ($upcoming as $t) $renderTicket($t); ?>
        </div>
    <?php else: ?>
        <div class="card"><div class="empty">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 8a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4V8z"/>
            </svg>
            <p>No upcoming tickets.<br>
               <a href="events.php">Browse events →</a></p>
        </div></div>
    <?php endif; ?>
</div>

<!-- Past -->
<div class="tab-panel" data-panel="past" style="display:none;">
    <?php if ($past): ?>
        <div style="display:grid;gap:14px;">
            <?php foreach ($past as $t) $renderTicket($t); ?>
        </div>
    <?php else: ?>
        <div class="card"><div class="empty"><p>No past tickets.</p></div></div>
    <?php endif; ?>
</div>

<!-- Cancelled -->
<div class="tab-panel" data-panel="cancelled" style="display:none;">
    <?php if ($cancelled): ?>
        <div style="display:grid;gap:14px;">
            <?php foreach ($cancelled as $t) $renderTicket($t); ?>
        </div>
    <?php else: ?>
        <div class="card"><div class="empty"><p>No cancelled tickets.</p></div></div>
    <?php endif; ?>
</div>

<style>
    .tab-btn.active {
        background: linear-gradient(135deg,#ec4899,#8b5cf6) !important;
        color: #fff !important;
        border-color: transparent !important;
        box-shadow: 0 8px 20px -8px rgba(236,72,153,0.7);
    }
    .tab-btn:hover:not(.active) {
        border-color: #ec4899 !important;
        color: #ec4899;
    }
</style>

<script>
    document.querySelectorAll('.tab-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const tab = btn.dataset.tab;
            document.querySelectorAll('.tab-btn').forEach(b =>
                b.classList.toggle('active', b === btn));
            document.querySelectorAll('.tab-panel').forEach(p =>
                p.style.display = p.dataset.panel === tab ? 'block' : 'none');
        });
    });
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>