<?php
/* ============================================================
   UC-12: SEND NOTIFICATIONS TO EVENT PARTICIPANTS
   Path: organizers/notify.php
   Features:
     • Send a message to all participants of an event
     • View recent notifications sent
     • Delete sent notifications
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'organizer') {
    header('Location: login.php');
    exit;
}
$organizerID = (int)$_SESSION['user_id'];

/* ---------- AUTO-CREATE Notifications ---------- */
try {
    $conn->query(
        "CREATE TABLE IF NOT EXISTS Notifications (
            NotificationID INT AUTO_INCREMENT PRIMARY KEY,
            EventID        INT NOT NULL,
            Message        TEXT NOT NULL,
            Timestamp      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            IsRead         TINYINT(1) DEFAULT 0,
            CONSTRAINT fk_notif_event FOREIGN KEY (EventID)
                REFERENCES Events(EventID) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
} catch (mysqli_sql_exception $e) { /* ignore */ }

/* ---------- FLASH ---------- */
$success = $_SESSION['flash_success'] ?? '';
$error   = $_SESSION['flash_error']   ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);
$errors = [];

/* ---------- POST: SEND NOTIFICATION ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'send') {
    $eventID = (int)($_POST['EventID'] ?? 0);
    $message = trim($_POST['Message'] ?? '');

    if (!$eventID)     $errors[] = "Please select an event.";
    if ($message === '') $errors[] = "Message cannot be empty.";
    if (mb_strlen($message) > 1000) $errors[] = "Message is too long (max 1000 chars).";

    /* Verify ownership */
    if (empty($errors)) {
        $chk = $conn->prepare(
            "SELECT e.EventID FROM Events e
             JOIN EventOrganizers eo ON eo.EventID = e.EventID
             WHERE e.EventID = ? AND eo.OrganizerID = ?"
        );
        $chk->bind_param('ii', $eventID, $organizerID);
        $chk->execute();
        if (!$chk->get_result()->fetch_assoc()) {
            $errors[] = "Event not found or access denied.";
        }
        $chk->close();
    }

    if (empty($errors)) {
        try {
            $stmt = $conn->prepare(
                "INSERT INTO Notifications (EventID, Message) VALUES (?, ?)"
            );
            $stmt->bind_param('is', $eventID, $message);
            $stmt->execute();
            $stmt->close();

            /* Count recipients for info */
            $stmt = $conn->prepare(
                "SELECT COUNT(DISTINCT ParticipantID) AS c
                 FROM EventParticipants WHERE EventID = ?"
            );
            $stmt->bind_param('i', $eventID);
            $stmt->execute();
            $recipients = (int)$stmt->get_result()->fetch_assoc()['c'];
            $stmt->close();

            $_SESSION['flash_success'] =
                "Notification sent to <strong>$recipients</strong> participant(s)!";
            header('Location: notify.php');
            exit;
        } catch (mysqli_sql_exception $e) {
            $errors[] = "Send failed: " . $e->getMessage();
        }
    }
}

/* ---------- POST: DELETE ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $nid = (int)($_POST['NotificationID'] ?? 0);
    try {
        /* Verify ownership via event */
        $stmt = $conn->prepare(
            "DELETE n FROM Notifications n
             JOIN EventOrganizers eo ON eo.EventID = n.EventID
             WHERE n.NotificationID = ? AND eo.OrganizerID = ?"
        );
        $stmt->bind_param('ii', $nid, $organizerID);
        $stmt->execute();
        $stmt->close();
        $_SESSION['flash_success'] = "Notification deleted.";
    } catch (mysqli_sql_exception $e) {
        $_SESSION['flash_error'] = "Delete failed: " . $e->getMessage();
    }
    header('Location: notify.php');
    exit;
}

