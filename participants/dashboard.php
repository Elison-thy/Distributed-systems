<?php
/* ============================================================
   PC-04 / PC-05: PARTICIPANT DASHBOARD
   Path: participants/dashboard.php
   ============================================================ */
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'participant') {
    header('Location: login.php');
    exit;
}
$participantID = (int)$_SESSION['user_id'];

/* ---------- Quick stats ---------- */
$stats = ['tickets' => 0, 'upcoming' => 0, 'avg_rating' => 0, 'unread' => 0];

// Tickets owned
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS c FROM Tickets
     WHERE ParticipantID = ? AND Status IN ('paid','used','reserved')"
);
$stmt->bind_param('i', $participantID);
$stmt->execute();
$stats['tickets'] = (int)$stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

// Upcoming events
$stmt = $conn->prepare(
    "SELECT COUNT(DISTINCT e.EventID) AS c
     FROM Events e
     JOIN EventParticipants ep ON ep.EventID = e.EventID
     WHERE ep.ParticipantID = ? AND e.EventDate >= CURDATE()"
);
$stmt->bind_param('i', $participantID);
$stmt->execute();
$stats['upcoming'] = (int)$stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

// Average rating given
$stmt = $conn->prepare(
    "SELECT COALESCE(AVG(Rating), 0) AS r FROM EventFeedback
     WHERE ParticipantID = ?"
);
$stmt->bind_param('i', $participantID);
$stmt->execute();
$stats['avg_rating'] = round((float)$stmt->get_result()->fetch_assoc()['r'], 1);
$stmt->close();

// Unread notifications
try {
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS c
         FROM Notifications n
         JOIN EventParticipants ep ON ep.EventID = n.EventID
         WHERE ep.ParticipantID = ? AND n.IsRead = 0"
    );
    $stmt->bind_param('i', $participantID);
    $stmt->execute();
    $stats['unread'] = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
} catch (mysqli_sql_exception $e) { /* fallback */ }

/* ---------- My next event ---------- */
$stmt = $conn->prepare(
    "SELECT e.EventID, e.EventName, e.EventDate, e.StartTime, e.Location,
            (SELECT MIN(t.IssuedAt) FROM Tickets t
             WHERE t.EventID = e.EventID AND t.ParticipantID = ?
               AND t.Status IN ('paid','reserved')) AS TicketIssued
     FROM Events e
     JOIN EventParticipants ep ON ep.EventID = e.EventID
     WHERE ep.ParticipantID = ? AND e.EventDate >= CURDATE()
     ORDER BY e.EventDate ASC LIMIT 1"
);
$stmt->bind_param('ii', $participantID, $participantID);
$stmt->execute();
$nextEvent = $stmt->get_result()->fetch_assoc();
$stmt->close();

/* ---------- Featured events (upcoming, with Hot/Featured sticker) ---------- */
$featured = $conn->query(
    "SELECT DISTINCT e.EventID, e.EventName, e.EventDate, e.StartTime, e.Location,
            (SELECT MIN(tt.Price) FROM TicketTypes tt WHERE tt.EventID = e.EventID) AS MinPrice,
            (SELECT GROUP_CONCAT(DISTINCT s.IconEmoji, ' ', s.StickerName SEPARATOR ',')
             FROM EventStickers es JOIN Stickers s ON s.StickerID = es.StickerID
             WHERE es.EventID = e.EventID) AS Stickers
     FROM Events e
     JOIN EventStickers es ON es.EventID = e.EventID
     JOIN Stickers s ON s.StickerID = es.StickerID
     WHERE e.EventDate >= CURDATE()
       AND s.StickerName IN ('Hot','Featured','New')
     ORDER BY e.EventDate ASC LIMIT 6"
)->fetch_all(MYSQLI_ASSOC);

/* ---------- Events this week ---------- */
$weekEnd = date('Y-m-d', strtotime('sunday this week'));
$weekStart = date('Y-m-d');
$stmt = $conn->prepare(
    "SELECT e.EventID, e.EventName, e.EventDate, e.StartTime, e.Location
     FROM Events e
     WHERE e.EventDate BETWEEN ? AND ?
     ORDER BY e.EventDate, e.StartTime LIMIT 5"
);
$stmt->bind_param('ss', $weekStart, $weekEnd);
$stmt->execute();
$weekEvents = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* ---------- Recent notifications ---------- */
try {
    $stmt = $conn->prepare(
        "SELECT n.Message, n.Timestamp, n.IsRead, e.EventName, e.EventID
         FROM Notifications n
         JOIN Events e ON e.EventID = n.EventID
         JOIN EventParticipants ep ON ep.EventID = e.EventID
         WHERE ep.ParticipantID = ?
         ORDER BY n.Timestamp DESC LIMIT 5"
    );
    $stmt->bind_param('i', $participantID);
    $stmt->execute();
    $notifs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $e) { $notifs = []; }

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <h2>Hey, <?= htmlspecialchars($_SESSION['user_name']) ?> 👋</h2>
        <p>Discover what's happening around you.</p>
    </div>
    <a href="events.php" class="btn btn-primary">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
             stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
        </svg>
        Browse Events
    </a>
