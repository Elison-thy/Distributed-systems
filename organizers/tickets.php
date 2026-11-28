<?php
/* ============================================================
   UC-15 / UC-16: TICKET TYPES + SALES MANAGER
   Path: organizers/tickets.php
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

/* ---------- AUTH GUARD ---------- */
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'organizer') {
    header('Location: login.php');
    exit;
}
$organizerID = (int)$_SESSION['user_id'];

/* ---------- SELECT EVENT ---------- */
$eventID = (int)($_GET['event'] ?? 0);
if (!$eventID) { header('Location: my_events.php'); exit; }

/* ---------- VERIFY OWNERSHIP ---------- */
$stmt = $conn->prepare(
    "SELECT e.EventID, e.EventName, e.EventDate, e.StartTime, e.EndTime, e.Location
     FROM Events e
     JOIN EventOrganizers eo ON eo.EventID = e.EventID
     WHERE e.EventID = ? AND eo.OrganizerID = ?"
);
$stmt->bind_param('ii', $eventID, $organizerID);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$event) {
    $_SESSION['flash_error'] = "Event not found or access denied.";
    header('Location: my_events.php');
    exit;
}

/* ---------- AUTO-CREATE TABLES IF MISSING ---------- */
try {
    $conn->query(
        "CREATE TABLE IF NOT EXISTS TicketTypes (
            TicketTypeID  INT AUTO_INCREMENT PRIMARY KEY,
            EventID       INT NOT NULL,
            TicketName    VARCHAR(100) NOT NULL,
            Price         DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            QuantityTotal INT NOT NULL DEFAULT 0,
            QuantitySold  INT NOT NULL DEFAULT 0,
            Description   TEXT,
            SaleStart     DATETIME,
            SaleEnd       DATETIME,
            IsActive      TINYINT(1) DEFAULT 1,
            CreatedAt     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_tt_event FOREIGN KEY (EventID)
                REFERENCES Events(EventID) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS Tickets (
            TicketID      INT AUTO_INCREMENT PRIMARY KEY,
            TicketCode    VARCHAR(50) NOT NULL UNIQUE,
            TicketTypeID  INT NOT NULL,
            ParticipantID INT NOT NULL,
            EventID       INT NOT NULL,
            Quantity      INT NOT NULL DEFAULT 1,
            TotalPrice    DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            Status        ENUM('reserved','paid','cancelled','used') DEFAULT 'reserved',
            IssuedAt      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PaidAt        DATETIME,
            UsedAt        DATETIME,
            CONSTRAINT fk_tk_type FOREIGN KEY (TicketTypeID)
                REFERENCES TicketTypes(TicketTypeID) ON DELETE CASCADE,
            CONSTRAINT fk_tk_participant FOREIGN KEY (ParticipantID)
                REFERENCES Participants(ParticipantID) ON DELETE CASCADE,
            CONSTRAINT fk_tk_event FOREIGN KEY (EventID)
                REFERENCES Events(EventID) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $conn->query(
        "CREATE TABLE IF NOT EXISTS Payments (
            PaymentID   INT AUTO_INCREMENT PRIMARY KEY,
            TicketID    INT NOT NULL,
            Amount      DECIMAL(10,2) NOT NULL,
            Method      ENUM('cash','card','gcash','paymaya','bank','other') DEFAULT 'cash',
            ReferenceNo VARCHAR(100),
            Status      ENUM('pending','completed','refunded','failed') DEFAULT 'pending',
            PaidAt      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_pay_ticket FOREIGN KEY (TicketID)
                REFERENCES Tickets(TicketID) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
} catch (mysqli_sql_exception $e) { /* ignore */ }

/* ---------- FLASH ---------- */
$success = $_SESSION['flash_success'] ?? '';
$error   = $_SESSION['flash_error']   ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);
$errors = [];

/* ============================================================
   HANDLE POST
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    /* ---------- UC-15: ADD TICKET TYPE ---------- */
    if ($action === 'add_ticket_type') {
        $name  = trim($_POST['TicketName']     ?? '');
        $price = (float)($_POST['Price']       ?? 0);
        $qty   = (int)($_POST['QuantityTotal'] ?? 0);
        $desc  = trim($_POST['Description']    ?? '');

        if ($name === '') $errors[] = "Ticket name is required.";
        if ($price < 0)   $errors[] = "Price cannot be negative.";
        if ($qty <= 0)    $errors[] = "Quantity must be greater than 0.";

        if (empty($errors)) {
            $stmt = $conn->prepare(
                "INSERT INTO TicketTypes
                 (EventID, TicketName, Price, QuantityTotal, Description)
                 VALUES (?, ?, ?, ?, ?)"
            );
            $stmt->bind_param('isdss', $eventID, $name, $price, $qty, $desc);
            $stmt->execute();
            $stmt->close();

            $_SESSION['flash_success'] = "Ticket type \"$name\" created!";
            header("Location: tickets.php?event=$eventID");
            exit;
        }
    }

    /* ---------- UC-15: UPDATE TICKET TYPE ---------- */
    if ($action === 'update_ticket_type') {
        $tid   = (int)($_POST['TicketTypeID']  ?? 0);
        $name  = trim($_POST['TicketName']     ?? '');
        $price = (float)($_POST['Price']       ?? 0);
        $qty   = (int)($_POST['QuantityTotal'] ?? 0);
        $desc  = trim($_POST['Description']    ?? '');

        $chk = $conn->prepare(
            "SELECT tt.QuantitySold FROM TicketTypes tt
             WHERE tt.TicketTypeID = ? AND tt.EventID = ?"
        );
        $chk->bind_param('ii', $tid, $eventID);
        $chk->execute();
        $row = $chk->get_result()->fetch_assoc();
        $chk->close();

        if (!$row) {
            $errors[] = "Ticket type not found.";
        } else {
            if ($name === '')  $errors[] = "Ticket name is required.";
            if ($price < 0)    $errors[] = "Price cannot be negative.";
            if ($qty < (int)$row['QuantitySold']) {
                $errors[] = "Quantity cannot be less than sold ({$row['QuantitySold']}).";
            }

            if (empty($errors)) {
                $stmt = $conn->prepare(
                    "UPDATE TicketTypes
                     SET TicketName = ?, Price = ?, QuantityTotal = ?, Description = ?
                     WHERE TicketTypeID = ?"
                );
                $stmt->bind_param('sdssi', $name, $price, $qty, $desc, $tid);
                $stmt->execute();
                $stmt->close();

                $_SESSION['flash_success'] = "Ticket type updated!";
                header("Location: tickets.php?event=$eventID");
                exit;
            }
        }
    }

    /* ---------- UC-15: DELETE TICKET TYPE ---------- */
    if ($action === 'delete_ticket_type') {
        $tid = (int)($_POST['TicketTypeID'] ?? 0);

        $chk = $conn->prepare(
            "SELECT QuantitySold FROM TicketTypes
             WHERE TicketTypeID = ? AND EventID = ?"
        );
        $chk->bind_param('ii', $tid, $eventID);
        $chk->execute();
        $row = $chk->get_result()->fetch_assoc();
        $chk->close();

        if (!$row) {
            $errors[] = "Ticket type not found.";
        } elseif ((int)$row['QuantitySold'] > 0) {
            $errors[] = "Cannot delete — tickets already sold.";
        } else {
            $stmt = $conn->prepare("DELETE FROM TicketTypes WHERE TicketTypeID = ?");
            $stmt->bind_param('i', $tid);
            $stmt->execute();
            $stmt->close();

            $_SESSION['flash_success'] = "Ticket type deleted.";
            header("Location: tickets.php?event=$eventID");
            exit;
        }
    }

    /* ---------- UC-16: SELL TICKET ---------- */
    if ($action === 'sell_ticket') {
        $tid    = (int)($_POST['TicketTypeID']  ?? 0);
        $pid    = (int)($_POST['ParticipantID'] ?? 0);
        $qty    = max(1, (int)($_POST['Quantity'] ?? 1));
        $method = $_POST['Method'] ?? 'cash';
        $refNo  = trim($_POST['ReferenceNo'] ?? '');
        $status = $_POST['Status'] ?? 'paid';

        if (!$tid || !$pid) $errors[] = "Choose a ticket type and participant.";
        if ($qty > 100)     $errors[] = "Maximum 100 tickets per sale.";

        if (empty($errors)) {
            try {
                $conn->begin_transaction();

                /* Fetch ticket type */
                $stmt = $conn->prepare(
                    "SELECT TicketTypeID, TicketName, Price,
                            QuantityTotal, QuantitySold
                     FROM TicketTypes
                     WHERE TicketTypeID = ? AND EventID = ? AND IsActive = 1"
                );
                $stmt->bind_param('ii', $tid, $eventID);
                $stmt->execute();
                $tt = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$tt) throw new Exception("Ticket type not found or inactive.");

                $remaining = (int)$tt['QuantityTotal'] - (int)$tt['QuantitySold'];
                if ($qty > $remaining) {
                    throw new Exception("Only $remaining ticket(s) left for \"{$tt['TicketName']}\".");
                }

                /* Verify participant */
                $stmt = $conn->prepare(
                    "SELECT ParticipantID FROM Participants WHERE ParticipantID = ?"
                );
                $stmt->bind_param('i', $pid);
                $stmt->execute();
                if (!$stmt->get_result()->fetch_assoc()) {
                    $stmt->close();
                    throw new Exception("Participant not found.");
                }
                $stmt->close();

                /* Generate unique ticket code */
                $code = 'TKT-' . strtoupper(bin2hex(random_bytes(5)));
                $totalPrice = (float)$tt['Price'] * $qty;

                /* Insert ticket */
                $paidAt = $status === 'paid' ? date('Y-m-d H:i:s') : null;
                $stmt = $conn->prepare(
                    "INSERT INTO Tickets
                     (TicketCode, TicketTypeID, ParticipantID, EventID,
                      Quantity, TotalPrice, Status, PaidAt)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->bind_param('siiiidss',
                    $code, $tid, $pid, $eventID,
                    $qty, $totalPrice, $status, $paidAt);
                $stmt->execute();
                $newTicketID = $stmt->insert_id;
                $stmt->close();

                /* Increment sold count */
                $stmt = $conn->prepare(
                    "UPDATE TicketTypes
                     SET QuantitySold = QuantitySold + ?
                     WHERE TicketTypeID = ?"
                );
                $stmt->bind_param('ii', $qty, $tid);
                $stmt->execute();
                $stmt->close();

                /* Record payment */
                if ($status === 'paid' && $totalPrice > 0) {
                    $stmt = $conn->prepare(
                        "INSERT INTO Payments
                         (TicketID, Amount, Method, ReferenceNo, Status)
                         VALUES (?, ?, ?, ?, 'completed')"
                    );
                    $stmt->bind_param('idss', $newTicketID, $totalPrice, $method, $refNo);
                    $stmt->execute();
                    $stmt->close();
                }

                /* Auto-register in EventParticipants */
                $stmt = $conn->prepare(
                    "INSERT IGNORE INTO EventParticipants (EventID, ParticipantID)
                     VALUES (?, ?)"
                );
                $stmt->bind_param('ii', $eventID, $pid);
                $stmt->execute();
                $stmt->close();

                $conn->commit();

                $_SESSION['flash_success'] =
                    "Ticket issued! Code: <strong>" .
                    htmlspecialchars($code) . "</strong> " .
                    "({$qty} × " . htmlspecialchars($tt['TicketName']) . ")";

                header("Location: tickets.php?event=$eventID");
                exit;

            } catch (Exception $e) {
                $conn->rollback();
                $errors[] = "Sale failed: " . $e->getMessage();
            } catch (mysqli_sql_exception $e) {
                $conn->rollback();
                $errors[] = "DB error: " . $e->getMessage();
            }
        }
    }

    /* ---------- UC-16: CANCEL / REFUND ---------- */
    if ($action === 'cancel_ticket') {
        $ticketID = (int)($_POST['TicketID'] ?? 0);

        try {
            $conn->begin_transaction();

            $stmt = $conn->prepare(
                "SELECT t.TicketID, t.TicketTypeID, t.Quantity,
                        t.TotalPrice, t.Status
                 FROM Tickets t
                 WHERE t.TicketID = ? AND t.EventID = ?"
            );
            $stmt->bind_param('ii', $ticketID, $eventID);
            $stmt->execute();
            $tk = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$tk)                     throw new Exception("Ticket not found.");
            if ($tk['Status'] === 'cancelled') throw new Exception("Already cancelled.");

            /* Mark cancelled */
            $stmt = $conn->prepare(
                "UPDATE Tickets SET Status = 'cancelled' WHERE TicketID = ?"
            );
            $stmt->bind_param('i', $ticketID);
            $stmt->execute();
            $stmt->close();

            /* Reduce sold count */
            $stmt = $conn->prepare(
                "UPDATE TicketTypes
                 SET QuantitySold = GREATEST(0, QuantitySold - ?)
                 WHERE TicketTypeID = ?"
            );
            $stmt->bind_param('ii', $tk['Quantity'], $tk['TicketTypeID']);
            $stmt->execute();
            $stmt->close();

            /* Record refund */
            if ($tk['Status'] === 'paid' && (float)$tk['TotalPrice'] > 0) {
                $neg = -1 * (float)$tk['TotalPrice'];
                $stmt = $conn->prepare(
                    "INSERT INTO Payments
                     (TicketID, Amount, Method, Status)
                     VALUES (?, ?, 'other', 'refunded')"
                );
                $stmt->bind_param('id', $ticketID, $neg);
                $stmt->execute();
                $stmt->close();
            }

            $conn->commit();
            $_SESSION['flash_success'] = "Ticket cancelled and refund recorded.";
            header("Location: tickets.php?event=$eventID");
            exit;

        } catch (Exception $e) {
            $conn->rollback();
            $errors[] = $e->getMessage();
        }
    }
}

