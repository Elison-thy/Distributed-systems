<?php
/* ============================================================
   UC-18: WEEKLY EVENTS CALENDAR
   Path: organizers/weekly.php
   Features:
     • View events grouped by week
     • Navigate prev / next week or jump to today
     • Click day to see that day's events
     • Weekly stats: event count, participants, tickets
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'organizer') {
    header('Location: login.php');
    exit;
}
$organizerID = (int)$_SESSION['user_id'];

/* ---------- WEEK NAVIGATION ---------- */
$weekParam = $_GET['week'] ?? 'this';   // 'this' | 'next' | 'prev' | YYYY-MM-DD
$baseDate  = match(true) {
    $weekParam === 'next' => strtotime('monday next week'),
    $weekParam === 'prev' => strtotime('monday last week'),
    $weekParam === 'this' => strtotime('monday this week'),
    preg_match('/^\d{4}-\d{2}-\d{2}$/', $weekParam)
                          => strtotime('monday this week', strtotime($weekParam)),
    default               => strtotime('monday this week'),
};

$weekStart = date('Y-m-d', $baseDate);
$weekEnd   = date('Y-m-d', strtotime('+6 days', $baseDate));
$weekNumber = (int)date('W', $baseDate);
$weekYear   = date('Y', $baseDate);

$prevWeek = date('Y-m-d', strtotime('-7 days', $baseDate));
$nextWeek = date('Y-m-d', strtotime('+7 days', $baseDate));

/* ---------- FETCH EVENTS FOR THE WEEK ---------- */
$stmt = $conn->prepare(
    "SELECT e.EventID, e.EventName, e.EventDate, e.StartTime, e.EndTime, e.Location,
            (SELECT COUNT(*) FROM EventParticipants ep
             WHERE ep.EventID = e.EventID) AS Participants,
            (SELECT COALESCE(SUM(t.Quantity), 0) FROM Tickets t
             WHERE t.EventID = e.EventID AND t.Status IN ('paid','used')) AS TicketsSold,
            (SELECT COALESCE(SUM(t.TotalPrice), 0) FROM Tickets t
             WHERE t.EventID = e.EventID AND t.Status IN ('paid','used')) AS Revenue
     FROM Events e
     JOIN EventOrganizers eo ON eo.EventID = e.EventID
     WHERE eo.OrganizerID = ? AND e.EventDate BETWEEN ? AND ?
     ORDER BY e.EventDate ASC, e.StartTime ASC"
);
$stmt->bind_param('iss', $organizerID, $weekStart, $weekEnd);
$stmt->execute();
$events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* ---------- ATTACH STICKERS ---------- */
$stickersByEvent = [];
if (!empty($events)) {
    $ids = array_column($events, 'EventID');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $t   = str_repeat('i', count($ids));
    $stmt = $conn->prepare(
        "SELECT es.EventID, s.IconEmoji, s.StickerName, s.ColorHex
         FROM EventStickers es
         JOIN Stickers s ON s.StickerID = es.StickerID
         WHERE es.EventID IN ($in)"
    );
    $stmt->bind_param($t, ...$ids);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $stickersByEvent[$r['EventID']][] = $r;
    }
    $stmt->close();
}

/* ---------- GROUP BY DAY ---------- */
$byDay = [];
for ($i = 0; $i < 7; $i++) {
    $day = date('Y-m-d', strtotime("+$i days", $baseDate));
    $byDay[$day] = [];
}
foreach ($events as $e) {
    if (isset($byDay[$e['EventDate']])) {
        $byDay[$e['EventDate']][] = $e;
    }
}

/* ---------- WEEKLY TOTALS ---------- */
$totals = ['events' => count($events), 'participants' => 0, 'tickets' => 0, 'revenue' => 0.0];
foreach ($events as $e) {
    $totals['participants'] += (int)$e['Participants'];
    $totals['tickets']      += (int)$e['TicketsSold'];
    $totals['revenue']      += (float)$e['Revenue'];
}

$pageTitle = 'Weekly Events';
$activeNav = 'weekly';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <div class="breadcrumb"><a href="dashboard.php">Dashboard</a> / Weekly Events</div>
        <h2>📅 Weekly Events</h2>
        <p>Week #<?= $weekNumber ?>, <?= $weekYear ?> · <?= count($events) ?> event<?= count($events) === 1 ? '' : 's' ?></p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <a href="?week=<?= $prevWeek ?>" class="btn btn-ghost">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round">
                <polyline points="15 18 9 12 15 6"/>
            </svg>
            Prev
        </a>
        <a href="?week=this" class="btn btn-primary">Today</a>
        <a href="?week=<?= $nextWeek ?>" class="btn btn-ghost">
            Next
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round">
                <polyline points="9 18 15 12 9 6"/>
            </svg>
        </a>
    </div>
