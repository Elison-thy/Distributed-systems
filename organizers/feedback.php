<?php
/* ============================================================
   UC-11: VIEW EVENT FEEDBACK
   Path: organizers/feedback.php
   Features:
     • List all feedback across the organizer's events
     • Filter by event, rating, date range
     • Show average rating + distribution
     • Reply / delete feedback (optional)
     • CSV export
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'organizer') {
    header('Location: login.php');
    exit;
}
$organizerID = (int)$_SESSION['user_id'];

/* ---------- FLASH ---------- */
$success = $_SESSION['flash_success'] ?? '';
$error   = $_SESSION['flash_error']   ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

/* ---------- HANDLE DELETE ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $fid = (int)($_POST['FeedbackID'] ?? 0);
    try {
        /* Verify ownership via event */
        $stmt = $conn->prepare(
            "DELETE f FROM EventFeedback f
             JOIN EventOrganizers eo ON eo.EventID = f.EventID
             WHERE f.FeedbackID = ? AND eo.OrganizerID = ?"
        );
        $stmt->bind_param('ii', $fid, $organizerID);
        $stmt->execute();
        $stmt->close();
        $_SESSION['flash_success'] = "Feedback deleted.";
    } catch (mysqli_sql_exception $e) {
        $_SESSION['flash_error'] = "Delete failed: " . $e->getMessage();
    }
    header('Location: feedback.php');
    exit;
}

/* ---------- FILTERS ---------- */
$q       = trim($_GET['q'] ?? '');
$eventID = (int)($_GET['event'] ?? 0);
$rating  = (int)($_GET['rating'] ?? 0);
$from    = $_GET['from'] ?? '';
$to      = $_GET['to']   ?? '';

/* ---------- LOAD EVENTS (for filter dropdown) ---------- */
$stmt = $conn->prepare(
    "SELECT e.EventID, e.EventName
     FROM Events e
     JOIN EventOrganizers eo ON eo.EventID = e.EventID
     WHERE eo.OrganizerID = ?
     ORDER BY e.EventDate DESC"
);
$stmt->bind_param('i', $organizerID);
$stmt->execute();
$events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* ---------- BUILD FEEDBACK QUERY ---------- */
$sql = "SELECT f.FeedbackID, f.Rating, f.FeedbackText, f.FeedbackDate,
               p.ParticipantID, p.FirstName, p.LastName, p.Email,
               e.EventID, e.EventName, e.EventDate
        FROM EventFeedback f
        JOIN Participants p ON p.ParticipantID = f.ParticipantID
        JOIN Events e ON e.EventID = f.EventID
        JOIN EventOrganizers eo ON eo.EventID = e.EventID
        WHERE eo.OrganizerID = ?";
$types = 'i';
$params = [$organizerID];

if ($q !== '') {
    $sql .= " AND (f.FeedbackText LIKE ? OR p.FirstName LIKE ? OR p.LastName LIKE ?)";
    $like = "%$q%";
    $types .= 'sss';
    array_push($params, $like, $like, $like);
}
if ($eventID > 0) {
    $sql .= " AND f.EventID = ?";
    $types .= 'i';
    $params[] = $eventID;
}
if ($rating > 0) {
    $sql .= " AND f.Rating = ?";
    $types .= 'i';
    $params[] = $rating;
}
if ($from !== '') {
    $sql .= " AND DATE(f.FeedbackDate) >= ?";
    $types .= 's';
    $params[] = $from;
}
if ($to !== '') {
    $sql .= " AND DATE(f.FeedbackDate) <= ?";
    $types .= 's';
    $params[] = $to;
}
$sql .= " ORDER BY f.FeedbackDate DESC LIMIT 200";