/* ============================================================
   LOAD DATA
   ============================================================ */

/* Ticket types */
$stmt = $conn->prepare(
    "SELECT TicketTypeID, TicketName, Price, QuantityTotal, QuantitySold, Description
     FROM TicketTypes
     WHERE EventID = ?
     ORDER BY Price DESC, TicketName"
);
$stmt->bind_param('i', $eventID);
$stmt->execute();
$ticketTypes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* Recent tickets */
$stmt = $conn->prepare(
    "SELECT t.TicketID, t.TicketCode, t.Quantity, t.TotalPrice, t.Status,
            t.IssuedAt, t.PaidAt,
            tt.TicketName, tt.Price,
            p.FirstName, p.LastName, p.Email
     FROM Tickets t
     JOIN TicketTypes tt ON tt.TicketTypeID = t.TicketTypeID
     JOIN Participants p ON p.ParticipantID = t.ParticipantID
     WHERE t.EventID = ?
     ORDER BY t.IssuedAt DESC
     LIMIT 40"
);
$stmt->bind_param('i', $eventID);
$stmt->execute();
$tickets = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* Participants list for dropdown */
$participants = $conn->query(
    "SELECT ParticipantID, FirstName, LastName, Email
     FROM Participants ORDER BY FirstName, LastName"
)->fetch_all(MYSQLI_ASSOC);

