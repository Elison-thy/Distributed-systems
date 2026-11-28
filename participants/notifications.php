<?php
/* ============================================================
   PC-13: NOTIFICATIONS FEED (FIXED)
   Path: participants/notifications.php
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

/* ---------- AUTH ---------- */
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'participant') {
    header('Location: login.php');
    exit;
}
$participantID = (int)$_SESSION['user_id'];

/* ============================================================
   POST ACTIONS
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    /* Mark all read */
    if ($action === 'mark_all') {
        try {
            $stmt = $conn->prepare(
                "UPDATE Notifications n
                 JOIN EventParticipants ep ON ep.EventID = n.EventID
                 SET n.IsRead = 1
                 WHERE ep.ParticipantID = ?"
            );
            $stmt->bind_param('i', $participantID);
            $stmt->execute();
            $stmt->close();
        } catch (mysqli_sql_exception $e) { /* ignore */ }
        header('Location: notifications.php');
        exit;
    }

    /* Mark one read */
    if ($action === 'mark_one') {
        $nid = (int)($_POST['NotificationID'] ?? 0);
        try {
            $stmt = $conn->prepare(
                "UPDATE Notifications SET IsRead = 1 WHERE NotificationID = ?"
            );
            $stmt->bind_param('i', $nid);
            $stmt->execute();
            $stmt->close();
        } catch (mysqli_sql_exception $e) { /* ignore */ }
        header('Location: notifications.php');
        exit;
    }
}

/* ============================================================
   FETCH NOTIFICATIONS — with full event info
   ============================================================ */
$notifs = [];

try {
    $stmt = $conn->prepare(
        "SELECT DISTINCT
                n.NotificationID,
                n.Message,
                n.Timestamp,
                n.IsRead,
                e.EventID,
                e.EventName,
                e.EventDate,
                e.StartTime,
                e.EndTime,
                e.Location,
                (SELECT MIN(tt.Price)
                 FROM TicketTypes tt
                 WHERE tt.EventID = e.EventID AND tt.IsActive = 1) AS MinPrice
         FROM Notifications n
         JOIN Events e ON e.EventID = n.EventID
         JOIN EventParticipants ep ON ep.EventID = e.EventID
         WHERE ep.ParticipantID = ?
         ORDER BY n.Timestamp DESC"
    );
    $stmt->bind_param('i', $participantID);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $notifs[] = $row;
    }
    $stmt->close();
} catch (mysqli_sql_exception $e) {
    // Notifications table might not exist yet — fallback to empty
    $notifs = [];
}

/* Count unread */
$unread = 0;
foreach ($notifs as $n) {
    if (empty($n['IsRead'])) $unread++;
}

$pageTitle = 'Notifications';
$activeNav = 'notifications';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <div class="breadcrumb"><a href="dashboard.php">Dashboard</a> / Notifications</div>
        <h2>🔔 Notifications</h2>
        <p>
            <?= count($notifs) ?> total ·
            <strong style="color:var(--danger);">
                <?= $unread ?> unread
            </strong>
        </p>
    </div>
    <?php if ($unread > 0): ?>
        <form method="POST" style="margin:0;">
            <input type="hidden" name="action" value="mark_all">
            <button class="btn btn-primary" type="submit">
                ✓ Mark all as read
            </button>
        </form>
    <?php endif; ?>
</div>

<?php if (!empty($notifs)): ?>
    <div class="card" style="padding:0;overflow:hidden;">
        <?php foreach ($notifs as $n):
            $isUnread = empty($n['IsRead']);
            $eventName = $n['EventName']  ?? 'Untitled Event';
            $eventDate = !empty($n['EventDate'])
                ? date('M d, Y', strtotime($n['EventDate']))
                : '—';
            $startTime = !empty($n['StartTime'])
                ? date('g:i A', strtotime($n['StartTime']))
                : '—';
            $location  = $n['Location']   ?? 'No location';
            $eventID   = (int)($n['EventID'] ?? 0);
            $minPrice  = $n['MinPrice']   ?? null;
            $ts        = !empty($n['Timestamp'])
                ? date('M d, Y g:i A', strtotime($n['Timestamp']))
                : '—';
        ?>
            <div style="display:flex;gap:14px;padding:18px 20px;
                        border-bottom:1px solid var(--border);
                        background:<?= $isUnread ? '#fef3c7' : '#fff' ?>;">
                <!-- Icon -->
                <div style="width:42px;height:42px;border-radius:12px;
                            background:<?= $isUnread ? '#fce7f3' : '#f1f5f9' ?>;
                            color:<?= $isUnread ? '#ec4899' : '#64748b' ?>;
                            display:flex;align-items:center;justify-content:center;
                            flex-shrink:0;font-size:18px;">🔔</div>

                <!-- Content -->
                <div style="flex:1;min-width:0;">
                    <p style="font-size:13.5px;line-height:1.5;margin-bottom:8px;
                              color:var(--text);font-weight:<?= $isUnread ? '600' : '500' ?>;">
                        <?= htmlspecialchars($n['Message'] ?? '') ?>
                    </p>

                    <div style="display:flex;gap:14px;flex-wrap:wrap;
                                font-size:11.5px;color:var(--muted);font-weight:600;">
                        <span>📅 <?= htmlspecialchars($eventName) ?></span>
                        <span>🗓️ <?= htmlspecialchars($eventDate) ?></span>
                        <span>🕐 <?= htmlspecialchars($startTime) ?></span>
                        <span>📍 <?= htmlspecialchars($location) ?></span>
                        <?php if ($minPrice !== null): ?>
                            <span>💰 From ₱<?= number_format((float)$minPrice, 2) ?></span>
                        <?php endif; ?>
                    </div>

                    <div style="font-size:11px;color:var(--muted);margin-top:6px;">
                        <?= htmlspecialchars($ts) ?>
                    </div>
                </div>

                <!-- Actions -->
                <div style="display:flex;flex-direction:column;gap:6px;
                            flex-shrink:0;">
                    <?php if ($eventID > 0): ?>
                        <a href="event_details.php?id=<?= $eventID ?>"
                           class="btn btn-ghost btn-sm">View</a>
                    <?php endif; ?>

                    <?php if ($isUnread): ?>
                        <form method="POST" style="margin:0;">
                            <input type="hidden" name="action" value="mark_one">
                            <input type="hidden" name="NotificationID"
                                   value="<?= (int)$n['NotificationID'] ?>">
                            <button class="btn btn-ghost btn-sm"
                                    style="width:100%;justify-content:center;
                                           font-size:11px;">
                                ✓ Read
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

<?php else: ?>
    <div class="card">
        <div class="empty" style="padding:60px 20px;">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
                 style="width:64px;height:64px;color:#cbd5e1;margin-bottom:14px;">
                <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
            </svg>
            <h3 style="font-size:18px;font-weight:800;color:var(--text);
                       margin-bottom:8px;">
                No notifications yet
            </h3>
            <p style="max-width:400px;margin:0 auto 20px;line-height:1.6;">
                When organizers send updates about events you've registered for,
                they'll appear here.
            </p>
            <a href="events.php" class="btn btn-primary">
                🔍 Browse Events
            </a>
        </div>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/partials/footer.php'; ?>