</div>

<!-- Stats -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));
            gap:16px;margin-bottom:24px;">
    <div class="card" style="padding:22px;">
        <div style="font-size:12px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;">
            🎟️ My Tickets
        </div>
        <div style="font-size:30px;font-weight:800;"><?= $stats['tickets'] ?></div>
    </div>
    <div class="card" style="padding:22px;">
        <div style="font-size:12px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;">
            📅 Upcoming
        </div>
        <div style="font-size:30px;font-weight:800;"><?= $stats['upcoming'] ?></div>
    </div>
    <div class="card" style="padding:22px;">
        <div style="font-size:12px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;">
            ⭐ Avg Rating
        </div>
        <div style="font-size:30px;font-weight:800;">
            <?= $stats['avg_rating'] ?: '—' ?>
        </div>
    </div>
    <div class="card" style="padding:22px;">
        <div style="font-size:12px;color:var(--muted);font-weight:700;
                    text-transform:uppercase;letter-spacing:0.5px;margin-bottom:8px;">
            🔔 Notifications
        </div>
        <div style="font-size:30px;font-weight:800;
                    color:<?= $stats['unread'] > 0 ? 'var(--danger)' : 'inherit' ?>;">
            <?= $stats['unread'] ?>
        </div>
    </div>
</div>

<!-- Next event hero -->
<?php if ($nextEvent): ?>
    <div class="card" style="margin-bottom:24px;padding:0;overflow:hidden;">
        <div style="background:linear-gradient(135deg,#ec4899,#8b5cf6);
                    padding:28px;color:#fff;position:relative;">
            <div style="font-size:12px;text-transform:uppercase;letter-spacing:1px;
                        font-weight:800;opacity:0.9;margin-bottom:6px;">
                🎯 Your Next Event
            </div>
            <h3 style="font-size:22px;font-weight:800;margin-bottom:8px;
                       letter-spacing:-0.5px;">
                <?= htmlspecialchars($nextEvent['EventName']) ?>
            </h3>
            <div style="display:flex;gap:16px;flex-wrap:wrap;font-size:13.5px;
                        opacity:0.95;">
                <span>📅 <?= date('l, M d, Y', strtotime($nextEvent['EventDate'])) ?></span>
                <span>🕐 <?= date('g:i A', strtotime($nextEvent['StartTime'])) ?></span>
                <span>📍 <?= htmlspecialchars($nextEvent['Location']) ?></span>
            </div>
            <a href="event_details.php?id=<?= (int)$nextEvent['EventID'] ?>"
               style="display:inline-block;margin-top:18px;padding:10px 20px;
                      background:rgba(255,255,255,0.2);backdrop-filter:blur(10px);
                      border-radius:10px;color:#fff;text-decoration:none;
                      font-weight:700;font-size:13.5px;transition:0.2s;
                      border:1.5px solid rgba(255,255,255,0.3);"
               onmouseover="this.style.background='rgba(255,255,255,0.3)'"
               onmouseout="this.style.background='rgba(255,255,255,0.2)'">
               View Details →
            </a>
        </div>
    </div>
<?php endif; ?>