/* Summary */
$stmt = $conn->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN t.Status IN ('paid','used')
                          THEN t.Quantity END), 0) AS TotalSold,
        COALESCE(SUM(CASE WHEN t.Status IN ('paid','used')
                          THEN t.TotalPrice END), 0) AS GrossRevenue,
        COALESCE(SUM(CASE WHEN t.Status = 'cancelled' THEN 1 END), 0) AS CancelledCount,
        COALESCE(SUM(CASE WHEN t.Status = 'reserved' THEN 1 END), 0) AS ReservedCount
     FROM Tickets t
     WHERE t.EventID = ?"
);
$stmt->bind_param('i', $eventID);
$stmt->execute();
$summary = $stmt->get_result()->fetch_assoc();
$stmt->close();

/* Capacity */
$capacityTotal = 0;
$capacitySold  = 0;
foreach ($ticketTypes as $tt) {
    $capacityTotal += (int)$tt['QuantityTotal'];
    $capacitySold  += (int)$tt['QuantitySold'];
}
$capacityPct = $capacityTotal > 0
    ? round(($capacitySold / $capacityTotal) * 100) : 0;

/* ============================================================
   RENDER
   ============================================================ */
$pageTitle = 'Tickets · ' . $event['EventName'];
$activeNav = 'my_events';
include __DIR__ . '/partials/header.php';
?>

