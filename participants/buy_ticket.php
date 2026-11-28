<?php
/* ============================================================
   PC-07: BUY TICKET
   Path: participants/buy_ticket.php
   ============================================================ */
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'participant') {
    header('Location: login.php');
    exit;
}
$participantID = (int)$_SESSION['user_id'];

$eventID = (int)($_GET['event'] ?? 0);
$typeID  = (int)($_GET['type']  ?? 0);
if (!$eventID) { header('Location: events.php'); exit; }

// ---------- Load event + verify not past ----------
$stmt = $conn->prepare(
    "SELECT EventID, EventName, EventDate, StartTime, EndTime, Location
     FROM Events WHERE EventID = ? LIMIT 1"
);
$stmt->bind_param('i', $eventID);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$event) { header('Location: events.php'); exit; }
if (strtotime($event['EventDate']) < strtotime('today')) {
    $_SESSION['flash_error'] = "This event has already ended.";
    header("Location: event_details.php?id=$eventID");
    exit;
}

// ---------- Ticket types ----------
$stmt = $conn->prepare(
    "SELECT TicketTypeID, TicketName, Price, QuantityTotal, QuantitySold, Description
     FROM TicketTypes WHERE EventID = ? AND IsActive = 1 ORDER BY Price ASC"
);
$stmt->bind_param('i', $eventID);
$stmt->execute();
$ticketTypes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Pre-select
$selected = $typeID > 0 ? $typeID :
    ($ticketTypes ? (int)$ticketTypes[0]['TicketTypeID'] : 0);

// ---------- Handle purchase ----------
$errors  = [];
$success = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $typeID = (int)($_POST['TicketTypeID'] ?? 0);
    $qty    = max(1, (int)($_POST['Quantity'] ?? 1));
    $method = $_POST['Method'] ?? 'cash';
    $refNo  = trim($_POST['ReferenceNo'] ?? '');

    // Find selected type + verify ownership belongs to event
    $stmt = $conn->prepare(
        "SELECT TicketTypeID, TicketName, Price, QuantityTotal, QuantitySold
         FROM TicketTypes WHERE TicketTypeID = ? AND EventID = ? AND IsActive = 1"
    );
    $stmt->bind_param('ii', $typeID, $eventID);
    $stmt->execute();
    $tt = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$tt) {
        $errors[] = "Invalid ticket type.";
    } elseif ($qty > 10) {
        $errors[] = "Maximum 10 tickets per purchase.";
    } else {
        $remaining = (int)$tt['QuantityTotal'] - (int)$tt['QuantitySold'];
        if ($qty > $remaining) {
            $errors[] = "Only $remaining ticket(s) left.";
        }
    }

    if (empty($errors)) {
        try {
            $conn->begin_transaction();

            $code       = 'TKT-' . strtoupper(bin2hex(random_bytes(5)));
            $totalPrice = (float)$tt['Price'] * $qty;

            // 1) Insert ticket
            $stmt = $conn->prepare(
                "INSERT INTO Tickets
                 (TicketCode, TicketTypeID, ParticipantID, EventID,
                  Quantity, TotalPrice, Status, PaidAt)
                 VALUES (?, ?, ?, ?, ?, ?, 'paid', NOW())"
            );
            $stmt->bind_param('siiiid',
                $code, $typeID, $participantID, $eventID, $qty, $totalPrice);
            $stmt->execute();
            $ticketID = $stmt->insert_id;
            $stmt->close();

            // 2) Increment sold count
            $stmt = $conn->prepare(
                "UPDATE TicketTypes SET QuantitySold = QuantitySold + ?
                 WHERE TicketTypeID = ?"
            );
            $stmt->bind_param('ii', $qty, $typeID);
            $stmt->execute();
            $stmt->close();

            // 3) Insert payment
            if ($totalPrice > 0) {
                $stmt = $conn->prepare(
                    "INSERT INTO Payments (TicketID, Amount, Method, ReferenceNo, Status)
                     VALUES (?, ?, ?, ?, 'completed')"
                );
                $stmt->bind_param('idss', $ticketID, $totalPrice, $method, $refNo);
                $stmt->execute();
                $stmt->close();
            }

            // 4) Auto-register in EventParticipants
            $stmt = $conn->prepare(
                "INSERT IGNORE INTO EventParticipants (EventID, ParticipantID)
                 VALUES (?, ?)"
            );
            $stmt->bind_param('ii', $eventID, $participantID);
            $stmt->execute();
            $stmt->close();

            $conn->commit();

            $success = [
                'code'  => $code,
                'qty'   => $qty,
                'type'  => $tt['TicketName'],
                'total' => $totalPrice,
            ];

        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            $errors[] = "Purchase failed: " . $e->getMessage();
        }
    }
}

$pageTitle = 'Buy Ticket · ' . $event['EventName'];
$activeNav = 'events';
include __DIR__ . '/partials/header.php';
?>