/* ---------- LOAD EVENTS ---------- */
$stmt = $conn->prepare(
    "SELECT e.EventID, e.EventName, e.EventDate, e.Location,
            (SELECT COUNT(*) FROM EventParticipants ep
             WHERE ep.EventID = e.EventID) AS Participants
     FROM Events e
     JOIN EventOrganizers eo ON eo.EventID = e.EventID
     WHERE eo.OrganizerID = ?
     ORDER BY e.EventDate DESC"
);
$stmt->bind_param('i', $organizerID);
$stmt->execute();
$events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* ---------- RECENT NOTIFICATIONS ---------- */
$stmt = $conn->prepare(
    "SELECT n.NotificationID, n.Message, n.Timestamp, n.IsRead,
            e.EventID, e.EventName,
            (SELECT COUNT(*) FROM EventParticipants ep
             WHERE ep.EventID = e.EventID) AS Recipients,
            (SELECT COUNT(*) FROM EventParticipants ep
             WHERE ep.EventID = e.EventID AND NOT EXISTS (
                SELECT 1 FROM Notifications n2
                WHERE n2.NotificationID = n.NotificationID AND n2.IsRead = 1
             )) AS UnreadCount
     FROM Notifications n
     JOIN Events e ON e.EventID = n.EventID
     JOIN EventOrganizers eo ON eo.EventID = e.EventID
     WHERE eo.OrganizerID = ?
     ORDER BY n.Timestamp DESC
     LIMIT 30"
);
$stmt->bind_param('i', $organizerID);
$stmt->execute();
$notifications = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$pageTitle = 'Notifications';
$activeNav = 'notify';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <div class="breadcrumb"><a href="dashboard.php">Dashboard</a> / Notifications</div>
        <h2>🔔 Send Notifications</h2>
        <p>Broadcast messages to event participants</p>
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

