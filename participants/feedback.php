<?php
/* ============================================================
   PC-11: SUBMIT FEEDBACK
   Path: participants/feedback.php
   ============================================================ */
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'participant') {
    header('Location: login.php');
    exit;
}
$participantID = (int)$_SESSION['user_id'];

$eventID = (int)($_GET['event'] ?? 0);

/* ---------- If specific event ---------- */
$targetEvent = null;
if ($eventID) {
    $stmt = $conn->prepare(
        "SELECT EventID, EventName, EventDate, Location
         FROM Events
         WHERE EventID = ? AND EventDate < CURDATE() LIMIT 1"
    );
    $stmt->bind_param('i', $eventID);
    $stmt->execute();
    $targetEvent = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    // Verify participant attended
    if ($targetEvent) {
        $chk = $conn->prepare(
            "SELECT 1 FROM EventParticipants
             WHERE EventID = ? AND ParticipantID = ? LIMIT 1"
        );
        $chk->bind_param('ii', $eventID, $participantID);
        $chk->execute();
        $attended = (bool)$chk->get_result()->fetch_assoc();
        $chk->close();
        if (!$attended) { $targetEvent = null; }
    }
}

/* ---------- Submit ---------- */
$errors = [];
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_feedback') {
    $eid     = (int)($_POST['EventID'] ?? 0);
    $rating  = (int)($_POST['Rating'] ?? 0);
    $text    = trim($_POST['FeedbackText'] ?? '');

    if ($rating < 1 || $rating > 5) {
        $errors[] = "Please choose a rating from 1 to 5 stars.";
    }
    if (mb_strlen($text) > 2000) {
        $errors[] = "Feedback is too long (max 2000 chars).";
    }

    // Verify attended
    if (empty($errors)) {
        $chk = $conn->prepare(
            "SELECT 1 FROM EventParticipants
             WHERE EventID = ? AND ParticipantID = ? LIMIT 1"
        );
        $chk->bind_param('ii', $eid, $participantID);
        $chk->execute();
        if (!$chk->get_result()->fetch_assoc()) {
            $errors[] = "You can only review events you attended.";
        }
        $chk->close();
    }

    if (empty($errors)) {
        try {
            // Upsert
            $stmt = $conn->prepare(
                "INSERT INTO EventFeedback
                 (EventID, ParticipantID, Rating, FeedbackText)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    Rating = VALUES(Rating),
                    FeedbackText = VALUES(FeedbackText),
                    FeedbackDate = CURRENT_TIMESTAMP"
            );
            $stmt->bind_param('iiis', $eid, $participantID, $rating, $text);
            $stmt->execute();
            $stmt->close();

            $done = true;
            $_SESSION['flash_success'] = "Thank you for your feedback! ⭐";
            header("Location: feedback.php?event=$eid&saved=1");
            exit;
        } catch (mysqli_sql_exception $e) {
            $errors[] = "Save failed: " . $e->getMessage();
        }
    }
}

$success = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);

