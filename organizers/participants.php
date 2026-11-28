<?php
/* ============================================================
   UC-10: VIEW PARTICIPANTS FOR AN EVENT
   Path: organizers/participants.php
   Features:
     • List all participants who registered for the event
     • Search by name / email / contact
     • Filter by ticket status (paid, reserved, used, cancelled)
     • Show tickets held + total spent per participant
     • Export list as CSV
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
if (!$eventID) {
    header('Location: my_events.php');
    exit;
}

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

/* ---------- FLASH ---------- */
$success = $_SESSION['flash_success'] ?? '';
$error   = $_SESSION['flash_error']   ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

/* ============================================================
   HANDLE: MANUAL CHECK-IN / UNDO CHECK-IN
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'check_in' || $action === 'undo_check_in') {
        $ticketID = (int)($_POST['TicketID'] ?? 0);

        try {
            /* Verify ticket belongs to this event */
            $chk = $conn->prepare(
                "SELECT TicketID, Status
                 FROM Tickets
                 WHERE TicketID = ? AND EventID = ?"
            );
            $chk->bind_param('ii', $ticketID, $eventID);
            $chk->execute();
            $tk = $chk->get_result()->fetch_assoc();
            $chk->close();

            if (!$tk) {
                throw new Exception("Ticket not found.");
            }

            if ($action === 'check_in') {
                if ($tk['Status'] === 'cancelled') {
                    throw new Exception("Cannot check in a cancelled ticket.");
                }
                if ($tk['Status'] === 'used') {
                    throw new Exception("Already checked in.");
                }
                $stmt = $conn->prepare(
                    "UPDATE Tickets
                     SET Status = 'used', UsedAt = NOW()
                     WHERE TicketID = ?"
                );
                $stmt->bind_param('i', $ticketID);
                $stmt->execute();
                $stmt->close();
                $_SESSION['flash_success'] = "Participant checked in!";
            } else {
                if ($tk['Status'] !== 'used') {
                    throw new Exception("Ticket is not checked in.");
                }
                $stmt = $conn->prepare(
                    "UPDATE Tickets
                     SET Status = 'paid', UsedAt = NULL
                     WHERE TicketID = ?"
                );
                $stmt->bind_param('i', $ticketID);
                $stmt->execute();
                $stmt->close();
                $_SESSION['flash_success'] = "Check-in undone.";
            }
        } catch (Exception $e) {
            $_SESSION['flash_error'] = $e->getMessage();
        } catch (mysqli_sql_exception $e) {
            $_SESSION['flash_error'] = "DB error: " . $e->getMessage();
        }

        header("Location: participants.php?event=$eventID");
        exit;
    }
}

/* ============================================================
   LOAD PARTICIPANTS + TICKETS
   ============================================================ */

/* Get all participants registered for this event */
$stmt = $conn->prepare(
    "SELECT DISTINCT
            p.ParticipantID, p.FirstName, p.LastName, p.Email, p.ContactNumber,
            ep.RegisteredAt
     FROM Participants p
     JOIN EventParticipants ep ON ep.ParticipantID = p.ParticipantID
     WHERE ep.EventID = ?
     ORDER BY ep.RegisteredAt DESC"
);
$stmt->bind_param('i', $eventID);
$stmt->execute();
$participants = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* Fetch their tickets for this event */
$ticketsByParticipant = [];
$statsByParticipant   = [];