<!-- ============ PAGE HEADER ============ -->
<div class="page-header">
    <div>
        <div class="breadcrumb">
            <a href="dashboard.php">Dashboard</a> /
            <a href="my_events.php">My Events</a> / Tickets
        </div>
        <h2>🎟️ Manage Tickets</h2>
        <p>
            <strong><?= htmlspecialchars($event['EventName']) ?></strong> ·
            <?= date('M d, Y', strtotime($event['EventDate'])) ?> ·
            <?= htmlspecialchars($event['Location']) ?>
        </p>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a href="my_events.php" class="btn btn-ghost">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round">
                <line x1="19" y1="12" x2="5" y2="12"/>
                <polyline points="12 19 5 12 12 5"/>
            </svg>
            Back
        </a>
        <a href="tickets_export.php?event=<?= $eventID ?>"
           class="btn btn-ghost">
            📥 Export CSV
        </a>
        <button class="btn btn-primary" onclick="openModal('sellTicketModal')">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                 stroke-linecap="round" stroke-linejoin="round">
                <line x1="12" y1="5" x2="12" y2="19"/>
                <line x1="5" y1="12" x2="19" y2="12"/>
            </svg>
            Sell Ticket
        </button>
    </div>
</div>

<?php if ($success): ?>
    <div class="alert alert-success">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
             stroke-linecap="round" stroke-linejoin="round">
            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
            <polyline points="22 4 12 14.01 9 11.01"/>
        </svg>
        <div><?= $success ?></div>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-error">
        <div><?= htmlspecialchars($error) ?></div>
    </div>