</div>

<!-- Week range -->
<div style="background:linear-gradient(135deg,#eef2ff,#fce7f3);border-radius:14px;
            padding:16px 22px;margin-bottom:20px;display:flex;
            justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
    <div>
        <div style="font-size:11px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.8px;">
            Week Range
        </div>
        <div style="font-size:18px;font-weight:800;color:var(--text);
                    margin-top:4px;">
            <?= date('M d', strtotime($weekStart)) ?> —
            <?= date('M d, Y', strtotime($weekEnd)) ?>
        </div>
    </div>
    <div style="font-size:13px;color:var(--muted);font-weight:600;">
        📍 <?= date('l', strtotime($weekStart)) ?> → <?= date('l', strtotime($weekEnd)) ?>
    </div>
</div>

<!-- Weekly totals -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));
            gap:16px;margin-bottom:24px;">
    <div class="card" style="padding:18px;">
        <div style="font-size:11px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;">Events</div>
        <div style="font-size:26px;font-weight:800;margin-top:6px;">
            <?= $totals['events'] ?>
        </div>
    </div>
    <div class="card" style="padding:18px;">
        <div style="font-size:11px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;">Participants</div>
        <div style="font-size:26px;font-weight:800;margin-top:6px;">
            <?= $totals['participants'] ?>
        </div>
    </div>
    <div class="card" style="padding:18px;">
        <div style="font-size:11px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;">Tickets</div>
        <div style="font-size:26px;font-weight:800;margin-top:6px;">
            <?= $totals['tickets'] ?>
        </div>
    </div>
    <div class="card" style="padding:18px;">
        <div style="font-size:11px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;">Revenue</div>
        <div style="font-size:26px;font-weight:800;color:#059669;margin-top:6px;">
            ₱<?= number_format($totals['revenue'], 2) ?>
        </div>
    </div>
</div>

