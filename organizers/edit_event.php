<?php
/* ============================================================
   UC-05: EDIT EVENT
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
    "SELECT e.* FROM Events e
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

$categories = $conn->query("SELECT CategoryID, CategoryName FROM EventCategories ORDER BY CategoryName")
                   ->fetch_all(MYSQLI_ASSOC);
$stickers   = $conn->query("SELECT StickerID, StickerName, IconEmoji, ColorHex FROM Stickers ORDER BY StickerName")
                   ->fetch_all(MYSQLI_ASSOC);

// Current selections
$currentCats = [];
$r = $conn->query("SELECT CategoryID FROM EventCategoryMapping WHERE EventID = $eventID");
while ($row = $r->fetch_assoc()) $currentCats[] = (int)$row['CategoryID'];

$currentStickers = [];
$r = $conn->query("SELECT StickerID FROM EventStickers WHERE EventID = $eventID");
while ($row = $r->fetch_assoc()) $currentStickers[] = (int)$row['StickerID'];

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $data = [
        'EventName'   => trim($_POST['EventName']   ?? ''),
        'Description' => trim($_POST['Description'] ?? ''),
        'EventDate'   => trim($_POST['EventDate']   ?? ''),
        'StartTime'   => trim($_POST['StartTime']   ?? ''),
        'EndTime'     => trim($_POST['EndTime']     ?? ''),
        'Location'    => trim($_POST['Location']    ?? ''),
    ];
    $categoryIDs = $_POST['categories'] ?? [];
    $stickerIDs  = $_POST['stickers']   ?? [];

    if ($data['EventName'] === '') $errors[] = "Event name is required.";
    if ($data['EventDate'] === '') $errors[] = "Event date is required.";
    if ($data['StartTime'] === '') $errors[] = "Start time is required.";
    if ($data['EndTime']   === '') $errors[] = "End time is required.";
    if ($data['Location']  === '') $errors[] = "Location is required.";
    if (empty($categoryIDs))       $errors[] = "Please select at least one category.";
    if ($data['StartTime'] && $data['EndTime'] &&
        strtotime($data['EndTime']) <= strtotime($data['StartTime'])) {
        $errors[] = "End time must be after start time.";
    }

    if (empty($errors)) {
        try {
            $conn->begin_transaction();

            $stmt = $conn->prepare(
                "UPDATE Events SET EventName=?, Description=?, EventDate=?,
                                    StartTime=?, EndTime=?, Location=?
                 WHERE EventID=?"
            );
            $stmt->bind_param('ssssssi',
                $data['EventName'], $data['Description'], $data['EventDate'],
                $data['StartTime'], $data['EndTime'],   $data['Location'], $eventID);
            $stmt->execute();
            $stmt->close();

            // Refresh category mappings
            $conn->query("DELETE FROM EventCategoryMapping WHERE EventID = $eventID");
            $stmt = $conn->prepare("INSERT INTO EventCategoryMapping (EventID, CategoryID) VALUES (?, ?)");
            foreach ($categoryIDs as $cid) {
                $cid = (int)$cid;
                $stmt->bind_param('ii', $eventID, $cid);
                $stmt->execute();
            }
            $stmt->close();

            // Refresh stickers
            $conn->query("DELETE FROM EventStickers WHERE EventID = $eventID");
            if (!empty($stickerIDs)) {
                $stmt = $conn->prepare("INSERT INTO EventStickers (EventID, StickerID) VALUES (?, ?)");
                foreach ($stickerIDs as $sid) {
                    $sid = (int)$sid;
                    $stmt->bind_param('ii', $eventID, $sid);
                    $stmt->execute();
                }
                $stmt->close();
            }

            $conn->commit();
            $_SESSION['flash_success'] = "Event updated successfully!";
            header('Location: my_events.php'); exit;

        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            $errors[] = "Update failed: " . $e->getMessage();
        }
    }

    $event = array_merge($event, $data);
    $currentCats     = array_map('intval', $categoryIDs);
    $currentStickers = array_map('intval', $stickerIDs);
}

$pageTitle = 'Edit Event';
$activeNav = 'my_events';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <div class="breadcrumb">
            <a href="dashboard.php">Dashboard</a> /
            <a href="my_events.php">My Events</a> / Edit
        </div>
        <h2>Edit Event</h2>
        <p>Update the details for <strong><?= htmlspecialchars($event['EventName']) ?></strong></p>
    </div>
    <a href="my_events.php" class="btn btn-ghost">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
             stroke-linecap="round" stroke-linejoin="round">
            <line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/>
        </svg>
        Back
    </a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
             stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/>
            <line x1="12" y1="16" x2="12.01" y2="16"/>
        </svg>
        <ul><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<form method="POST">
    <div class="card" style="margin-bottom:20px;">
        <div class="card-head"><h3>📝 Event Details</h3></div>

        <div class="form-group">
            <label class="field-label">Event Name <span class="req">*</span></label>
            <input type="text" name="EventName" required maxlength="255"
                   value="<?= htmlspecialchars($event['EventName']) ?>">
        </div>

        <div class="form-group">
            <label class="field-label">Description</label>
            <textarea name="Description" maxlength="5000"><?= htmlspecialchars($event['Description'] ?? '') ?></textarea>
        </div>

        <div class="form-row-3">
            <div class="form-group">
                <label class="field-label">Date <span class="req">*</span></label>
                <input type="date" name="EventDate" required
                       value="<?= htmlspecialchars($event['EventDate']) ?>">
            </div>
            <div class="form-group">
                <label class="field-label">Start Time <span class="req">*</span></label>
                <input type="time" name="StartTime" required
                       value="<?= htmlspecialchars(substr($event['StartTime'],0,5)) ?>">
            </div>
            <div class="form-group">
                <label class="field-label">End Time <span class="req">*</span></label>
                <input type="time" name="EndTime" required
                       value="<?= htmlspecialchars(substr($event['EndTime'],0,5)) ?>">
            </div>
        </div>

        <div class="form-group">
            <label class="field-label">Location <span class="req">*</span></label>
            <input type="text" name="Location" required maxlength="255"
                   value="<?= htmlspecialchars($event['Location']) ?>">
        </div>
    </div>

    <div class="card" style="margin-bottom:20px;">
        <div class="card-head"><h3>🏷️ Categories <span class="req">*</span></h3></div>
        <div class="checkbox-grid">
            <?php foreach ($categories as $c): ?>
                <label class="checkbox-item">
                    <input type="checkbox" name="categories[]" value="<?= (int)$c['CategoryID'] ?>"
                        <?= in_array((int)$c['CategoryID'], $currentCats) ? 'checked' : '' ?>>
                    <span class="check">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                    </span>
                    <?= htmlspecialchars($c['CategoryName']) ?>
                </label>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="card" style="margin-bottom:20px;">
        <div class="card-head"><h3>🎨 Stickers</h3></div>
        <div class="checkbox-grid">
            <?php foreach ($stickers as $s): ?>
                <label class="checkbox-item">
                    <input type="checkbox" name="stickers[]" value="<?= (int)$s['StickerID'] ?>"
                        <?= in_array((int)$s['StickerID'], $currentStickers) ? 'checked' : '' ?>>
                    <span class="check">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                    </span>
                    <?= htmlspecialchars($s['IconEmoji']) ?>
                    <?= htmlspecialchars($s['StickerName']) ?>
                </label>
            <?php endforeach; ?>
        </div>
    </div>

    <div style="display:flex;gap:12px;justify-content:space-between;">
        <a href="delete_event.php?id=<?= $eventID ?>" class="btn btn-danger"
           onclick="return confirm('Delete this event permanently?');">
           🗑️ Delete Event
        </a>
        <div style="display:flex;gap:12px;">
            <a href="my_events.php" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                     stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
                    <polyline points="17 21 17 13 7 13 7 21"/>
                    <polyline points="7 3 7 8 15 8"/>
                </svg>
                Save Changes
            </button>
        </div>
    </div>
</form>

<script>
    document.querySelectorAll('.checkbox-item input').forEach(inp => {
        const sync = () => inp.closest('.checkbox-item').classList.toggle('checked', inp.checked);
        inp.addEventListener('change', sync);
        sync();
    });
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>