<?php endif; ?>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <ul><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<!-- ============ STATS ============ -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));
            gap:16px;margin-bottom:24px;">
    <div class="card" style="padding:20px;">
        <div style="font-size:12px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;">
            Tickets Sold
        </div>
        <div style="font-size:28px;font-weight:800;">
            <?= (int)$summary['TotalSold'] ?>
        </div>
        <div style="font-size:12px;color:var(--muted);margin-top:4px;">
            of <?= $capacityTotal ?> capacity
        </div>
    </div>

    <div class="card" style="padding:20px;">
        <div style="font-size:12px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;">
            Gross Revenue
        </div>
        <div style="font-size:28px;font-weight:800;color:#059669;">
            ₱<?= number_format((float)$summary['GrossRevenue'], 2) ?>
        </div>
        <div style="font-size:12px;color:var(--muted);margin-top:4px;">
            from paid tickets
        </div>
    </div>

    <div class="card" style="padding:20px;">
        <div style="font-size:12px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;">
            Reserved
        </div>
        <div style="font-size:28px;font-weight:800;color:#d97706;">
            <?= (int)$summary['ReservedCount'] ?>
        </div>
        <div style="font-size:12px;color:var(--muted);margin-top:4px;">
            awaiting payment
        </div>
    </div>

    <div class="card" style="padding:20px;">
        <div style="font-size:12px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;">
            Cancelled
        </div>
        <div style="font-size:28px;font-weight:800;color:#dc2626;">
            <?= (int)$summary['CancelledCount'] ?>
        </div>
        <div style="font-size:12px;color:var(--muted);margin-top:4px;">
            refunded
        </div>
    </div>
</div>