<div style="display:grid;grid-template-columns:1.2fr 1fr;gap:20px;">

    <!-- ============ COMPOSE FORM ============ -->
    <div class="card">
        <div class="card-head"><h3>✍️ Compose Message</h3></div>

        <?php if (!$events): ?>
            <div class="empty" style="padding:40px 20px;">
                <p>No events yet.<br>
                   <a href="create_event.php">Create your first event →</a></p>
            </div>
        <?php else: ?>
            <form method="POST">
                <input type="hidden" name="action" value="send">

                <div class="form-group">
                    <label class="field-label">Event <span class="req">*</span></label>
                    <select name="EventID" required id="eventSelect">
                        <option value="">— Choose an event —</option>
                        <?php foreach ($events as $ev): ?>
                            <option value="<?= (int)$ev['EventID'] ?>"
                                    data-participants="<?= (int)$ev['Participants'] ?>">
                                <?= htmlspecialchars($ev['EventName']) ?>
                                (<?= (int)$ev['Participants'] ?> participants)
                                · <?= date('M d, Y', strtotime($ev['EventDate'])) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="field-help" id="recipientsHint"></div>
                </div>

                <div class="form-group">
                    <label class="field-label">Message <span class="req">*</span></label>
                    <textarea name="Message" id="messageText" required
                              maxlength="1000" rows="6"
                              placeholder="e.g. Reminder: the event starts tomorrow at 9:00 AM. Please arrive 15 minutes early for check-in."
                              style="font-size:14px;line-height:1.5;"></textarea>
                    <div style="display:flex;justify-content:space-between;
                                margin-top:6px;">
                        <span class="field-help">Tip: keep it short and clear.</span>
                        <span id="charCount" style="font-size:12px;color:var(--muted);
                                                    font-weight:600;">0 / 1000</span>
                    </div>
                </div>

                <div style="display:flex;gap:10px;justify-content:flex-end;">
                    <button type="reset" class="btn btn-ghost">Clear</button>
                    <button type="submit" class="btn btn-primary">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="22" y1="2" x2="11" y2="13"/>
                            <polygon points="22 2 15 22 11 13 2 9 22 2"/>
                        </svg>
                        Send Notification
                    </button>
                </div>
            </form>

            <!-- Quick templates -->
            <div style="margin-top:20px;padding-top:20px;
                        border-top:1px solid var(--border);">
                <div style="font-size:12px;font-weight:700;color:var(--muted);
                            text-transform:uppercase;letter-spacing:0.5px;
                            margin-bottom:10px;">
                    💡 Quick Templates
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                    <?php
                    $templates = [
                        '⏰ Reminder tomorrow' => 'Reminder: The event starts tomorrow. Please arrive 15 minutes early for check-in.',
                        '📍 Venue change'      => 'Important: The venue has been changed. Please check the event details for the new location.',
                        '🎟️ Ticket reminder'   => 'Friendly reminder: Please bring your ticket (printed or digital) for entry.',
                        '🙏 Thank you'         => 'Thank you for attending! We\'d love your feedback — please rate the event in your dashboard.',
                        '☔ Weather notice'     => 'Weather advisory: Please plan accordingly and bring an umbrella if needed.',
                        '⏱️ Time change'       => 'Time update: The event time has been adjusted. Please check the event details for the new schedule.',
                    ];
                    foreach ($templates as $label => $text): ?>
                        <button type="button"
                                class="template-btn"
                                data-text="<?= htmlspecialchars($text, ENT_QUOTES) ?>"
                                style="padding:6px 12px;background:#f8fafc;
                                       border:1.5px solid var(--border);
                                       border-radius:20px;font-size:11.5px;
                                       font-weight:600;cursor:pointer;
                                       font-family:inherit;transition:0.2s;
                                       color:var(--text);">
                            <?= htmlspecialchars($label) ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- ============ PREVIEW ============ -->
    <div class="card" style="background:#f8fafc;">
        <div class="card-head">
            <h3>👁️ Preview</h3>
            <span style="font-size:11.5px;color:var(--muted);font-weight:600;">
                How participants will see it
            </span>
        </div>

        <div id="previewBox" style="background:#fff;border-radius:14px;
                                     padding:16px;border:1px solid var(--border);
                                     box-shadow:0 2px 6px rgba(0,0,0,0.04);">
            <div style="display:flex;gap:12px;align-items:flex-start;">
                <div style="width:40px;height:40px;border-radius:12px;
                            background:#fce7f3;color:#ec4899;display:flex;
                            align-items:center;justify-content:center;
                            font-size:18px;flex-shrink:0;">🔔</div>
                <div style="flex:1;min-width:0;">
                    <div style="font-size:11px;font-weight:800;color:#ec4899;
                                text-transform:uppercase;letter-spacing:0.5px;
                                margin-bottom:4px;" id="previewEvent">
                        Select an event
                    </div>
                    <div style="font-size:13.5px;line-height:1.55;color:var(--text);
                                white-space:pre-wrap;word-wrap:break-word;"
                         id="previewMessage">
                        <span style="color:#94a3b8;font-style:italic;">
                            Your message will appear here...
                        </span>
                    </div>
                    <div style="font-size:11px;color:var(--muted);margin-top:10px;
                                font-weight:600;">
                        Just now
                    </div>
                </div>
            </div>
        </div>

        <div style="margin-top:16px;padding:14px;background:#fef3c7;
                    border-radius:10px;font-size:12.5px;color:#92400e;
                    line-height:1.5;">
            <strong>📢 Heads up:</strong> Notifications are visible to everyone
            registered for this event. Once sent, they can't be edited —
            only deleted.
        </div>
    </div>
</div>

