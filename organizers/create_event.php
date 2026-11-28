<?php
/* ============================================================
   UC-04: CREATE EVENT + Inline "Add Category"
   Path: organizers/create_event.php
   ============================================================ */
session_start();
require_once __DIR__ . '/../config/db.php';

// ---------- AUTH GUARD ----------
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'organizer') {
    header('Location: login.php');
    exit;
}
$organizerID = (int)$_SESSION['user_id'];

$errors  = [];
$success = '';

/* ============================================================
   HANDLE: ADD NEW CATEGORY (AJAX — returns JSON)
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_category') {
    header('Content-Type: application/json');

    $name = trim($_POST['CategoryName'] ?? '');
    $desc = trim($_POST['Description']  ?? '');

    if ($name === '') {
        echo json_encode(['ok' => false, 'error' => 'Category name is required.']);
        exit;
    }
    if (mb_strlen($name) > 100) {
        echo json_encode(['ok' => false, 'error' => 'Category name is too long.']);
        exit;
    }

    try {
        $stmt = $conn->prepare(
            "SELECT CategoryID FROM EventCategories WHERE CategoryName = ? LIMIT 1"
        );
        $stmt->bind_param('s', $name);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($existing) {
            echo json_encode([
                'ok'         => true,
                'existing'   => true,
                'CategoryID' => (int)$existing['CategoryID'],
                'CategoryName' => $name,
                'message'    => 'Category already exists — selected for you.'
            ]);
            exit;
        }

        $stmt = $conn->prepare(
            "INSERT INTO EventCategories (CategoryName, Description) VALUES (?, ?)"
        );
        $stmt->bind_param('ss', $name, $desc);
        $stmt->execute();
        $newID = $stmt->insert_id;
        $stmt->close();

        echo json_encode([
            'ok'           => true,
            'existing'     => false,
            'CategoryID'   => $newID,
            'CategoryName' => $name,
            'message'      => 'Category created!'
        ]);
        exit;

    } catch (mysqli_sql_exception $e) {
        echo json_encode(['ok' => false, 'error' => 'Database error: ' . $e->getMessage()]);
        exit;
    }
}

/* ============================================================
   LOAD DATA FOR FORM
   ============================================================ */
$categories = $conn->query(
    "SELECT CategoryID, CategoryName, Description
     FROM EventCategories
     ORDER BY CategoryName"
)->fetch_all(MYSQLI_ASSOC);

$stickers = $conn->query(
    "SELECT StickerID, StickerName, IconEmoji, ColorHex
     FROM Stickers ORDER BY StickerName"
)->fetch_all(MYSQLI_ASSOC);

/* ============================================================
   HANDLE: CREATE EVENT
   ============================================================ */