<!-- ============ CAPACITY BAR ============ -->
<?php if ($capacityTotal > 0): ?>
    <div class="card" style="margin-bottom:24px;padding:20px;">
        <div style="display:flex;justify-content:space-between;align-items:center;
                    margin-bottom:10px;font-size:13.5px;font-weight:600;">
            <span>Overall capacity used</span>
            <span><?= $capacitySold ?> / <?= $capacityTotal ?> (<?= $capacityPct ?>%)</span>
        </div>
        <div style="height:10px;background:#e2e8f0;border-radius:5px;overflow:hidden;">
            <div style="height:100%;width:<?= $capacityPct ?>%;
                        background:linear-gradient(90deg,#6366f1,#ec4899);
                        border-radius:5px;transition:width 0.4s;"></div>
        </div>
    </div>
<?php endif; ?>

<!-- ============ TICKET TYPES ============ -->
<div class="card" style="margin-bottom:24px;">
    <div class="card-head">
        <h3>🎫 Ticket Types</h3>
        <button class="btn btn-ghost btn-sm" onclick="openTypeModal()">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                 stroke-linecap="round" stroke-linejoin="round"
                 style="width:14px;height:14px;">
                <line x1="12" y1="5" x2="12" y2="19"/>
                <line x1="5" y1="12" x2="19" y2="12"/>
            </svg>
            Add Ticket Type
        </button>
    </div>

    <?php if ($ticketTypes): ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Ticket</th>
                        <th>Price</th>
                        <th>Sold / Total</th>
                        <th>Remaining</th>
                        <th>Progress</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($ticketTypes as $tt):
                    $total     = (int)$tt['QuantityTotal'];
                    $sold      = (int)$tt['QuantitySold'];
                    $remaining = $total - $sold;
                    $pct       = $total > 0 ? round(($sold / $total) * 100) : 0;
                ?>
                    <tr>
                        <td>
                            <strong style="font-size:13.5px;">
                                <?= htmlspecialchars($tt['TicketName']) ?>
                            </strong>
                            <?php if ($tt['Description']): ?>
                                <div style="font-size:11.5px;color:var(--muted);
                                            margin-top:2px;">
                                    <?= htmlspecialchars($tt['Description']) ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong>₱<?= number_format((float)$tt['Price'], 2) ?></strong>
                        </td>
                        <td>
                            <strong><?= $sold ?></strong> / <?= $total ?>
                        </td>
                        <td>
                            <?php if ($remaining > 0): ?>
                                <span style="color:#059669;font-weight:700;">
                                    <?= $remaining ?>
                                </span>
                            <?php else: ?>
                                <span style="background:#fee2e2;color:#b91c1c;
                                             padding:2px 8px;border-radius:6px;
                                             font-size:11px;font-weight:700;">
                                    SOLD OUT
                                </span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="width:120px;height:6px;background:#e2e8f0;
                                        border-radius:3px;overflow:hidden;">
                                <div style="height:100%;width:<?= $pct ?>%;
                                            background:linear-gradient(90deg,#6366f1,#8b5cf6);
                                            border-radius:3px;"></div>
                            </div>
                            <div style="font-size:11px;color:var(--muted);
                                        margin-top:4px;"><?= $pct ?>%</div>
                        </td>
                        <td style="text-align:right;white-space:nowrap;">
                            <button class="btn btn-ghost btn-sm"
                                    onclick='openEditType(<?= json_encode($tt, JSON_HEX_APOS|JSON_HEX_QUOT) ?>)'>
                                ✏️
                            </button>
                            <form method="POST" style="display:inline;"
                                  onsubmit="return confirm('Delete this ticket type?');">
                                <input type="hidden" name="action" value="delete_ticket_type">
                                <input type="hidden" name="TicketTypeID"
                                       value="<?= (int)$tt['TicketTypeID'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm"
                                        <?= $sold > 0 ? 'disabled title="Cannot delete — tickets sold"' : '' ?>>
                                    🗑️
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 8a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4V8z"/>
            </svg>
            <p>No ticket types yet.<br>
               <a href="#" onclick="openTypeModal();return false;">
                   Add your first ticket type →
               </a></p>
        </div>
    <?php endif; ?>
</div>

<!-- ============ RECENT TICKETS ============ -->
<div class="card">
    <div class="card-head">
        <h3>🎟️ Recent Tickets Sold</h3>
        <span style="font-size:12px;color:var(--muted);">
            Last 40 tickets
        </span>
    </div>

    <?php if ($tickets): ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Participant</th>
                        <th>Ticket Type</th>
                        <th>Qty</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Issued</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($tickets as $tk):
                    $statusColors = [
                        'paid'      => ['#ecfdf5','#059669'],
                        'reserved'  => ['#fffbeb','#d97706'],
                        'used'      => ['#eef2ff','#4f46e5'],
                        'cancelled' => ['#fef2f2','#b91c1c'],
                    ];
                    [$bg, $fg] = $statusColors[$tk['Status']] ?? ['#f1f5f9','#64748b'];
                ?>
                    <tr>
                        <td>
                            <code style="font-size:11.5px;background:#f1f5f9;
                                         padding:2px 6px;border-radius:4px;
                                         font-weight:700;color:#6366f1;">
                                <?= htmlspecialchars($tk['TicketCode']) ?>
                            </code>
                        </td>
                        <td>
                            <strong><?= htmlspecialchars($tk['FirstName'] . ' ' . $tk['LastName']) ?></strong>
                            <div style="font-size:11.5px;color:var(--muted);">
                                <?= htmlspecialchars($tk['Email'] ?? '') ?>
                            </div>
                        </td>
                        <td><?= htmlspecialchars($tk['TicketName']) ?></td>
                        <td><?= (int)$tk['Quantity'] ?></td>
                        <td>
                            <strong>₱<?= number_format((float)$tk['TotalPrice'], 2) ?></strong>
                        </td>
                        <td>
                            <span style="background:<?= $bg ?>;color:<?= $fg ?>;
                                         padding:3px 9px;border-radius:20px;
                                         font-size:10.5px;font-weight:800;
                                         text-transform:uppercase;">
                                <?= htmlspecialchars($tk['Status']) ?>
                            </span>
                        </td>
                        <td style="font-size:12px;color:var(--muted);white-space:nowrap;">
                            <?= date('M d, g:i A', strtotime($tk['IssuedAt'])) ?>
                        </td>
                        <td style="text-align:right;white-space:nowrap;">
                            <a href="ticket_print.php?id=<?= (int)$tk['TicketID'] ?>"
                               target="_blank"
                               class="btn btn-ghost btn-sm" title="Print ticket">
                                🖨️
                            </a>
                            <?php if ($tk['Status'] !== 'cancelled'): ?>
                                <form method="POST" style="display:inline;"
                                      onsubmit="return confirm('Cancel and refund this ticket?');">
                                    <input type="hidden" name="action" value="cancel_ticket">
                                    <input type="hidden" name="TicketID"
                                           value="<?= (int)$tk['TicketID'] ?>">
                                    <button class="btn btn-danger btn-sm" type="submit">
                                        Cancel
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 8a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4V8z"/>
            </svg>
            <p>No tickets sold yet.<br>
               <a href="#" onclick="openModal('sellTicketModal');return false;">
                   Sell your first ticket →
               </a></p>
        </div>
    <?php endif; ?>
</div>

<!-- ============================================================
     MODAL: Add / Edit Ticket Type
     ============================================================ -->
<div id="addTypeModal" class="modal-backdrop" style="display:none;">
    <div class="modal">
        <div class="modal-head">
            <h3 id="typeModalTitle">Add Ticket Type</h3>
            <button class="modal-close" onclick="closeModal('addTypeModal')">×</button>
        </div>
        <form method="POST" id="typeForm">
            <input type="hidden" name="action" value="add_ticket_type" id="typeAction">
            <input type="hidden" name="TicketTypeID" id="typeID">

            <div class="form-group">
                <label class="field-label">Ticket Name <span class="req">*</span></label>
                <input type="text" name="TicketName" id="typeName" maxlength="100" required
                       placeholder="e.g. VIP, Regular, Early Bird">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="field-label">Price (₱) <span class="req">*</span></label>
                    <input type="number" name="Price" id="typePrice" min="0"
                           step="0.01" required value="0">
                </div>
                <div class="form-group">
                    <label class="field-label">Quantity <span class="req">*</span></label>
                    <input type="number" name="QuantityTotal" id="typeQty" min="1"
                           required value="100">
                </div>
            </div>

            <div class="form-group">
                <label class="field-label">Description (optional)</label>
                <textarea name="Description" id="typeDesc" maxlength="500"
                          rows="3" placeholder="Short description..."></textarea>
            </div>

            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" class="btn btn-ghost"
                        onclick="closeModal('addTypeModal')">Cancel</button>
                <button type="submit" class="btn btn-primary" id="typeSubmitBtn">
                    Save
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ============================================================
     MODAL: Sell Ticket
     ============================================================ -->
<div id="sellTicketModal" class="modal-backdrop" style="display:none;">
    <div class="modal">
        <div class="modal-head">
            <h3>Sell Ticket</h3>
            <button class="modal-close" onclick="closeModal('sellTicketModal')">×</button>
        </div>

        <?php if (empty($ticketTypes) || empty($participants)): ?>
            <div class="alert alert-warning">
                <div>
                    <?php if (empty($ticketTypes)): ?>
                        You need at least one ticket type first.
                    <?php endif; ?>
                    <?php if (empty($participants)): ?>
                        No participants exist yet.
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <form method="POST" id="sellForm">
                <input type="hidden" name="action" value="sell_ticket">

                <div class="form-group">
                    <label class="field-label">Ticket Type <span class="req">*</span></label>
                    <select name="TicketTypeID" id="sellType" required>
                        <option value="">— Choose —</option>
                        <?php foreach ($ticketTypes as $tt):
                            $rem = (int)$tt['QuantityTotal'] - (int)$tt['QuantitySold'];
                        ?>
                            <option value="<?= (int)$tt['TicketTypeID'] ?>"
                                    data-price="<?= (float)$tt['Price'] ?>"
                                    data-remaining="<?= $rem ?>"
                                    <?= $rem <= 0 ? 'disabled' : '' ?>>
                                <?= htmlspecialchars($tt['TicketName']) ?>
                                — ₱<?= number_format((float)$tt['Price'], 2) ?>
                                (<?= $rem ?> left)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="field-label">Participant <span class="req">*</span></label>
                    <select name="ParticipantID" required>
                        <option value="">— Choose —</option>
                        <?php foreach ($participants as $p): ?>
                            <option value="<?= (int)$p['ParticipantID'] ?>">
                                <?= htmlspecialchars($p['FirstName'] . ' ' . $p['LastName']) ?>
                                <?= $p['Email'] ? ' · ' . htmlspecialchars($p['Email']) : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="field-label">Quantity <span class="req">*</span></label>
                        <input type="number" name="Quantity" id="sellQty" min="1"
                               value="1" required>
                        <div class="field-help" id="sellQtyHelp"></div>
                    </div>
                    <div class="form-group">
                        <label class="field-label">Total (₱)</label>
                        <input type="text" id="sellTotal" readonly
                               style="background:#f1f5f9;font-weight:700;">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="field-label">Payment Method</label>
                        <select name="Method">
                            <option value="cash">Cash</option>
                            <option value="card">Card</option>
                            <option value="gcash">GCash</option>
                            <option value="paymaya">PayMaya</option>
                            <option value="bank">Bank Transfer</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="field-label">Status</label>
                        <select name="Status">
                            <option value="paid">Paid (record payment)</option>
                            <option value="reserved">Reserved (pay later)</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label class="field-label">Reference No. (optional)</label>
                    <input type="text" name="ReferenceNo" maxlength="100"
                           placeholder="e.g. GCash ref #">
                </div>

                <div style="display:flex;gap:10px;justify-content:flex-end;">
                    <button type="button" class="btn btn-ghost"
                            onclick="closeModal('sellTicketModal')">Cancel</button>
                    <button type="submit" class="btn btn-success">
                        ✅ Issue Ticket
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- ============================================================
     MODAL STYLES
     ============================================================ -->
<style>
    .modal-backdrop {
        position: fixed; inset: 0;
        background: rgba(15,23,42,0.7);
        backdrop-filter: blur(6px);
        display: flex; align-items: center; justify-content: center;
        padding: 20px; z-index: 999;
        animation: fadeIn 0.25s ease;
    }
    @keyframes fadeIn { from { opacity: 0 } to { opacity: 1 } }

    .modal {
        background: #fff;
        border-radius: 18px;
        padding: 26px 28px 24px;
        width: 100%; max-width: 520px;
        max-height: 92vh; overflow-y: auto;
        box-shadow: 0 30px 60px -12px rgba(0,0,0,0.5);
        animation: popIn 0.3s cubic-bezier(0.34,1.56,0.64,1);
    }
    @keyframes popIn {
        from { opacity: 0; transform: scale(0.9) translateY(20px); }
        to   { opacity: 1; transform: scale(1) translateY(0); }
    }

    .modal-head {
        display: flex; align-items: center; justify-content: space-between;
        margin-bottom: 20px;
    }
    .modal-head h3 { font-size: 18px; font-weight: 800; }

    .modal-close {
        background: none; border: none;
        font-size: 24px; line-height: 1;
        color: var(--muted); cursor: pointer;
        padding: 4px 10px; border-radius: 8px;
        transition: 0.2s;
    }
    .modal-close:hover { background: var(--bg); color: var(--danger); }

    @media (max-width: 520px) {
        .modal { padding: 20px; border-radius: 14px; }
    }
</style>

<!-- ============================================================
     JS
     ============================================================ -->
<script>
/* ---------- MODAL HELPERS ---------- */
function openModal(id) {
    document.getElementById(id).style.display = 'flex';
    document.body.style.overflow = 'hidden';
}
function closeModal(id) {
    document.getElementById(id).style.display = 'none';
    document.body.style.overflow = '';
}
document.querySelectorAll('.modal-backdrop').forEach(bd => {
    bd.addEventListener('click', e => {
        if (e.target === bd) closeModal(bd.id);
    });
});
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        document.querySelectorAll('.modal-backdrop').forEach(bd => {
            if (bd.style.display === 'flex') closeModal(bd.id);
        });
    }
});