<!-- Featured events -->
<?php if ($featured): ?>
    <div class="card" style="margin-bottom:24px;">
        <div class="card-head">
            <h3>🔥 Featured Events</h3>
            <a href="events.php" style="font-size:12.5px;color:var(--primary);
                                        text-decoration:none;font-weight:700;">
                See all →
            </a>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));
                    gap:16px;">
            <?php foreach ($featured as $ev): ?>
                <a href="event_details.php?id=<?= (int)$ev['EventID'] ?>"
                   style="text-decoration:none;color:inherit;
                          border:1.5px solid var(--border);border-radius:14px;
                          padding:18px;transition:0.25s;display:block;"
                   onmouseover="this.style.borderColor='#ec4899';this.style.transform='translateY(-4px)';this.style.boxShadow='0 15px 30px -12px rgba(236,72,153,0.3)'"
                   onmouseout="this.style.borderColor='';this.style.transform='';this.style.boxShadow=''">
                    <?php if ($ev['Stickers']): ?>
                        <div style="font-size:11px;color:#ec4899;font-weight:800;
                                    margin-bottom:8px;"><?= htmlspecialchars($ev['Stickers']) ?></div>
                    <?php endif; ?>
                    <strong style="display:block;font-size:14.5px;margin-bottom:8px;
                                   line-height:1.3;">
                        <?= htmlspecialchars($ev['EventName']) ?>
                    </strong>
                    <div style="font-size:12.5px;color:var(--muted);margin-bottom:4px;">
                        📅 <?= date('M d, Y', strtotime($ev['EventDate'])) ?>
                    </div>
                    <div style="font-size:12.5px;color:var(--muted);margin-bottom:12px;">
                        📍 <?= htmlspecialchars($ev['Location']) ?>
                    </div>
                    <?php if ($ev['MinPrice'] !== null): ?>
                        <div style="font-size:13px;font-weight:800;color:#059669;">
                            From ₱<?= number_format((float)$ev['MinPrice'], 2) ?>
                        </div>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<!-- Two columns: Week + Notifications -->
<div style="display:grid;grid-template-columns:1.2fr 1fr;gap:20px;">
    <!-- This week -->
    <div class="card">
        <div class="card-head"><h3>📅 This Week</h3></div>
        <?php if ($weekEvents): ?>
            <?php foreach ($weekEvents as $we): ?>
                <div style="display:flex;gap:14px;padding:12px;background:#f8fafc;
                            border-radius:12px;border-left:4px solid #ec4899;
                            margin-bottom:10px;">
                    <div style="text-align:center;background:#fff;border-radius:8px;
                                padding:6px 10px;box-shadow:0 2px 6px rgba(0,0,0,0.05);
                                flex-shrink:0;">
                        <div style="font-size:16px;font-weight:800;">
                            <?= date('d', strtotime($we['EventDate'])) ?>
                        </div>
                        <div style="font-size:9.5px;color:var(--muted);font-weight:700;
                                    text-transform:uppercase;">
                            <?= date('M', strtotime($we['EventDate'])) ?>
                        </div>
                    </div>
                    <div style="min-width:0;">
                        <strong style="display:block;font-size:13.5px;
                                       margin-bottom:3px;white-space:nowrap;
                                       overflow:hidden;text-overflow:ellipsis;">
                            <?= htmlspecialchars($we['EventName']) ?>
                        </strong>
                        <span style="font-size:11.5px;color:var(--muted);">
                            🕐 <?= date('g:i A', strtotime($we['StartTime'])) ?> ·
                            <?= htmlspecialchars($we['Location']) ?>
                        </span>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="4" width="18" height="18" rx="2"/>
                    <line x1="16" y1="2" x2="16" y2="6"/>
                    <line x1="8" y1="2" x2="8" y2="6"/>
                    <line x1="3" y1="10" x2="21" y2="10"/>
                </svg>
                <p>No events this week.<br>
                   <a href="events.php">Browse upcoming events →</a></p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Recent notifications -->
    <div class="card">
        <div class="card-head">
            <h3>🔔 Recent Alerts</h3>
            <a href="notifications.php" style="font-size:12.5px;color:var(--primary);
                                                text-decoration:none;font-weight:700;">
                All →
            </a>
        </div>
        <?php if (!empty($notifs)): ?>
            <?php foreach ($notifs as $n): ?>
                <div style="display:flex;gap:12px;padding:12px;
                            border-radius:10px;background:
                            <?= $n['IsRead'] ? '#f8fafc' : '#fef3c7' ?>;margin-bottom:6px;">
                    <div style="width:34px;height:34px;border-radius:10px;
                                background:#fce7f3;color:#ec4899;display:flex;
                                align-items:center;justify-content:center;
                                flex-shrink:0;">
                        🔔
                    </div>
                    <div style="min-width:0;flex:1;">
                        <div style="font-size:13px;line-height:1.4;margin-bottom:4px;">
                            <?= htmlspecialchars($n['Message']) ?>
                        </div>
                        <small style="font-size:11px;color:var(--muted);">
                            <?= htmlspecialchars($n['EventName']) ?> ·
                            <?= date('M d, g:i A', strtotime($n['Timestamp'])) ?>
                        </small>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                    <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                </svg>
                <p>No notifications yet.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/partials/footer.php'; ?>