if (!empty($participants)) {
    $pids = array_column($participants, 'ParticipantID');
    $in   = implode(',', array_fill(0, count($pids), '?'));
    $t    = str_repeat('i', count($pids));

    $stmt = $conn->prepare(
        "SELECT t.TicketID, t.TicketCode, t.Quantity, t.TotalPrice,
                t.Status, t.IssuedAt, t.UsedAt,
                t.ParticipantID,
                tt.TicketName, tt.Price
         FROM Tickets t
         JOIN TicketTypes tt ON tt.TicketTypeID = t.TicketTypeID
         WHERE t.EventID = ? AND t.ParticipantID IN ($in)
         ORDER BY t.IssuedAt DESC"
    );
    $stmt->bind_param('i' . $t, $eventID, ...$pids);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    /* Group by participant */
    foreach ($rows as $r) {
        $pid = (int)$r['ParticipantID'];

        if (!isset($ticketsByParticipant[$pid])) {
            $ticketsByParticipant[$pid] = [];
            $statsByParticipant[$pid] = [
                'total_tickets' => 0,
                'total_spent'   => 0.0,
                'checked_in'    => false,
                'has_paid'      => false,
                'has_reserved'  => false,
                'has_cancelled' => false,
            ];
        }

        $ticketsByParticipant[$pid][] = $r;
        $statsByParticipant[$pid]['total_tickets'] += (int)$r['Quantity'];

        if (in_array($r['Status'], ['paid', 'used'], true)) {
            $statsByParticipant[$pid]['total_spent'] += (float)$r['TotalPrice'];
            $statsByParticipant[$pid]['has_paid'] = true;
        }
        if ($r['Status'] === 'reserved')  $statsByParticipant[$pid]['has_reserved']  = true;
        if ($r['Status'] === 'cancelled') $statsByParticipant[$pid]['has_cancelled'] = true;
        if ($r['Status'] === 'used')      $statsByParticipant[$pid]['checked_in']    = true;
    }
}

/* ============================================================
   SEARCH + FILTER
   ============================================================ */
$q      = trim($_GET['q'] ?? '');
$filter = $_GET['filter'] ?? 'all';  // all | paid | reserved | used | cancelled | checked_in

/* Apply filters in PHP (small dataset, simpler than another SQL pass) */
$filtered = array_filter($participants, function ($p) use ($q, $filter, $statsByParticipant) {
    $pid = (int)$p['ParticipantID'];

    /* Text search */
    if ($q !== '') {
        $haystack = strtolower(
            $p['FirstName'] . ' ' . $p['LastName'] . ' ' .
            ($p['Email'] ?? '') . ' ' . ($p['ContactNumber'] ?? '')
        );
        if (strpos($haystack, strtolower($q)) === false) return false;
    }

    /* Status filter */
    $st = $statsByParticipant[$pid] ?? null;
    if ($filter === 'all') return true;
    if ($filter === 'checked_in' && $st && $st['checked_in']) return true;
    if ($filter === 'paid'      && $st && $st['has_paid']) return true;
    if ($filter === 'reserved'  && $st && $st['has_reserved']) return true;
    if ($filter === 'cancelled' && $st && $st['has_cancelled']) return true;
    return false;
});
$filtered = array_values($filtered);

/* ============================================================
   OVERALL STATS
   ============================================================ */
$totalParticipants = count($participants);
$totalTickets      = 0;
$totalRevenue      = 0.0;
$totalCheckedIn    = 0;

foreach ($statsByParticipant as $s) {
    $totalTickets += $s['total_tickets'];
    $totalRevenue += $s['total_spent'];
    if ($s['checked_in']) $totalCheckedIn++;
}

$checkInPct = $totalParticipants > 0
    ? round(($totalCheckedIn / $totalParticipants) * 100) : 0;

/* ============================================================
   RENDER
   ============================================================ */
$pageTitle = 'Participants · ' . $event['EventName'];
$activeNav = 'my_events';
include __DIR__ . '/partials/header.php';
?>

<!-- ============ PAGE HEADER ============ -->
<div class="page-header">
    <div>
        <div class="breadcrumb">
            <a href="dashboard.php">Dashboard</a> /
            <a href="my_events.php">My Events</a> / Participants
        </div>
        <h2>👥 Participants</h2>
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
        <a href="participants_export.php?event=<?= $eventID ?>"
           class="btn btn-primary">
            📥 Export CSV
        </a>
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
        <div><?= htmlspecialchars($error) ?></div>
    </div>
