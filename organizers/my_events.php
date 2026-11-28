<?php
/* ============================================================
   UC-07: MY EVENTS
   Lists all events created by the logged-in organizer.
   Features: search, filter (upcoming/past), stickers, stats,
             quick actions (edit, tickets, stickers, participants,
             delete).
   Path: organizers/my_events.php
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

// ---------- AUTH GUARD ----------
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'organizer') {
    header('Location: login.php');
    exit;
}
$organizerID = (int)$_SESSION['user_id'];

// ---------- FLASH MESSAGES ----------
$success = $_SESSION['flash_success'] ?? '';
$error   = $_SESSION['flash_error']   ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

// ---------- FILTERS ----------
$q      = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? 'all';   // all | upcoming | past

// ---------- BUILD QUERY ----------
$sql = "SELECT e.EventID, e.EventName, e.EventDate, e.StartTime, e.EndTime,
               e.Location,
               (SELECT COUNT(*) FROM EventParticipants ep
                WHERE ep.EventID = e.EventID) AS Participants,
               (SELECT COALESCE(SUM(t.Quantity), 0) FROM Tickets t
                WHERE t.EventID = e.EventID) AS TicketsSold,
               (SELECT COALESCE(AVG(f.Rating), 0) FROM EventFeedback f
                WHERE f.EventID = e.EventID) AS AvgRating
        FROM Events e
        JOIN EventOrganizers eo ON eo.EventID = e.EventID
        WHERE eo.OrganizerID = ?";

$types  = 'i';
$params = [$organizerID];

if ($q !== '') {
    $sql   .= " AND (e.EventName LIKE ? OR e.Location LIKE ?)";
    $like   = "%$q%";
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
}

if ($status === 'upcoming') {
    $sql .= " AND e.EventDate >= CURDATE()";
} elseif ($status === 'past') {
    $sql .= " AND e.EventDate < CURDATE()";
}

$sql .= " ORDER BY e.EventDate DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ---------- FETCH STICKERS PER EVENT ----------
$stickersByEvent = [];
if (!empty($events)) {
    $ids = array_column($events, 'EventID');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $t   = str_repeat('i', count($ids));

    $stmt = $conn->prepare(
        "SELECT es.EventID, s.StickerName, s.IconEmoji, s.ColorHex
         FROM EventStickers es
         JOIN Stickers s ON s.StickerID = es.StickerID
         WHERE es.EventID IN ($in)"
    );
    $stmt->bind_param($t, ...$ids);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    foreach ($rows as $r) {
        $stickersByEvent[$r['EventID']][] = $r;
    }
}

// ---------- PAGE META ----------
$pageTitle = 'My Events';
$activeNav = 'my_events';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <div class="breadcrumb"><a href="dashboard.php">Dashboard</a> / My Events</div>
        <h2>My Events</h2>
        <p><?= count($events) ?> event<?= count($events) === 1 ? '' : 's' ?> found</p>
    </div>
    <a href="create_event.php" class="btn btn-primary">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
             stroke-linecap="round" stroke-linejoin="round">
            <line x1="12" y1="5" x2="12" y2="19"/>
            <line x1="5" y1="12" x2="19" y2="12"/>
        </svg>
        New Event
    </a>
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
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
             stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"/>
            <line x1="12" y1="8" x2="12" y2="12"/>
            <line x1="12" y1="16" x2="12.01" y2="16"/>
        </svg>
        <div><?= htmlspecialchars($error) ?></div>
    </div>
<?php endif; ?>

<!-- ============ FILTER BAR ============ -->
<form method="GET" class="card" style="margin-bottom:20px;padding:18px;">
    <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
        <div style="flex:1;min-width:220px;">
            <input type="text" name="q"
                   placeholder="Search by name or location..."
                   value="<?= htmlspecialchars($q) ?>">
        </div>
        <select name="status" style="width:auto;min-width:150px;">
            <option value="all"      <?= $status === 'all'      ? 'selected' : '' ?>>All Events</option>
            <option value="upcoming" <?= $status === 'upcoming' ? 'selected' : '' ?>>Upcoming</option>
            <option value="past"     <?= $status === 'past'     ? 'selected' : '' ?>>Past</option>
        </select>
        <button class="btn btn-primary" type="submit">Filter</button>
        <?php if ($q !== '' || $status !== 'all'): ?>
            <a href="my_events.php" class="btn btn-ghost">Reset</a>
        <?php endif; ?>
    </div>
</form>

<!-- ============ EVENTS TABLE ============ -->
<?php if ($events): ?>
    <div class="card">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Event</th>
                        <th>Date</th>
                        <th>Participants</th>
                        <th>Tickets</th>
                        <th>Rating</th>
                        <th>Stickers</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($events as $ev): ?>
                    <?php
                        $isPast   = strtotime($ev['EventDate']) < strtotime('today');
                        $stickers = $stickersByEvent[$ev['EventID']] ?? [];
                    ?>
                    <tr>
                        <!-- Event name + location -->
                        <td>
                            <div style="display:flex;gap:12px;align-items:center;">
                                <div style="width:42px;height:42px;border-radius:10px;
                                            background:linear-gradient(135deg,#e0e7ff,#c7d2fe);
                                            display:flex;align-items:center;justify-content:center;
                                            color:#6366f1;font-weight:800;font-size:16px;
                                            flex-shrink:0;">
                                    <?= htmlspecialchars(strtoupper(substr($ev['EventName'], 0, 1))) ?>
                                </div>
                                <div style="min-width:0;">
                                    <strong style="display:block;font-size:13.5px;
                                                   white-space:nowrap;overflow:hidden;
                                                   text-overflow:ellipsis;max-width:220px;">
                                        <?= htmlspecialchars($ev['EventName']) ?>
                                    </strong>
                                    <span style="font-size:11.5px;color:var(--muted);">
                                        📍 <?= htmlspecialchars($ev['Location']) ?>
                                    </span>
                                </div>
                            </div>
                        </td>

                        <!-- Date + status -->
                        <td>
                            <div style="font-weight:600;white-space:nowrap;">
                                <?= date('M d, Y', strtotime($ev['EventDate'])) ?>
                            </div>
                            <div style="font-size:11.5px;color:var(--muted);white-space:nowrap;">
                                <?= date('g:i A', strtotime($ev['StartTime'])) ?> –
                                <?= date('g:i A', strtotime($ev['EndTime'])) ?>
                            </div>
                            <?php if ($isPast): ?>
                                <span style="font-size:10.5px;background:#f1f5f9;color:#64748b;
                                             padding:2px 8px;border-radius:6px;font-weight:700;
                                             display:inline-block;margin-top:4px;">PAST</span>
                            <?php else: ?>
                                <span style="font-size:10.5px;background:#ecfdf5;color:#059669;
                                             padding:2px 8px;border-radius:6px;font-weight:700;
                                             display:inline-block;margin-top:4px;">UPCOMING</span>
                            <?php endif; ?>
                        </td>

                        <!-- Participants -->
                        <td>
                            <strong style="font-size:15px;"><?= (int)$ev['Participants'] ?></strong>
                            <span style="font-size:11.5px;color:var(--muted);">people</span>
                        </td>

                        <!-- Tickets sold -->
                        <td>
                            <strong style="font-size:15px;"><?= (int)$ev['TicketsSold'] ?></strong>
                            <span style="font-size:11.5px;color:var(--muted);">sold</span>
                        </td>

                        <!-- Average rating -->
                        <td>
                            <?php if ($ev['AvgRating'] > 0): ?>
                                ⭐ <strong><?= number_format($ev['AvgRating'], 1) ?></strong>
                            <?php else: ?>
                                <span style="color:var(--muted);">—</span>
                            <?php endif; ?>
                        </td>

                        <!-- Stickers -->
                        <td>
                            <?php if ($stickers): ?>
                                <?php foreach ($stickers as $st): ?>
                                    <span style="display:inline-flex;align-items:center;gap:4px;
                                                 padding:3px 9px;border-radius:20px;font-size:10.5px;
                                                 font-weight:800;color:#fff;
                                                 background:<?= htmlspecialchars($st['ColorHex']) ?>;
                                                 margin:2px;text-transform:uppercase;
                                                 letter-spacing:0.3px;">
                                        <?= htmlspecialchars($st['IconEmoji']) ?>
                                        <?= htmlspecialchars($st['StickerName']) ?>
                                    </span>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <span style="color:var(--muted);font-size:12px;">—</span>
                            <?php endif; ?>
                        </td>

                        <!-- Actions -->
                        <td style="text-align:right;white-space:nowrap;">
                            <a href="edit_event.php?id=<?= (int)$ev['EventID'] ?>"
                               class="btn btn-ghost btn-sm" title="Edit event">✏️ Edit</a>
                            <a href="tickets.php?event=<?= (int)$ev['EventID'] ?>"
                               class="btn btn-ghost btn-sm" title="Manage tickets">🎟️</a>
                            <a href="stickers.php?event=<?= (int)$ev['EventID'] ?>"
                               class="btn btn-ghost btn-sm" title="Manage stickers">🏷️</a>
                            <a href="participants.php?event=<?= (int)$ev['EventID'] ?>"
                               class="btn btn-ghost btn-sm" title="View participants">👥</a>
                            <a href="delete_event.php?id=<?= (int)$ev['EventID'] ?>"
                               class="btn btn-danger btn-sm"
                               title="Delete event"
                               onclick="return confirm('Delete this event and all its data? This cannot be undone.');">
                                🗑️
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else: ?>
    <!-- ============ EMPTY STATE ============ -->
    <div class="card">
        <div class="empty">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                 stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="4" width="18" height="18" rx="2"/>
                <line x1="16" y1="2" x2="16" y2="6"/>
                <line x1="8" y1="2" x2="8" y2="6"/>
                <line x1="3" y1="10" x2="21" y2="10"/>
            </svg>
            <p>
                <?php if ($q !== '' || $status !== 'all'): ?>
                    No events match your filter.<br>
                    <a href="my_events.php">Clear filter</a>
                <?php else: ?>
                    You haven't created any events yet.<br>
                    <a href="create_event.php">Create your first event →</a>
                <?php endif; ?>
            </p>
        </div>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/partials/footer.php'; ?>