// Existing feedback
$existing = null;
if ($targetEvent) {
    $stmt = $conn->prepare(
        "SELECT Rating, FeedbackText, FeedbackDate
         FROM EventFeedback
         WHERE EventID = ? AND ParticipantID = ? LIMIT 1"
    );
    $stmt->bind_param('ii', $targetEvent['EventID'], $participantID);
    $stmt->execute();
    $existing = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Past events pending feedback
$stmt = $conn->prepare(
    "SELECT e.EventID, e.EventName, e.EventDate
     FROM Events e
     JOIN EventParticipants ep ON ep.EventID = e.EventID
     LEFT JOIN EventFeedback f ON f.EventID = e.EventID AND f.ParticipantID = ?
     WHERE ep.ParticipantID = ?
       AND e.EventDate < CURDATE()
       AND f.FeedbackID IS NULL
     ORDER BY e.EventDate DESC"
);
$stmt->bind_param('ii', $participantID, $participantID);
$stmt->execute();
$pending = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Feedback';
$activeNav = 'feedback';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <h2>⭐ Leave Feedback</h2>
        <p>Share your experience to help organizers improve.</p>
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

<?php if ($errors): ?>
    <div class="alert alert-error">
        <ul><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<?php if ($targetEvent): ?>
    <!-- Feedback form -->
    <div class="card" style="max-width:640px;margin:0 auto;">
        <h3 style="font-size:18px;font-weight:800;margin-bottom:6px;">
            <?= htmlspecialchars($targetEvent['EventName']) ?>
        </h3>
        <p style="color:var(--muted);font-size:13px;margin-bottom:20px;">
            📅 <?= date('M d, Y', strtotime($targetEvent['EventDate'])) ?>
            · 📍 <?= htmlspecialchars($targetEvent['Location']) ?>
        </p>

        <form method="POST" id="fbForm">
            <input type="hidden" name="action"  value="submit_feedback">
            <input type="hidden" name="EventID" value="<?= (int)$targetEvent['EventID'] ?>">
            <input type="hidden" name="Rating" id="ratingInput"
                   value="<?= $existing ? (int)$existing['Rating'] : '0' ?>">

            <div class="form-group">
                <label class="field-label">Your Rating <span class="req">*</span></label>
                <div id="stars" style="display:flex;gap:8px;font-size:42px;
                                       user-select:none;line-height:1;">
                    <?php for ($i = 1; $i <= 5; $i++):
                        $filled = $existing && $existing['Rating'] >= $i;
                    ?>
                        <span class="star" data-v="<?= $i ?>"
                              style="cursor:pointer;transition:0.15s;
                                     color:<?= $filled ? '#f59e0b' : '#cbd5e1' ?>;">
                            ★
                        </span>
                    <?php endfor; ?>
                </div>
                <div id="starMsg" style="font-size:12px;color:var(--muted);
                                          margin-top:6px;font-weight:600;"></div>
            </div>

            <div class="form-group">
                <label class="field-label">Comments (optional)</label>
                <textarea name="FeedbackText" maxlength="2000" rows="5"
                          placeholder="What did you enjoy? What could be better?"><?= htmlspecialchars($existing['FeedbackText'] ?? '') ?></textarea>
            </div>

            <div style="display:flex;gap:10px;">
                <a href="my_events.php" class="btn btn-ghost" style="flex:1;justify-content:center;">
                    Back
                </a>
                <button class="btn btn-primary" type="submit"
                        style="flex:2;justify-content:center;">
                    <?= $existing ? '✏️ Update Feedback' : '⭐ Submit Feedback' ?>
                </button>
            </div>
        </form>
    </div>

    <script>
        const stars    = document.querySelectorAll('#stars .star');
        const ratingIn = document.getElementById('ratingInput');
        const msg      = document.getElementById('starMsg');
        const labels   = ['', 'Poor', 'Fair', 'Good', 'Great', 'Excellent'];

        function paint(v) {
            stars.forEach((s, i) => {
                s.style.color = i < v ? '#f59e0b' : '#cbd5e1';
                s.style.transform = i < v ? 'scale(1.1)' : 'scale(1)';
            });
            msg.textContent = v > 0 ? labels[v] : '';
        }
        stars.forEach(s => {
            s.addEventListener('mouseenter', () => paint(+s.dataset.v));
            s.addEventListener('mouseleave', () => paint(+ratingIn.value));
            s.addEventListener('click',      () => {
                ratingIn.value = s.dataset.v;
                paint(+s.dataset.v);
            });
        });
        paint(+ratingIn.value);
    </script>

<?php else: ?>
    <!-- Pending list -->
    <div class="card">
        <div class="card-head"><h3>📝 Events Awaiting Feedback</h3></div>
        <?php if ($pending): ?>
            <div style="display:grid;gap:10px;">
                <?php foreach ($pending as $p): ?>
                    <div style="padding:14px;background:#f8fafc;border-radius:10px;
                                display:flex;justify-content:space-between;
                                align-items:center;flex-wrap:wrap;gap:10px;">
                        <div>
                            <strong style="font-size:14px;display:block;">
                                <?= htmlspecialchars($p['EventName']) ?>
                            </strong>
                            <small style="color:var(--muted);">
                                <?= date('M d, Y', strtotime($p['EventDate'])) ?>
                            </small>
                        </div>
                        <a href="feedback.php?event=<?= (int)$p['EventID'] ?>"
                           class="btn btn-primary btn-sm">
                            ⭐ Rate Now
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
                </svg>
                <p>No events waiting for feedback.<br>
                   <a href="my_events.php">View my events →</a></p>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/partials/footer.php'; ?>