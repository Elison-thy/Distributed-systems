<?php
/* ============================================================
   UC-06: DELETE EVENT — ownership check + cascade delete
   ============================================================ */
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'organizer') {
    header('Location: login.php'); exit;
}
$organizerID = (int)$_SESSION['user_id'];

$eventID = (int)($_GET['id'] ?? 0);
if (!$eventID) { header('Location: my_events.php'); exit; }

// Verify ownership
$stmt = $conn->prepare(
    "SELECT e.EventName FROM Events e
     JOIN EventOrganizers eo ON eo.EventID = e.EventID
     WHERE e.EventID = ? AND eo.OrganizerID = ?"
);
$stmt->bind_param('ii', $eventID, $organizerID);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$event) {
    $_SESSION['flash_error'] = "Event not found or you don't have permission.";
    header('Location: my_events.php'); exit;
}

// Confirm via POST or GET confirmation page
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $stmt = $conn->prepare("DELETE FROM Events WHERE EventID = ?");
        $stmt->bind_param('i', $eventID);
        $stmt->execute();
        $stmt->close();

        $_SESSION['flash_success'] = "Event \"" . $event['EventName'] . "\" deleted.";
        header('Location: my_events.php'); exit;
    } catch (mysqli_sql_exception $e) {
        $_SESSION['flash_error'] = "Delete failed: " . $e->getMessage();
        header('Location: my_events.php'); exit;
    }
}

// GET → show confirmation page
$pageTitle = 'Delete Event';
$activeNav = 'my_events';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <div class="breadcrumb">
            <a href="my_events.php">My Events</a> / Delete
        </div>
        <h2>Delete Event</h2>
        <p>This action cannot be undone.</p>
    </div>
</div>

<div class="card" style="max-width:560px;margin:auto;text-align:center;padding:36px;">
    <div style="width:72px;height:72px;margin:0 auto 18px;border-radius:20px;
                background:#fef2f2;color:#dc2626;display:flex;align-items:center;
                justify-content:center;">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
             stroke-linecap="round" stroke-linejoin="round" style="width:36px;height:36px;">
            <polyline points="3 6 5 6 21 6"/>
            <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
            <path d="M10 11v6M14 11v6"/>
            <path d="M9 6V4a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/>
        </svg>
    </div>

    <h3 style="font-size:20px;margin-bottom:8px;">Delete "<em><?= htmlspecialchars($event['EventName']) ?></em>"?</h3>
    <p style="color:var(--muted);font-size:14px;line-height:1.6;margin-bottom:24px;">
        All related data will be permanently removed:
        participants, tickets, payments, feedback, stickers, and notifications.
    </p>

    <form method="POST" style="display:flex;gap:12px;justify-content:center;">
        <a href="my_events.php" class="btn btn-ghost">Cancel</a>
        <button type="submit" class="btn btn-danger">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                 stroke-linecap="round" stroke-linejoin="round">
                <polyline points="3 6 5 6 21 6"/>
                <path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/>
            </svg>
            Yes, Delete
        </button>
    </form>
</div>

<?php include __DIR__ . '/partials/footer.php'; ?>