<!-- Week grid -->
<div style="display:grid;grid-template-columns:repeat(7,1fr);gap:12px;
            margin-bottom:24px;">
    <?php foreach ($byDay as $day => $dayEvents):
        $isToday  = $day === date('Y-m-d');
        $dayName  = date('D', strtotime($day));
        $dayNum   = date('d', strtotime($day));
        $count    = count($dayEvents);
    ?>
        <div class="day-column" style="background:#fff;border-radius:14px;
                                       overflow:hidden;
                                       border:2px solid
                                       <?= $isToday ? '#6366f1' : '#e2e8f0' ?>;
                                       box-shadow:<?= $isToday
                                           ? '0 8px 20px -8px rgba(99,102,241,0.4)'
                                           : '0 1px 3px rgba(0,0,0,0.04)' ?>;">
            <!-- Day header -->
            <div style="padding:12px;text-align:center;
                        background:<?= $isToday
                            ? 'linear-gradient(135deg,#6366f1,#8b5cf6)'
                            : '#f8fafc' ?>;
                        color:<?= $isToday ? '#fff' : 'var(--text)' ?>;">
                <div style="font-size:10.5px;font-weight:800;text-transform:uppercase;
                            letter-spacing:1px;opacity:<?= $isToday ? 0.9 : 0.6 ?>;">
                    <?= $dayName ?>
                </div>
                <div style="font-size:22px;font-weight:800;margin-top:2px;">
                    <?= $dayNum ?>
                </div>
                <?php if ($count > 0): ?>
                    <div style="font-size:10px;font-weight:700;margin-top:4px;
                                background:<?= $isToday
                                    ? 'rgba(255,255,255,0.25)'
                                    : '#eef2ff' ?>;
                                color:<?= $isToday ? '#fff' : '#6366f1' ?>;
                                padding:2px 8px;border-radius:10px;
                                display:inline-block;">
                        <?= $count ?> event<?= $count === 1 ? '' : 's' ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Day body -->
            <div style="padding:10px;min-height:120px;
                        display:flex;flex-direction:column;gap:6px;">
                <?php if ($dayEvents): ?>
                    <?php foreach ($dayEvents as $ev): ?>
                        <a href="edit_event.php?id=<?= (int)$ev['EventID'] ?>"
                           class="day-event"
                           title="<?= htmlspecialchars($ev['EventName']) ?>">
                            <div style="font-size:11px;font-weight:800;color:#6366f1;
                                        margin-bottom:3px;">
                                <?= date('g:i A', strtotime($ev['StartTime'])) ?>
                            </div>
                            <div style="font-size:11.5px;font-weight:700;
                                        line-height:1.3;margin-bottom:4px;
                                        display:-webkit-box;
                                        -webkit-line-clamp:2;
                                        -webkit-box-orient:vertical;
                                        overflow:hidden;">
                                <?= htmlspecialchars($ev['EventName']) ?>
                            </div>
                            <div style="font-size:10px;color:var(--muted);
                                        display:flex;gap:6px;flex-wrap:wrap;">
                                <span>👥 <?= (int)$ev['Participants'] ?></span>
                                <span>🎟️ <?= (int)$ev['TicketsSold'] ?></span>
                            </div>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div style="text-align:center;padding:16px 4px;color:#cbd5e1;
                                font-size:11px;font-weight:600;">
                        —
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Detailed list -->
<?php if ($events): ?>
    <div class="card">
        <div class="card-head">
            <h3>📋 This Week's Events</h3>
        </div>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Event</th>
                        <th>Date & Time</th>
                        <th>Participants</th>
                        <th>Tickets</th>
                        <th>Revenue</th>
                        <th>Stickers</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($events as $ev):
                    $stickers = $stickersByEvent[$ev['EventID']] ?? [];
                ?>
                    <tr>
                        <td>
                            <strong style="font-size:13.5px;">
                                <?= htmlspecialchars($ev['EventName']) ?>
                            </strong>
                            <div style="font-size:11.5px;color:var(--muted);">
                                📍 <?= htmlspecialchars($ev['Location']) ?>
                            </div>
                        </td>
                        <td>
                            <div style="font-weight:600;">
                                <?= date('D, M d', strtotime($ev['EventDate'])) ?>
                            </div>
                            <div style="font-size:11.5px;color:var(--muted);">
                                <?= date('g:i A', strtotime($ev['StartTime'])) ?> –
                                <?= date('g:i A', strtotime($ev['EndTime'])) ?>
                            </div>
                        </td>
                        <td><strong><?= (int)$ev['Participants'] ?></strong></td>
                        <td><strong><?= (int)$ev['TicketsSold'] ?></strong></td>
                        <td>
                            <strong style="color:#059669;">
                                ₱<?= number_format((float)$ev['Revenue'], 2) ?>
                            </strong>
                        </td>
                        <td>
                            <?php foreach ($stickers as $st): ?>
                                <span style="display:inline-flex;align-items:center;
                                             gap:4px;padding:3px 9px;border-radius:20px;
                                             font-size:10px;font-weight:800;color:#fff;
                                             background:<?= htmlspecialchars($st['ColorHex']) ?>;
                                             margin:2px;text-transform:uppercase;">
                                    <?= htmlspecialchars($st['IconEmoji']) ?>
                                    <?= htmlspecialchars($st['StickerName']) ?>
                                </span>
                            <?php endforeach; ?>
                        </td>
                        <td style="text-align:right;white-space:nowrap;">
                            <a href="edit_event.php?id=<?= (int)$ev['EventID'] ?>"
                               class="btn btn-ghost btn-sm">Edit</a>
                            <a href="tickets.php?event=<?= (int)$ev['EventID'] ?>"
                               class="btn btn-ghost btn-sm">🎟️</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php else: ?>
    <div class="card">
        <div class="empty" style="padding:50px 20px;">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                 stroke-linecap="round" stroke-linejoin="round"
                 style="width:60px;height:60px;color:#cbd5e1;margin-bottom:14px;">
                <rect x="3" y="4" width="18" height="18" rx="2"/>
                <line x1="16" y1="2" x2="16" y2="6"/>
                <line x1="8" y1="2" x2="8" y2="6"/>
                <line x1="3" y1="10" x2="21" y2="10"/>
            </svg>
            <h3 style="font-size:17px;font-weight:800;margin-bottom:8px;">
                No events this week
            </h3>
            <p style="margin-bottom:16px;">
                Try another week or create a new event.
            </p>
            <a href="create_event.php" class="btn btn-primary">+ Create Event</a>
        </div>
    </div>
<?php endif; ?>

<style>
    .day-event {
        display: block;
        padding: 8px 10px;
        border-radius: 8px;
        background: #f8fafc;
        border-left: 3px solid #6366f1;
        text-decoration: none;
        color: var(--text);
        transition: 0.2s;
    }
    .day-event:hover {
        background: #eef2ff;
        transform: translateX(2px);
    }

    @media (max-width: 900px) {
        div[style*="grid-template-columns:repeat(7,1fr)"] {
            grid-template-columns: repeat(2, 1fr) !important;
        }
    }
    @media (max-width: 520px) {
        div[style*="grid-template-columns:repeat(7,1fr)"] {
            grid-template-columns: 1fr !important;
        }
    }
</style>

<?php include __DIR__ . '/partials/footer.php'; ?>