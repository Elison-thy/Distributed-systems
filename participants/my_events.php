<?php
/* ============================================================
   PC-12: MY EVENTS (attended + upcoming)
   Path: participants/my_events.php
   ============================================================ */
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'participant') {
    header('Location: login.php');
    exit;
}
$participantID = (int)$_SESSION['user_id'];

$stmt = $conn->prepare(
    "SELECT e.EventID, e.EventName, e.EventDate, e.StartTime, e.Location,
            (SELECT COUNT(*) FROM Tickets t
             WHERE t.EventID = e.EventID AND t.ParticipantID = ?
               AND t.Status IN ('paid','reserved','used')) AS MyTickets,
            (SELECT f.Rating FROM EventFeedback f
             WHERE f.EventID = e.EventID AND f.ParticipantID = ? LIMIT 1) AS MyRating
     FROM Events e
     JOIN EventParticipants ep ON ep.EventID = e.EventID
     WHERE ep.ParticipantID = ?
     ORDER BY e.EventDate DESC"
);
$stmt->bind_param('iii', $participantID, $participantID, $participantID);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$today = strtotime('today');
$upcoming = $awaiting = $attended = [];
foreach ($rows as $r) {
    $evTs = strtotime($r['EventDate']);
    if ($evTs >= $today) {
        $upcoming[] = $r;
    } elseif ($r['MyRating']) {
        $attended[] = $r;
    } else {
        $awaiting[] = $r;
    }
}

$pageTitle = 'My Events';
$activeNav = 'my_events';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <h2>📅 My Events</h2>
        <p>All events you've joined</p>
    </div>
</div>

<?php
$renderCard = function($ev, $showFeedbackBtn = false) { ?>
    <div style="background:#fff;border-radius:14px;padding:18px;
                box-shadow:0 1px 3px rgba(0,0,0,0.04),0 8px 24px -12px rgba(0,0,0,0.08);
                display:flex;gap:16px;align-items:center;flex-wrap:wrap;">
        <div style="width:56px;height:56px;border-radius:12px;
                    background:linear-gradient(135deg,#fce7f3,#ede9fe);
                    display:flex;align-items:center;justify-content:center;
                    color:#ec4899;font-weight:800;font-size:22px;flex-shrink:0;">
            <?= htmlspecialchars(strtoupper(substr($ev['EventName'],0,1))) ?>
        </div>
        <div style="flex:1;min-width:200px;">
            <strong style="font-size:15px;display:block;margin-bottom:4px;">
                <?= htmlspecialchars($ev['EventName']) ?>
            </strong>
            <div style="font-size:12.5px;color:var(--muted);display:flex;
                        flex-direction:column;gap:3px;">
                <span>📅 <?= date('M d, Y', strtotime($ev['EventDate'])) ?>
                       · 🕐 <?= date('g:i A', strtotime($ev['StartTime'])) ?></span>
                <span>📍 <?= htmlspecialchars($ev['Location']) ?></span>
            </div>
        </div>
        <div style="display:flex;flex-direction:column;gap:8px;align-items:flex-end;">
            <?php if ($ev['MyTickets']): ?>
                <span style="background:#ecfdf5;color:#059669;padding:3px 10px;
                             border-radius:8px;font-size:11px;font-weight:800;">
                    🎟️ <?= (int)$ev['MyTickets'] ?> ticket<?= $ev['MyTickets'] == 1 ? '' : 's' ?>
                </span>
            <?php endif; ?>
            <?php if ($ev['MyRating']): ?>
                <span style="color:#f59e0b;font-size:13px;">
                    <?= str_repeat('★', (int)$ev['MyRating']) ?>
                    <?= str_repeat('☆', 5 - (int)$ev['MyRating']) ?>
                </span>
            <?php endif; ?>

            <div style="display:flex;gap:6px;">
                <a href="event_details.php?id=<?= (int)$ev['EventID'] ?>"
                   class="btn btn-ghost btn-sm">View</a>
                <?php if ($showFeedbackBtn): ?>
                    <a href="feedback.php?event=<?= (int)$ev['EventID'] ?>"
                       class="btn btn-primary btn-sm">⭐ Rate</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php }; ?>

<!-- Upcoming -->
<h3 style="font-size:16px;font-weight:800;margin-bottom:12px;
           display:flex;align-items:center;gap:8px;">
    🟢 Upcoming (<?= count($upcoming) ?>)
</h3>
<?php if ($upcoming): ?>
    <div style="display:grid;gap:12px;margin-bottom:28px;">
        <?php foreach ($upcoming as $ev) $renderCard($ev, false); ?>
    </div>
<?php else: ?>
    <div class="card" style="margin-bottom:24px;padding:20px;">
        <div style="text-align:center;color:var(--muted);font-size:13.5px;">
            No upcoming events.
        </div>
    </div>
<?php endif; ?>

<!-- Awaiting feedback -->
<h3 style="font-size:16px;font-weight:800;margin-bottom:12px;
           display:flex;align-items:center;gap:8px;">
    ⏰ Awaiting Your Feedback (<?= count($awaiting) ?>)
</h3>
<?php if ($awaiting): ?>
    <div style="display:grid;gap:12px;margin-bottom:28px;">
        <?php foreach ($awaiting as $ev) $renderCard($ev, true); ?>
    </div>
<?php else: ?>
    <div class="card" style="margin-bottom:24px;padding:20px;">
        <div style="text-align:center;color:var(--muted);font-size:13.5px;">
            Nothing pending — nice work! ⭐
        </div>
    </div>
<?php endif; ?>

<!-- Attended -->
<h3 style="font-size:16px;font-weight:800;margin-bottom:12px;
           display:flex;align-items:center;gap:8px;">
    ⚪ Attended (<?= count($attended) ?>)
</h3>
<?php if ($attended): ?>
    <div style="display:grid;gap:12px;">
        <?php foreach ($attended as $ev) $renderCard($ev, false); ?>
    </div>
<?php else: ?>
    <div class="card" style="padding:20px;">
        <div style="text-align:center;color:var(--muted);font-size:13.5px;">
            No attended events yet.
        </div>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/partials/footer.php'; ?>