<div class="breadcrumb" style="margin-bottom:16px;">
    <a href="events.php">Events</a> /
    <a href="event_details.php?id=<?= $eventID ?>">
        <?= htmlspecialchars($event['EventName']) ?>
    </a> /
    Buy Ticket
</div>

<div style="max-width:640px;margin:0 auto;">

<?php if ($success): ?>
    <!-- Success card -->
    <div class="card" style="text-align:center;padding:36px 28px;">
        <div style="width:88px;height:88px;margin:0 auto 20px;border-radius:50%;
                    background:linear-gradient(135deg,#10b981,#059669);
                    display:flex;align-items:center;justify-content:center;
                    box-shadow:0 12px 30px -6px rgba(16,185,129,0.6);
                    animation:pulse 1.6s ease-in-out infinite;">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="3" stroke-linecap="round" stroke-linejoin="round"
                 style="width:44px;height:44px;color:#fff;">
                <path d="M20 6L9 17l-5-5"/>
            </svg>
        </div>

        <h2 style="font-size:22px;font-weight:800;margin-bottom:8px;">
            Ticket Confirmed! 🎉
        </h2>
        <p style="color:var(--muted);font-size:14px;margin-bottom:24px;">
            Your ticket is ready. Show the code at the entrance.
        </p>

        <div style="background:#f8fafc;border:2px dashed #cbd5e1;
                    border-radius:14px;padding:20px;margin-bottom:20px;">
            <div style="font-size:11px;color:var(--muted);font-weight:700;
                        text-transform:uppercase;letter-spacing:1px;margin-bottom:6px;">
                Ticket Code
            </div>
            <div style="font-family:monospace;font-size:22px;font-weight:800;
                        color:#6366f1;letter-spacing:1px;">
                <?= htmlspecialchars($success['code']) ?>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;
                    margin-bottom:20px;text-align:left;">
            <div style="padding:14px;background:#f8fafc;border-radius:10px;">
                <div style="font-size:11px;color:var(--muted);font-weight:700;
                            text-transform:uppercase;">Ticket</div>
                <div style="font-size:14px;font-weight:700;margin-top:4px;">
                    <?= htmlspecialchars($success['type']) ?>
                </div>
            </div>
            <div style="padding:14px;background:#f8fafc;border-radius:10px;">
                <div style="font-size:11px;color:var(--muted);font-weight:700;
                            text-transform:uppercase;">Quantity</div>
                <div style="font-size:14px;font-weight:700;margin-top:4px;">
                    × <?= (int)$success['qty'] ?>
                </div>
            </div>
            <div style="padding:14px;background:#ecfdf5;border-radius:10px;
                        grid-column:span 2;">
                <div style="font-size:11px;color:#065f46;font-weight:700;
                            text-transform:uppercase;">Total Paid</div>
                <div style="font-size:20px;font-weight:800;color:#059669;
                            margin-top:4px;">
                    ₱<?= number_format($success['total'], 2) ?>
                </div>
            </div>
        </div>

        <div style="display:flex;gap:10px;flex-wrap:wrap;justify-content:center;">
            <a href="my_tickets.php" class="btn btn-primary">
                🎟️ View My Tickets
            </a>
            <a href="event_details.php?id=<?= $eventID ?>" class="btn btn-ghost">
                Back to Event
            </a>
        </div>
    </div>

    <!-- Confetti -->
    <script>
        const colors = ['#ec4899','#8b5cf6','#f59e0b','#10b981','#06b6d4'];
        for (let i = 0; i < 50; i++) {
            const p = document.createElement('div');
            p.style.cssText = `
                position:fixed;
                top:-20px;
                left:${Math.random() * 100}vw;
                width:${6 + Math.random() * 8}px;
                height:${6 + Math.random() * 8}px;
                background:${colors[Math.floor(Math.random() * colors.length)]};
                border-radius:${Math.random() > 0.5 ? '50%' : '2px'};
                z-index:9999;
                pointer-events:none;
                animation:fall ${2 + Math.random() * 2}s linear ${Math.random() * 0.6}s forwards;
            `;
            document.body.appendChild(p);
            setTimeout(() => p.remove(), 5000);
        }
    </script>
    <style>
        @keyframes fall {
            to { transform: translateY(105vh) rotate(720deg); opacity: 0; }
        }
        @keyframes pulse {
            0%,100% { box-shadow: 0 12px 30px -6px rgba(16,185,129,0.6); }
            50%     { box-shadow: 0 12px 42px -4px rgba(16,185,129,0.9); }
        }
    </style>

<?php else: ?>
    <!-- Purchase form -->
    <div class="card">
        <div class="card-head">
            <h3>🎟️ Purchase Ticket</h3>
        </div>

        <div style="padding:16px;background:linear-gradient(135deg,#fce7f3,#ede9fe);
                    border-radius:12px;margin-bottom:20px;">
            <strong style="font-size:16px;display:block;margin-bottom:6px;">
                <?= htmlspecialchars($event['EventName']) ?>
            </strong>
            <div style="font-size:13px;color:#475569;">
                📅 <?= date('l, M d, Y', strtotime($event['EventDate'])) ?> ·
                🕐 <?= date('g:i A', strtotime($event['StartTime'])) ?>
                <br>📍 <?= htmlspecialchars($event['Location']) ?>
            </div>
        </div>

        <?php if ($errors): ?>
            <div class="alert alert-error">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/>
                    <line x1="12" y1="8" x2="12" y2="12"/>
                    <line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                <ul><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <?php if (!$ticketTypes): ?>
            <div class="alert alert-warning">
                <span>No tickets available for this event yet.</span>
            </div>
        <?php else: ?>
            <form method="POST" id="buyForm">
                <div class="form-group">
                    <label class="field-label">Choose Ticket <span class="req">*</span></label>
                    <?php foreach ($ticketTypes as $tt):
                        $remaining = (int)$tt['QuantityTotal'] - (int)$tt['QuantitySold'];
                        $disabled  = $remaining <= 0;
                    ?>
                        <label style="display:block;margin-bottom:10px;cursor:
                                      <?= $disabled ? 'not-allowed' : 'pointer' ?>;
                                      opacity:<?= $disabled ? '0.5' : '1' ?>;">
                            <input type="radio" name="TicketTypeID"
                                   value="<?= (int)$tt['TicketTypeID'] ?>"
                                   data-price="<?= (float)$tt['Price'] ?>"
                                   data-max="<?= $remaining ?>"
                                   <?= $selected === (int)$tt['TicketTypeID'] && !$disabled ? 'checked' : '' ?>
                                   <?= $disabled ? 'disabled' : '' ?>
                                   style="display:none;" class="type-radio">
                            <div class="type-card">
                                <div style="display:flex;justify-content:space-between;
                                            align-items:center;margin-bottom:4px;">
                                    <strong style="font-size:14.5px;">
                                        <?= htmlspecialchars($tt['TicketName']) ?>
                                    </strong>
                                    <strong style="font-size:17px;color:#059669;">
                                        <?= (float)$tt['Price'] > 0
                                            ? '₱' . number_format((float)$tt['Price'], 2)
                                            : 'FREE' ?>
                                    </strong>
                                </div>
                                <div style="font-size:12px;color:var(--muted);">
                                    <?= $disabled ? 'SOLD OUT' : $remaining . ' tickets left' ?>
                                </div>
                            </div>
                        </label>
                    <?php endforeach; ?>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="field-label">Quantity <span class="req">*</span></label>
                        <input type="number" name="Quantity" id="qty" min="1" max="10"
                               value="1" required>
                        <div class="field-help" id="qtyHelp"></div>
                    </div>
                    <div class="form-group">
                        <label class="field-label">Total</label>
                        <input type="text" id="total" readonly
                               style="background:#f1f5f9;font-weight:800;
                                      color:#059669;font-size:16px;"
                               value="₱0.00">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="field-label">Payment Method</label>
                        <select name="Method">
                            <option value="cash">💵 Cash</option>
                            <option value="card">💳 Card</option>
                            <option value="gcash">📱 GCash</option>
                            <option value="paymaya">📱 PayMaya</option>
                            <option value="bank">🏦 Bank Transfer</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="field-label">Reference No.</label>
                        <input type="text" name="ReferenceNo" maxlength="100"
                               placeholder="Optional">
                    </div>
                </div>

                <div style="display:flex;gap:10px;margin-top:10px;">
                    <a href="event_details.php?id=<?= $eventID ?>"
                       class="btn btn-ghost" style="flex:1;justify-content:center;">
                        Cancel
                    </a>
                    <button type="submit" class="btn btn-primary"
                            style="flex:2;justify-content:center;font-size:15px;">
                        ✅ Confirm Purchase
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>

</div>

<style>
    .type-radio:checked + .type-card {
        border-color: #ec4899 !important;
        background: #fce7f3 !important;
    }
    .type-card {
        padding: 16px;
        border: 2px solid var(--border);
        border-radius: 12px;
        transition: all 0.2s;
        background: #fff;
    }
    .type-card:hover {
        border-color: #ec4899;
        background: #fdf2f8;
    }
</style>

<script>
    const radios = document.querySelectorAll('.type-radio');
    const qty    = document.getElementById('qty');
    const total  = document.getElementById('total');
    const help   = document.getElementById('qtyHelp');

    function update() {
        const sel = document.querySelector('.type-radio:checked');
        if (!sel || !qty) return;
        const price = parseFloat(sel.dataset.price) || 0;
        const max   = parseInt(sel.dataset.max) || 0;
        const q     = Math.max(1, parseInt(qty.value) || 1);

        qty.max = Math.min(max, 10);
        help.textContent = `Max ${Math.min(max, 10)} tickets`;
        total.value = '₱' + (price * q).toFixed(2);
    }
    radios.forEach(r => r.addEventListener('change', update));
    if (qty) qty.addEventListener('input', update);
    update();
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>