/* ---------- ADD TICKET TYPE (fresh open) ---------- */
function openTypeModal() {
    document.getElementById('typeModalTitle').textContent = 'Add Ticket Type';
    document.getElementById('typeAction').value = 'add_ticket_type';
    document.getElementById('typeID').value     = '';
    document.getElementById('typeForm').reset();
    document.getElementById('typeSubmitBtn').textContent = 'Save';
    openModal('addTypeModal');
}

/* ---------- EDIT TICKET TYPE ---------- */
function openEditType(tt) {
    document.getElementById('typeModalTitle').textContent = 'Edit Ticket Type';
    document.getElementById('typeAction').value = 'update_ticket_type';
    document.getElementById('typeID').value     = tt.TicketTypeID;
    document.getElementById('typeName').value   = tt.TicketName;
    document.getElementById('typePrice').value  = tt.Price;
    document.getElementById('typeQty').value    = tt.QuantityTotal;
    document.getElementById('typeDesc').value   = tt.Description || '';
    document.getElementById('typeSubmitBtn').textContent = 'Save Changes';
    openModal('addTypeModal');
}

/* ---------- LIVE TOTAL CALCULATOR ---------- */
const sellType = document.getElementById('sellType');
const sellQty  = document.getElementById('sellQty');
const sellTot  = document.getElementById('sellTotal');
const sellHelp = document.getElementById('sellQtyHelp');

function updateTotal() {
    const opt = sellType.options[sellType.selectedIndex];
    if (!opt || !opt.dataset.price) {
        sellTot.value = '0.00';
        sellQty.max   = '';
        sellHelp.textContent = '';
        return;
    }
    const price     = parseFloat(opt.dataset.price) || 0;
    const remaining = parseInt(opt.dataset.remaining) || 0;
    const qty       = Math.max(1, parseInt(sellQty.value) || 1);

    sellQty.max = remaining;
    sellHelp.textContent = `${remaining} available`;

    sellTot.value = (price * qty).toFixed(2);
}
if (sellType) {
    sellType.addEventListener('change', updateTotal);
    sellQty.addEventListener('input', updateTotal);
    updateTotal();
}
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>