<?php endif; ?>

<!-- ============ STATS ============ -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));
            gap:16px;margin-bottom:24px;">
    <div class="card" style="padding:20px;">
        <div style="font-size:12px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;">
            👥 Participants
        </div>
        <div style="font-size:28px;font-weight:800;">
            <?= number_format($totalParticipants) ?>
        </div>
    </div>

    <div class="card" style="padding:20px;">
        <div style="font-size:12px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;">
            🎟️ Tickets Sold
        </div>
        <div style="font-size:28px;font-weight:800;">
            <?= number_format($totalTickets) ?>
        </div>
    </div>

    <div class="card" style="padding:20px;">
        <div style="font-size:12px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;">
            💰 Revenue
        </div>
        <div style="font-size:28px;font-weight:800;color:#059669;">
            ₱<?= number_format($totalRevenue, 2) ?>
        </div>
    </div>

    <div class="card" style="padding:20px;">
        <div style="font-size:12px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;">
            ✅ Checked In
        </div>
        <div style="font-size:28px;font-weight:800;color:#6366f1;">
            <?= $totalCheckedIn ?> / <?= $totalParticipants ?>
        </div>
        <div style="font-size:12px;color:var(--muted);margin-top:4px;">
            <?= $checkInPct ?>% attendance
        </div>
    </div>
</div>