$data = [
    'EventName'   => '',
    'Description' => '',
    'EventDate'   => '',
    'StartTime'   => '',
    'EndTime'     => '',
    'Location'    => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_event') {

    foreach ($data as $k => $_) {
        $data[$k] = trim($_POST[$k] ?? '');
    }
    $categoryIDs = $_POST['categories'] ?? [];
    $stickerIDs  = $_POST['stickers']   ?? [];

    // ---------- VALIDATION ----------
    if ($data['EventName'] === '')  $errors[] = "Event name is required.";
    if ($data['EventDate'] === '')  $errors[] = "Event date is required.";
    if ($data['StartTime'] === '')  $errors[] = "Start time is required.";
    if ($data['EndTime']   === '')  $errors[] = "End time is required.";
    if ($data['Location']  === '')  $errors[] = "Location is required.";

    if ($data['EventDate'] && strtotime($data['EventDate']) < strtotime('today')) {
        $errors[] = "Event date cannot be in the past.";
    }
    if ($data['StartTime'] && $data['EndTime'] &&
        strtotime($data['EndTime']) <= strtotime($data['StartTime'])) {
        $errors[] = "End time must be after start time.";
    }
    if (empty($categoryIDs)) {
        $errors[] = "Please select at least one category.";
    }

    if (empty($errors)) {
        try {
            $conn->begin_transaction();

            // 1) Insert event
            $stmt = $conn->prepare(
                "INSERT INTO Events
                 (EventName, Description, EventDate, StartTime, EndTime, Location)
                 VALUES (?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param('ssssss',
                $data['EventName'], $data['Description'], $data['EventDate'],
                $data['StartTime'], $data['EndTime'],   $data['Location']);
            $stmt->execute();
            $eventID = $stmt->insert_id;
            $stmt->close();

            // 2) Link organizer
            $stmt = $conn->prepare(
                "INSERT INTO EventOrganizers (EventID, OrganizerID) VALUES (?, ?)"
            );
            $stmt->bind_param('ii', $eventID, $organizerID);
            $stmt->execute();
            $stmt->close();

            // 3) Link categories
            $stmt = $conn->prepare(
                "INSERT INTO EventCategoryMapping (EventID, CategoryID) VALUES (?, ?)"
            );
            foreach ($categoryIDs as $cid) {
                $cid = (int)$cid;
                $stmt->bind_param('ii', $eventID, $cid);
                $stmt->execute();
            }
            $stmt->close();

            // 4) Link stickers
            if (!empty($stickerIDs)) {
                $stmt = $conn->prepare(
                    "INSERT INTO EventStickers (EventID, StickerID) VALUES (?, ?)"
                );
                foreach ($stickerIDs as $sid) {
                    $sid = (int)$sid;
                    $stmt->bind_param('ii', $eventID, $sid);
                    $stmt->execute();
                }
                $stmt->close();
            }

            $conn->commit();
            $_SESSION['flash_success'] = "Event created successfully!";
            header('Location: my_events.php');
            exit;

        } catch (mysqli_sql_exception $e) {
            $conn->rollback();
            $errors[] = "Failed to create event: " . $e->getMessage();
        }
    }
}

/* ============================================================
   PAGE META + HEADER
   ============================================================ */
$pageTitle = 'Create Event';
$activeNav = 'create_event';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <div class="breadcrumb"><a href="dashboard.php">Dashboard</a> / Create Event</div>
        <h2>Create New Event</h2>
        <p>Fill in the details below to publish your event.</p>
    </div>
    <a href="my_events.php" class="btn btn-ghost">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
             stroke-linecap="round" stroke-linejoin="round">
            <line x1="19" y1="12" x2="5" y2="12"/><polyline points="12 19 5 12 12 5"/>
        </svg>
        Back to Events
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

<form method="POST" id="eventForm">
    <input type="hidden" name="action" value="create_event">

    <!-- ================= EVENT DETAILS ================= -->
    <div class="card" style="margin-bottom:20px;">
        <div class="card-head"><h3>📝 Event Details</h3></div>

        <div class="form-group">
            <label class="field-label">Event Name <span class="req">*</span></label>
            <input type="text" name="EventName" maxlength="255" required
                   value="<?= htmlspecialchars($data['EventName']) ?>"
                   placeholder="e.g. Tech Conference 2026">
        </div>

        <div class="form-group">
            <label class="field-label">Description</label>
            <textarea name="Description" maxlength="5000"
                      placeholder="Tell participants what this event is about..."><?= htmlspecialchars($data['Description']) ?></textarea>
        </div>

        <div class="form-row-3">
            <div class="form-group">
                <label class="field-label">Date <span class="req">*</span></label>
                <input type="date" name="EventDate" required
                       min="<?= date('Y-m-d') ?>"
                       value="<?= htmlspecialchars($data['EventDate']) ?>">
            </div>
            <div class="form-group">
                <label class="field-label">Start Time <span class="req">*</span></label>
                <input type="time" name="StartTime" required
                       value="<?= htmlspecialchars($data['StartTime']) ?>">
            </div>
            <div class="form-group">
                <label class="field-label">End Time <span class="req">*</span></label>
                <input type="time" name="EndTime" required
                       value="<?= htmlspecialchars($data['EndTime']) ?>">
            </div>
        </div>

        <div class="form-group">
            <label class="field-label">Location <span class="req">*</span></label>
            <input type="text" name="Location" maxlength="255" required
                   value="<?= htmlspecialchars($data['Location']) ?>"
                   placeholder="e.g. Convention Center, Hall A">
        </div>
    </div>

    <!-- ================= CATEGORIES ================= -->
    <div class="card" style="margin-bottom:20px;">
        <div class="card-head">
            <h3>🏷️ Categories <span class="req">*</span></h3>
            <button type="button" class="btn btn-ghost btn-sm" id="btnAddCategory">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                     stroke-linecap="round" stroke-linejoin="round"
                     style="width:14px;height:14px;">
                    <line x1="12" y1="5" x2="12" y2="19"/>
                    <line x1="5" y1="12" x2="19" y2="12"/>
                </svg>
                New Category
            </button>
        </div>

        <!-- Inline "Add Category" panel (hidden by default) -->
        <div id="newCategoryPanel"
             style="display:none;background:#f8fafc;border:2px dashed #cbd5e1;
                    border-radius:12px;padding:16px;margin-bottom:16px;">
            <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
                <div style="flex:1;min-width:200px;">
                    <label class="field-label" style="font-size:12.5px;margin-bottom:6px;">
                        Category Name <span class="req">*</span>
                    </label>
                    <input type="text" id="newCategoryName" maxlength="100"
                           placeholder="e.g. Photography">
                </div>
                <div style="flex:2;min-width:240px;">
                    <label class="field-label" style="font-size:12.5px;margin-bottom:6px;">
                        Description (optional)
                    </label>
                    <input type="text" id="newCategoryDesc" maxlength="255"
                           placeholder="Short description...">
                </div>
                <div style="display:flex;gap:8px;">
                    <button type="button" class="btn btn-primary btn-sm" id="btnSaveCategory">
                        Save
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm" id="btnCancelCategory">
                        Cancel
                    </button>
                </div>
            </div>
            <div id="categoryMsg" style="font-size:12.5px;margin-top:10px;font-weight:600;"></div>
        </div>

        <!-- Category checkbox grid -->
        <div class="checkbox-grid" id="categoryGrid">
            <?php if ($categories): ?>
                <?php foreach ($categories as $c): ?>
                    <label class="checkbox-item">
                        <input type="checkbox" name="categories[]"
                               value="<?= (int)$c['CategoryID'] ?>">
                        <span class="check">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                 stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="20 6 9 17 4 12"/>
                            </svg>
                        </span>
                        <?= htmlspecialchars($c['CategoryName']) ?>
                    </label>
                <?php endforeach; ?>
            <?php else: ?>
                <p style="color:var(--muted);font-size:13.5px;">
                    No categories yet — click <strong>New Category</strong> to add one.
                </p>
            <?php endif; ?>
        </div>
    </div>

    <!-- ================= STICKERS ================= -->
    <div class="card" style="margin-bottom:20px;">
        <div class="card-head"><h3>🎨 Stickers</h3></div>
        <p style="color:var(--muted);font-size:13px;margin-bottom:14px;">
            Optional visual labels shown on event cards.
        </p>
        <?php if ($stickers): ?>
            <div class="checkbox-grid">
                <?php foreach ($stickers as $s): ?>
                    <label class="checkbox-item">
                        <input type="checkbox" name="stickers[]"
                               value="<?= (int)$s['StickerID'] ?>">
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
        <?php else: ?>
            <p style="color:var(--muted);font-size:13px;">No stickers defined.</p>
        <?php endif; ?>
    </div>

    <div style="display:flex;gap:12px;justify-content:flex-end;">
        <a href="my_events.php" class="btn btn-ghost">Cancel</a>
        <button type="submit" class="btn btn-primary">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                 stroke-linecap="round" stroke-linejoin="round">
                <line x1="12" y1="5" x2="12" y2="19"/>
                <line x1="5" y1="12" x2="19" y2="12"/>
            </svg>
            Create Event
        </button>
    </div>
</form>

<script>
/* ============================================================
   Inline Add Category + Checkbox visual sync
   ============================================================ */
document.addEventListener('DOMContentLoaded', () => {

    /* ---------- Checkbox visual sync ---------- */
    function syncCheckbox(inp) {
        inp.closest('.checkbox-item').classList.toggle('checked', inp.checked);
    }
    document.querySelectorAll('.checkbox-item input').forEach(inp => {
        inp.addEventListener('change', () => syncCheckbox(inp));
        syncCheckbox(inp);
    });

    /* ---------- Add Category panel ---------- */
    const panel    = document.getElementById('newCategoryPanel');
    const nameIn   = document.getElementById('newCategoryName');
    const descIn   = document.getElementById('newCategoryDesc');
    const msg      = document.getElementById('categoryMsg');
    const grid     = document.getElementById('categoryGrid');

    document.getElementById('btnAddCategory').addEventListener('click', () => {
        panel.style.display = 'block';
        nameIn.focus();
    });

    document.getElementById('btnCancelCategory').addEventListener('click', () => {
        panel.style.display = 'none';
        nameIn.value = '';
        descIn.value = '';
        msg.textContent = '';
    });

    document.getElementById('btnSaveCategory').addEventListener('click', async () => {
        const name = nameIn.value.trim();
        const desc = descIn.value.trim();

        if (!name) {
            msg.style.color = '#dc2626';
            msg.textContent = '⚠️ Please enter a category name.';
            return;
        }

        msg.style.color = '#6366f1';
        msg.textContent = 'Saving...';

        try {
            const fd = new FormData();
            fd.append('action', 'add_category');
            fd.append('CategoryName', name);
            fd.append('Description', desc);

            const res  = await fetch('create_event.php', { method: 'POST', body: fd });
            const json = await res.json();

            if (!json.ok) {
                msg.style.color = '#dc2626';
                msg.textContent = '❌ ' + json.error;
                return;
            }

            // Check if the checkbox already exists
            let checkbox = grid.querySelector(`input[value="${json.CategoryID}"]`);

            if (!checkbox) {
                // Remove "no categories" message if present
                const empty = grid.querySelector('p');
                if (empty) empty.remove();

                // Create new checkbox item
                const label = document.createElement('label');
                label.className = 'checkbox-item';
                label.innerHTML = `
                    <input type="checkbox" name="categories[]"
                           value="${json.CategoryID}" checked>
                    <span class="check">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                    </span>
                    ${json.CategoryName.replace(/[<>&"]/g, c => ({
                        '<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;'
                    }[c]))}
                `;
                grid.appendChild(label);

                checkbox = label.querySelector('input');
                checkbox.addEventListener('change', () => syncCheckbox(checkbox));
                syncCheckbox(checkbox);
            } else {
                checkbox.checked = true;
                syncCheckbox(checkbox);
            }

            msg.style.color = '#059669';
            msg.textContent = '✅ ' + json.message;

            // Reset + auto-hide panel
            nameIn.value = '';
            descIn.value = '';
            setTimeout(() => {
                panel.style.display = 'none';
                msg.textContent = '';
            }, 1200);

        } catch (err) {
            msg.style.color = '#dc2626';
            msg.textContent = '❌ Network error: ' + err.message;
        }
    });

    // Enter key inside the new-category name saves
    nameIn.addEventListener('keydown', e => {
        if (e.key === 'Enter') {
            e.preventDefault();
            document.getElementById('btnSaveCategory').click();
        }
    });
});
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>