<!-- ============ RECENT NOTIFICATIONS ============ -->
<div class="card" style="margin-top:24px;">
    <div class="card-head">
        <h3>📜 Recently Sent</h3>
        <span style="font-size:12px;color:var(--muted);">
            Last 30 notifications
        </span>
    </div>

    <?php if ($notifications): ?>
        <div style="display:flex;flex-direction:column;gap:10px;">
            <?php foreach ($notifications as $n): ?>
                <div style="display:flex;gap:14px;padding:14px;
                            background:#f8fafc;border-radius:12px;
                            border-left:3px solid #6366f1;">
                    <div style="width:38px;height:38px;border-radius:10px;
                                background:#eef2ff;color:#6366f1;display:flex;
                                align-items:center;justify-content:center;
                                flex-shrink:0;">🔔</div>

                    <div style="flex:1;min-width:0;">
                        <div style="display:flex;justify-content:space-between;
                                    gap:10px;flex-wrap:wrap;margin-bottom:4px;">
                            <strong style="font-size:12.5px;color:#6366f1;">
                                <?= htmlspecialchars($n['EventName']) ?>
                            </strong>
                            <span style="font-size:11px;color:var(--muted);">
                                <?= date('M d, Y g:i A', strtotime($n['Timestamp'])) ?>
                            </span>
                        </div>
                        <div style="font-size:13px;line-height:1.5;
                                    color:var(--text);white-space:pre-wrap;
                                    margin-bottom:6px;">
                            <?= htmlspecialchars($n['Message']) ?>
                        </div>
                        <div style="font-size:11.5px;color:var(--muted);
                                    font-weight:600;">
                            📤 Sent to <?= (int)$n['Recipients'] ?> participant(s)
                        </div>
                    </div>

                    <form method="POST" style="margin:0;"
                          onsubmit="return confirm('Delete this notification?');">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="NotificationID"
                               value="<?= (int)$n['NotificationID'] ?>">
                        <button type="submit" class="btn btn-danger btn-sm"
                                title="Delete">
                            🗑️
                        </button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
                 style="width:56px;height:56px;color:#cbd5e1;margin-bottom:14px;">
                <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
            </svg>
            <p>You haven't sent any notifications yet.<br>
               Compose one above ↑</p>
        </div>
    <?php endif; ?>
</div>

<style>
    .template-btn:hover {
        border-color: #6366f1 !important;
        color: #6366f1 !important;
        background: #eef2ff !important;
        transform: translateY(-1px);
    }

    @media (max-width: 900px) {
        div[style*="grid-template-columns:1.2fr 1fr"] {
            grid-template-columns: 1fr !important;
        }
    }
</style>

<script>
/* ============ LIVE PREVIEW ============ */
const eventSelect = document.getElementById('eventSelect');
const messageText = document.getElementById('messageText');
const previewMsg  = document.getElementById('previewMessage');
const previewEvt  = document.getElementById('previewEvent');
const recipientsHint = document.getElementById('recipientsHint');
const charCount   = document.getElementById('charCount');

function updatePreview() {
    /* Event name */
    if (eventSelect && eventSelect.value) {
        const opt = eventSelect.options[eventSelect.selectedIndex];
        const name = opt.textContent.split(' (')[0].trim();
        previewEvt.textContent = name;

        const participants = opt.dataset.participants;
        if (participantsHint) {
            recipientsHint.textContent = participants > 0
                ? `📤 Will be sent to ${participants} participant(s)`
                : '⚠️ No participants registered yet';
        }
    } else {
        previewEvt.textContent = 'Select an event';
        if (recipientsHint) recipientsHint.textContent = '';
    }

    /* Message */
    const msg = messageText ? messageText.value.trim() : '';
    if (msg) {
        previewMsg.textContent = msg;
        previewMsg.style.color = 'var(--text)';
        previewMsg.style.fontStyle = 'normal';
    } else {
        previewMsg.innerHTML =
            '<span style="color:#94a3b8;font-style:italic;">Your message will appear here...</span>';
    }

    /* Character count */
    if (charCount && messageText) {
        charCount.textContent = `${messageText.value.length} / 1000`;
        charCount.style.color = messageText.value.length > 900
            ? '#dc2626' : 'var(--muted)';
    }
}

if (eventSelect) eventSelect.addEventListener('change', updatePreview);
if (messageText) messageText.addEventListener('input', updatePreview);

/* ============ TEMPLATE BUTTONS ============ */
document.querySelectorAll('.template-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        if (!messageText) return;
        messageText.value = btn.dataset.text;
        messageText.focus();
        updatePreview();

        /* Pulse animation */
        messageText.animate([
            { transform: 'scale(1)' },
            { transform: 'scale(1.01)' },
            { transform: 'scale(1)' }
        ], { duration: 250 });
    });
});

updatePreview();
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>