$stmt = $conn->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$feedbacks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* ---------- STATS ---------- */
$stats = ['total' => count($feedbacks), 'avg' => 0, 'dist' => [1=>0,2=>0,3=>0,4=>0,5=>0]];
$sum = 0;
foreach ($feedbacks as $f) {
    $r = (int)$f['Rating'];
    if (isset($stats['dist'][$r])) $stats['dist'][$r]++;
    $sum += $r;
}
$stats['avg'] = $stats['total'] > 0 ? round($sum / $stats['total'], 2) : 0;

$pageTitle = 'Feedback';
$activeNav = 'feedback';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <div class="breadcrumb"><a href="dashboard.php">Dashboard</a> / Feedback</div>
        <h2>💬 Event Feedback</h2>
        <p>Read what participants are saying about your events</p>
    </div>
    <a href="feedback_export.php?event=<?= $eventID ?>&rating=<?= $rating ?>&from=<?= urlencode($from) ?>&to=<?= urlencode($to) ?>"
       class="btn btn-primary">
        📥 Export CSV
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
    <div class="alert alert-error"><div><?= htmlspecialchars($error) ?></div></div>
<?php endif; ?>

<!-- Stats -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));
            gap:16px;margin-bottom:24px;">
    <div class="card" style="padding:22px;background:linear-gradient(135deg,#fffbeb,#fef3c7);
                             border-left:4px solid #f59e0b;">
        <div style="font-size:11.5px;color:#92400e;font-weight:800;
                    text-transform:uppercase;letter-spacing:0.5px;">Average Rating</div>
        <div style="font-size:36px;font-weight:800;color:#d97706;margin-top:8px;">
            <?= $stats['avg'] ?: '—' ?>
            <span style="font-size:18px;color:#f59e0b;">/ 5</span>
        </div>
        <div style="color:#f59e0b;font-size:20px;margin-top:4px;">
            <?= $stats['avg'] > 0
                ? str_repeat('★', (int)round($stats['avg']))
                  . str_repeat('☆', 5 - (int)round($stats['avg']))
                : '' ?>
        </div>
    </div>

    <div class="card" style="padding:22px;">
        <div style="font-size:11.5px;color:var(--muted);font-weight:800;
                    text-transform:uppercase;letter-spacing:0.5px;">Total Reviews</div>
        <div style="font-size:36px;font-weight:800;margin-top:8px;">
            <?= $stats['total'] ?>
        </div>
    </div>

    <div class="card" style="padding:22px;">
        <div style="font-size:11.5px;color:var(--muted);font-weight:800;
                    text-transform:uppercase;letter-spacing:0.5px;margin-bottom:12px;">
            Rating Distribution
        </div>
        <?php for ($i = 5; $i >= 1; $i--):
            $count = $stats['dist'][$i];
            $pct = $stats['total'] > 0 ? ($count / $stats['total']) * 100 : 0;
        ?>
            <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;
                        font-size:12px;">
                <span style="color:#f59e0b;width:60px;"><?= str_repeat('★', $i) ?></span>
                <div style="flex:1;height:6px;background:#f1f5f9;border-radius:3px;
                            overflow:hidden;">
                    <div style="height:100%;width:<?= $pct ?>%;
                                background:linear-gradient(90deg,#f59e0b,#f97316);
                                border-radius:3px;"></div>
                </div>
                <span style="width:30px;text-align:right;font-weight:700;">
                    <?= $count ?>
                </span>
            </div>
        <?php endfor; ?>
    </div>
</div>

<!-- Filters -->
<form method="GET" class="card" style="margin-bottom:20px;padding:18px;">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));
                gap:12px;">
        <div>
            <label class="field-label" style="font-size:12.5px;">Search</label>
            <input type="text" name="q" placeholder="Name or comment..."
                   value="<?= htmlspecialchars($q) ?>">
        </div>
        <div>
            <label class="field-label" style="font-size:12.5px;">Event</label>
            <select name="event">
                <option value="0">All Events</option>
                <?php foreach ($events as $ev): ?>
                    <option value="<?= (int)$ev['EventID'] ?>"
                        <?= $eventID === (int)$ev['EventID'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($ev['EventName']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="field-label" style="font-size:12.5px;">Rating</label>
            <select name="rating">
                <option value="0">All Ratings</option>
                <?php for ($i = 5; $i >= 1; $i--): ?>
                    <option value="<?= $i ?>" <?= $rating === $i ? 'selected' : '' ?>>
                        <?= str_repeat('★', $i) ?> (<?= $i ?>)
                    </option>
                <?php endfor; ?>
            </select>
        </div>
        <div>
            <label class="field-label" style="font-size:12.5px;">From</label>
            <input type="date" name="from" value="<?= htmlspecialchars($from) ?>">
        </div>
        <div>
            <label class="field-label" style="font-size:12.5px;">To</label>
            <input type="date" name="to" value="<?= htmlspecialchars($to) ?>">
        </div>
        <div style="display:flex;gap:8px;align-items:flex-end;">
            <button type="submit" class="btn btn-primary" style="flex:1;">Filter</button>
            <a href="feedback.php" class="btn btn-ghost">Reset</a>
        </div>
    </div>
</form>

<!-- Feedback list -->
<?php if ($feedbacks): ?>
    <div style="display:grid;gap:14px;">
        <?php foreach ($feedbacks as $f): ?>
            <div class="card" style="padding:20px;border-left:4px solid
                        <?= $f['Rating'] >= 4 ? '#10b981'
                            : ($f['Rating'] == 3 ? '#f59e0b' : '#ef4444') ?>;">
                <div style="display:flex;justify-content:space-between;
                            align-items:flex-start;gap:14px;flex-wrap:wrap;">
                    <div style="display:flex;gap:14px;flex:1;min-width:0;">
                        <div style="width:48px;height:48px;border-radius:12px;
                                    background:linear-gradient(135deg,#e0e7ff,#c7d2fe);
                                    display:flex;align-items:center;justify-content:center;
                                    color:#6366f1;font-weight:800;font-size:16px;
                                    flex-shrink:0;">
                            <?= htmlspecialchars(strtoupper(
                                substr($f['FirstName'], 0, 1) .
                                substr($f['LastName'], 0, 1)
                            )) ?>
                        </div>
                        <div style="flex:1;min-width:0;">
                            <div style="display:flex;align-items:center;gap:10px;
                                        flex-wrap:wrap;margin-bottom:6px;">
                                <strong style="font-size:14.5px;">
                                    <?= htmlspecialchars($f['FirstName'] . ' ' . $f['LastName']) ?>
                                </strong>
                                <span style="color:#f59e0b;font-size:15px;">
                                    <?= str_repeat('★', (int)$f['Rating']) ?>
                                    <?= str_repeat('☆', 5 - (int)$f['Rating']) ?>
                                </span>
                            </div>
                            <div style="font-size:11.5px;color:var(--muted);
                                        margin-bottom:10px;">
                                🎯 <?= htmlspecialchars($f['EventName']) ?>
                                · 📅 <?= date('M d, Y', strtotime($f['FeedbackDate'])) ?>
                            </div>
                            <?php if (!empty($f['FeedbackText'])): ?>
                                <p style="font-size:13.5px;line-height:1.6;
                                          color:#334155;
                                          background:#f8fafc;padding:12px 14px;
                                          border-radius:10px;">
                                    <?= nl2br(htmlspecialchars($f['FeedbackText'])) ?>
                                </p>
                            <?php endif; ?>
                        </div>
                    </div>
                    <form method="POST" style="margin:0;"
                          onsubmit="return confirm('Delete this feedback?');">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="FeedbackID"
                               value="<?= (int)$f['FeedbackID'] ?>">
                        <button class="btn btn-danger btn-sm" type="submit">
                            🗑️
                        </button>
                    </form>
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
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
            </svg>
            <h3 style="font-size:18px;font-weight:800;margin-bottom:8px;">
                No feedback yet
            </h3>
            <p>Participants can rate events after they end. Check back later.</p>
        </div>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/partials/footer.php'; ?>