<!-- ============ ATTENDANCE BAR ============ -->
<?php if ($totalParticipants > 0): ?>
    <div class="card" style="margin-bottom:24px;padding:20px;">
        <div style="display:flex;justify-content:space-between;align-items:center;
                    margin-bottom:10px;font-size:13.5px;font-weight:600;">
            <span>Attendance progress</span>
            <span><?= $totalCheckedIn ?> / <?= $totalParticipants ?> (<?= $checkInPct ?>%)</span>
        </div>
        <div style="height:10px;background:#e2e8f0;border-radius:5px;overflow:hidden;">
            <div style="height:100%;width:<?= $checkInPct ?>%;
                        background:linear-gradient(90deg,#10b981,#059669);
                        border-radius:5px;transition:width 0.4s;"></div>
        </div>
    </div>
<?php endif; ?>

<!-- ============ FILTERS ============ -->
<form method="GET" class="card" style="margin-bottom:20px;padding:18px;">
    <input type="hidden" name="event" value="<?= $eventID ?>">
    <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
        <div style="flex:1;min-width:220px;">
            <input type="text" name="q"
                   placeholder="Search name, email, or contact..."
                   value="<?= htmlspecialchars($q) ?>">
        </div>
        <select name="filter" style="width:auto;min-width:170px;">
            <option value="all"        <?= $filter==='all'        ?'selected':'' ?>>All Participants</option>
            <option value="paid"       <?= $filter==='paid'       ?'selected':'' ?>>Has Paid Tickets</option>
            <option value="reserved"   <?= $filter==='reserved'   ?'selected':'' ?>>Has Reserved</option>
            <option value="checked_in" <?= $filter==='checked_in' ?'selected':'' ?>>Checked In</option>
            <option value="cancelled"  <?= $filter==='cancelled'  ?'selected':'' ?>>Has Cancellations</option>
        </select>
        <button type="submit" class="btn btn-primary">🔍 Filter</button>
        <?php if ($q !== '' || $filter !== 'all'): ?>
            <a href="participants.php?event=<?= $eventID ?>"
               class="btn btn-ghost">Reset</a>
        <?php endif; ?>
    </div>
</form>

<!-- ============ PARTICIPANTS TABLE ============ -->
<?php if ($filtered): ?>
    <div class="card">
        <div class="card-head">
            <h3>
                📋 Participant List
                <span style="font-size:12px;color:var(--muted);font-weight:600;
                             margin-left:8px;">
                    (<?= count($filtered) ?> shown)
                </span>
            </h3>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Participant</th>
                        <th>Contact</th>
                        <th>Tickets</th>
                        <th>Total Spent</th>
                        <th>Status</th>
                        <th>Registered</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($filtered as $p):
                    $pid     = (int)$p['ParticipantID'];
                    $stats   = $statsByParticipant[$pid] ?? null;
                    $tickets = $ticketsByParticipant[$pid] ?? [];
                    $initials = strtoupper(substr($p['FirstName'], 0, 1) . substr($p['LastName'], 0, 1));
                ?>
                    <tr>
                        <!-- Participant -->
                        <td>
                            <div style="display:flex;gap:12px;align-items:center;">
                                <div style="width:42px;height:42px;border-radius:12px;
                                            background:linear-gradient(135deg,#e0e7ff,#c7d2fe);
                                            display:flex;align-items:center;
                                            justify-content:center;color:#6366f1;
                                            font-weight:800;font-size:14px;
                                            flex-shrink:0;">
                                    <?= htmlspecialchars($initials) ?>
                                </div>
                                <div style="min-width:0;">
                                    <strong style="display:block;font-size:13.5px;
                                                   white-space:nowrap;overflow:hidden;
                                                   text-overflow:ellipsis;max-width:220px;">
                                        <?= htmlspecialchars($p['FirstName'] . ' ' . $p['LastName']) ?>
                                    </strong>
                                    <span style="font-size:11.5px;color:var(--muted);">
                                        ID #<?= $pid ?>
                                    </span>
                                </div>
                            </div>
                        </td>

                        <!-- Contact -->
                        <td>
                            <?php if ($p['Email']): ?>
                                <div style="font-size:12.5px;">✉️
                                    <?= htmlspecialchars($p['Email']) ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($p['ContactNumber']): ?>
                                <div style="font-size:12.5px;color:var(--muted);">
                                    📞 <?= htmlspecialchars($p['ContactNumber']) ?>
                                </div>
                            <?php endif; ?>
                        </td>

                        <!-- Tickets -->
                        <td>
                            <?php if ($tickets): ?>
                                <div style="display:flex;flex-direction:column;gap:3px;">
                                    <?php foreach (array_slice($tickets, 0, 3) as $tk): ?>
                                        <div style="font-size:12px;">
                                            <code style="background:#f1f5f9;padding:2px 6px;
                                                         border-radius:4px;font-size:10.5px;
                                                         font-weight:700;color:#6366f1;">
                                                <?= htmlspecialchars($tk['TicketCode']) ?>
                                            </code>
                                            <span style="color:var(--muted);">
                                                ×<?= (int)$tk['Quantity'] ?>
                                            </span>
                                        </div>
                                    <?php endforeach; ?>
                                    <?php if (count($tickets) > 3): ?>
                                        <span style="font-size:11px;color:var(--muted);">
                                            + <?= count($tickets) - 3 ?> more
                                        </span>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span style="color:var(--muted);font-size:12px;">
                                    No tickets
                                </span>
                            <?php endif; ?>
                        </td>

                        <!-- Total spent -->
                        <td>
                            <strong style="color:#059669;font-size:14px;">
                                ₱<?= number_format($stats['total_spent'] ?? 0, 2) ?>
                            </strong>
                        </td>

                        <!-- Status -->
                        <td>
                            <div style="display:flex;flex-wrap:wrap;gap:4px;">
                                <?php if ($stats['checked_in'] ?? false): ?>
                                    <span style="background:#eef2ff;color:#4f46e5;
                                                 padding:2px 8px;border-radius:20px;
                                                 font-size:10px;font-weight:800;
                                                 text-transform:uppercase;">
                                        ✓ Checked In
                                    </span>
                                <?php endif; ?>
                                <?php if ($stats['has_paid'] ?? false): ?>
                                    <span style="background:#ecfdf5;color:#059669;
                                                 padding:2px 8px;border-radius:20px;
                                                 font-size:10px;font-weight:800;
                                                 text-transform:uppercase;">
                                        Paid
                                    </span>
                                <?php endif; ?>
                                <?php if ($stats['has_reserved'] ?? false): ?>
                                    <span style="background:#fffbeb;color:#d97706;
                                                 padding:2px 8px;border-radius:20px;
                                                 font-size:10px;font-weight:800;
                                                 text-transform:uppercase;">
                                        Reserved
                                    </span>
                                <?php endif; ?>
                                <?php if ($stats['has_cancelled'] ?? false): ?>
                                    <span style="background:#fef2f2;color:#b91c1c;
                                                 padding:2px 8px;border-radius:20px;
                                                 font-size:10px;font-weight:800;
                                                 text-transform:uppercase;">
                                        Cancelled
                                    </span>
                                <?php endif; ?>
                            </div>
                        </td>

                        <!-- Registered -->
                        <td style="font-size:12px;color:var(--muted);white-space:nowrap;">
                            <?= date('M d, Y', strtotime($p['RegisteredAt'])) ?>
                        </td>

                        <!-- Actions -->
                        <td style="text-align:right;white-space:nowrap;">
                            <?php
                                /* Find the primary ticket for check-in */
                                $primaryTicket = null;
                                foreach ($tickets as $t) {
                                    if (in_array($t['Status'], ['paid','reserved','used'], true)) {
                                        $primaryTicket = $t;
                                        break;
                                    }
                                }
                            ?>
                            <?php if ($primaryTicket): ?>
                                <?php if ($primaryTicket['Status'] === 'used'): ?>
                                    <form method="POST" style="display:inline;"
                                          onsubmit="return confirm('Undo check-in?');">
                                        <input type="hidden" name="action" value="undo_check_in">
                                        <input type="hidden" name="TicketID"
                                               value="<?= (int)$primaryTicket['TicketID'] ?>">
                                        <button class="btn btn-ghost btn-sm" type="submit">
                                            ↩ Undo
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <form method="POST" style="display:inline;"
                                          onsubmit="return confirm('Check in this participant?');">
                                        <input type="hidden" name="action" value="check_in">
                                        <input type="hidden" name="TicketID"
                                               value="<?= (int)$primaryTicket['TicketID'] ?>">
                                        <button class="btn btn-success btn-sm" type="submit">
                                            ✓ Check In
                                        </button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>

                            <?php if ($tickets): ?>
                                <a href="ticket_print.php?id=<?= (int)$tickets[0]['TicketID'] ?>"
                                   target="_blank"
                                   class="btn btn-ghost btn-sm" title="Print ticket">
                                    🖨️
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else: ?>
    <div class="card">
        <div class="empty" style="padding:56px 20px;">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                 stroke-linecap="round" stroke-linejoin="round"
                 style="width:64px;height:64px;color:#cbd5e1;margin-bottom:16px;">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                <circle cx="9" cy="7" r="4"/>
                <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
            </svg>
            <h3 style="font-size:18px;font-weight:800;color:var(--text);
                       margin-bottom:8px;">
                <?php if ($q !== '' || $filter !== 'all'): ?>
                    No participants match your filter
                <?php else: ?>
                    No participants yet
                <?php endif; ?>
            </h3>
            <p style="max-width:400px;margin:0 auto 20px;line-height:1.6;">
                <?php if ($q !== '' || $filter !== 'all'): ?>
                    Try adjusting your search or clearing the filters.
                <?php else: ?>
                    Once participants register or buy tickets for this event,
                    they will appear here.
                <?php endif; ?>
            </p>
            <?php if ($q !== '' || $filter !== 'all'): ?>
                <a href="participants.php?event=<?= $eventID ?>"
                   class="btn btn-primary">
                    Clear Filters
                </a>
            <?php else: ?>
                <a href="tickets.php?event=<?= $eventID ?>"
                   class="btn btn-primary">
                    🎟️ Sell a Ticket
                </a>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/partials/footer.php'; ?>