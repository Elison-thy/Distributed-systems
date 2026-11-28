<?php
/* ============================================================
   UC-17: ATTACH STICKERS TO AN EVENT
   Path: organizers/stickers.php?event=<id>
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'organizer') {
    header('Location: login.php');
    exit;
}
$organizerID = (int)$_SESSION['user_id'];

$eventID = (int)($_GET['event'] ?? 0);
if (!$eventID) { header('Location: my_events.php'); exit; }

/* Verify ownership */
$stmt = $conn->prepare(
    "SELECT e.EventID, e.EventName, e.EventDate, e.Location
     FROM Events e
     JOIN EventOrganizers eo ON eo.EventID = e.EventID
     WHERE e.EventID = ? AND eo.OrganizerID = ?"
);
$stmt->bind_param('ii', $eventID, $organizerID);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$event) {
    $_SESSION['flash_error'] = "Event not found or access denied.";
    header('Location: my_events.php');
    exit;
}

/* Flash */
$success = $_SESSION['flash_success'] ?? '';
$error   = $_SESSION['flash_error']   ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

/* ---------- HANDLE TOGGLE ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    /* Toggle existing sticker */
    if ($action === 'toggle') {
        $sid = (int)($_POST['StickerID'] ?? 0);
        try {
            $chk = $conn->prepare(
                "SELECT EventStickerID FROM EventStickers
                 WHERE EventID = ? AND StickerID = ? LIMIT 1"
            );
            $chk->bind_param('ii', $eventID, $sid);
            $chk->execute();
            $existing = $chk->get_result()->fetch_assoc();
            $chk->close();

            if ($existing) {
                $del = $conn->prepare(
                    "DELETE FROM EventStickers WHERE EventStickerID = ?"
                );
                $del->bind_param('i', $existing['EventStickerID']);
                $del->execute();
                $del->close();
                $_SESSION['flash_success'] = "Sticker removed.";
            } else {
                $ins = $conn->prepare(
                    "INSERT INTO EventStickers (EventID, StickerID) VALUES (?, ?)"
                );
                $ins->bind_param('ii', $eventID, $sid);
                $ins->execute();
                $ins->close();
                $_SESSION['flash_success'] = "Sticker attached!";
            }
        } catch (mysqli_sql_exception $e) {
            $_SESSION['flash_error'] = "Error: " . $e->getMessage();
        }
        header("Location: stickers.php?event=$eventID");
        exit;
    }

    /* Create a new sticker (AJAX) */
    if ($action === 'create') {
        header('Content-Type: application/json');
        $name  = trim($_POST['StickerName'] ?? '');
        $emoji = trim($_POST['IconEmoji']   ?? '🏷️');
        $color = trim($_POST['ColorHex']    ?? '#6366f1');

        if ($name === '') {
            echo json_encode(['ok' => false, 'error' => 'Name required.']);
            exit;
        }
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            echo json_encode(['ok' => false, 'error' => 'Invalid color.']);
            exit;
        }

        try {
            $chk = $conn->prepare(
                "SELECT StickerID FROM Stickers WHERE StickerName = ? LIMIT 1"
            );
            $chk->bind_param('s', $name);
            $chk->execute();
            $exist = $chk->get_result()->fetch_assoc();
            $chk->close();

            if ($exist) {
                echo json_encode([
                    'ok' => true, 'existing' => true,
                    'StickerID' => (int)$exist['StickerID'],
                    'StickerName' => $name,
                ]);
                exit;
            }

            $ins = $conn->prepare(
                "INSERT INTO Stickers (StickerName, IconEmoji, ColorHex)
                 VALUES (?, ?, ?)"
            );
            $ins->bind_param('sss', $name, $emoji, $color);
            $ins->execute();
            $newID = $ins->insert_id;
            $ins->close();

            echo json_encode([
                'ok' => true, 'existing' => false,
                'StickerID' => $newID,
                'StickerName' => $name,
            ]);
            exit;
        } catch (mysqli_sql_exception $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }
}

/* ---------- LOAD DATA ---------- */
$allStickers = $conn->query(
    "SELECT StickerID, StickerName, IconEmoji, ColorHex, Description
     FROM Stickers ORDER BY StickerName"
)->fetch_all(MYSQLI_ASSOC);

$stmt = $conn->prepare(
    "SELECT StickerID FROM EventStickers WHERE EventID = ?"
);
$stmt->bind_param('i', $eventID);
$stmt->execute();
$attached = array_map(
    fn($r) => (int)$r['StickerID'],
    $stmt->get_result()->fetch_all(MYSQLI_ASSOC)
);
$stmt->close();

$pageTitle = 'Stickers · ' . $event['EventName'];
$activeNav = 'my_events';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <div class="breadcrumb">
            <a href="my_events.php">My Events</a> / Stickers
        </div>
        <h2>🏷️ Manage Stickers</h2>
        <p>
            <strong><?= htmlspecialchars($event['EventName']) ?></strong> ·
            <?= date('M d, Y', strtotime($event['EventDate'])) ?>
        </p>
    </div>
    <div style="display:flex;gap:10px;">
        <a href="my_events.php" class="btn btn-ghost">← Back</a>
        <button class="btn btn-primary" onclick="openModal('newStickerModal')">
            + New Sticker
        </button>
    </div>
</div>

<?php if ($success): ?>
    <div class="alert alert-success">
        <div><?= htmlspecialchars($success) ?></div>
    </div>
<?php endif; ?>
<?php if ($error): ?>
    <div class="alert alert-error">
        <div><?= htmlspecialchars($error) ?></div>
    </div>
<?php endif; ?>

<!-- Live preview -->
<div class="card" style="margin-bottom:24px;">
    <div class="card-head"><h3>👁️ Preview</h3></div>
    <div style="max-width:380px;">
        <div style="border:2px solid #e2e8f0;border-radius:16px;overflow:hidden;
                    background:#fff;">
            <div style="height:120px;background:linear-gradient(135deg,#6366f1,#ec4899);
                        position:relative;padding:12px;">
                <div style="display:flex;flex-wrap:wrap;gap:5px;">
                    <?php if (empty($attached)): ?>
                        <span style="color:rgba(255,255,255,0.75);font-size:12px;
                                     font-style:italic;">
                            No stickers attached
                        </span>
                    <?php else: ?>
                        <?php foreach ($allStickers as $s): ?>
                            <?php if (in_array((int)$s['StickerID'], $attached, true)): ?>
                                <span style="display:inline-flex;align-items:center;
                                             gap:4px;padding:4px 10px;border-radius:20px;
                                             font-size:11px;font-weight:800;color:#fff;
                                             background:<?= htmlspecialchars($s['ColorHex']) ?>;
                                             box-shadow:0 4px 10px rgba(0,0,0,.25);
                                             text-transform:uppercase;">
                                    <?= htmlspecialchars($s['IconEmoji']) ?>
                                    <?= htmlspecialchars($s['StickerName']) ?>
                                </span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            <div style="padding:16px;">
                <strong style="font-size:15px;display:block;margin-bottom:4px;">
                    <?= htmlspecialchars($event['EventName']) ?>
                </strong>
                <div style="font-size:12px;color:var(--muted);">
                    📅 <?= date('M d, Y', strtotime($event['EventDate'])) ?>
                    · 📍 <?= htmlspecialchars($event['Location']) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Sticker picker -->
<div class="card">
    <div class="card-head">
        <h3>🎨 Available Stickers</h3>
        <span style="font-size:12px;color:var(--muted);">Click to toggle</span>
    </div>

    <?php if ($allStickers): ?>
        <div style="display:grid;
                    grid-template-columns:repeat(auto-fill,minmax(200px,1fr));
                    gap:12px;">
            <?php foreach ($allStickers as $s):
                $isOn = in_array((int)$s['StickerID'], $attached, true);
            ?>
                <form method="POST" style="margin:0;">
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="StickerID"
                           value="<?= (int)$s['StickerID'] ?>">
                    <button type="submit"
                            style="width:100%;padding:14px 16px;
                                   background:<?= $isOn ? 'color-mix(in srgb, ' . htmlspecialchars($s['ColorHex']) . ' 12%, white)' : '#fff' ?>;
                                   border:2px solid <?= $isOn ? htmlspecialchars($s['ColorHex']) : '#e2e8f0' ?>;
                                   border-radius:12px;cursor:pointer;
                                   font-family:inherit;text-align:left;
                                   transition:0.2s;display:flex;align-items:center;
                                   gap:12px;">
                        <span style="font-size:22px;">
                            <?= htmlspecialchars($s['IconEmoji']) ?>
                        </span>
                        <span style="flex:1;font-weight:700;font-size:13.5px;
                                     color:var(--text);">
                            <?= htmlspecialchars($s['StickerName']) ?>
                        </span>
                        <?php if ($isOn): ?>
                            <span style="color:<?= htmlspecialchars($s['ColorHex']) ?>;
                                         font-weight:800;font-size:18px;">✓</span>
                        <?php else: ?>
                            <span style="color:#cbd5e1;font-size:18px;">+</span>
                        <?php endif; ?>
                    </button>
                </form>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty"><p>No stickers defined. Create one!</p></div>
    <?php endif; ?>
</div>

<!-- New sticker modal -->
<div id="newStickerModal" class="modal-backdrop" style="display:none;">
    <div class="modal">
        <div class="modal-head">
            <h3>Create New Sticker</h3>
            <button class="modal-close" onclick="closeModal('newStickerModal')">×</button>
        </div>
        <div class="form-group">
            <label class="field-label">Sticker Name</label>
            <input type="text" id="nsName" maxlength="50" placeholder="e.g. Trending">
        </div>
        <div class="form-group">
            <label class="field-label">Emoji</label>
            <input type="text" id="nsEmoji" maxlength="10" value="🏷️"
                   style="font-size:20px;text-align:center;">
        </div>
        <div class="form-group">
            <label class="field-label">Color</label>
            <input type="color" id="nsColor" value="#6366f1"
                   style="width:100%;height:48px;padding:4px;cursor:pointer;">
        </div>
        <div style="text-align:center;padding:14px;background:#f8fafc;
                    border-radius:12px;margin-bottom:18px;">
            <span id="nsPreview"
                  style="display:inline-flex;align-items:center;gap:6px;
                         padding:6px 14px;border-radius:20px;font-size:12px;
                         font-weight:800;color:#fff;background:#6366f1;
                         text-transform:uppercase;">
                🏷️ Preview
            </span>
        </div>
        <div id="nsMsg" style="font-size:12.5px;font-weight:600;margin-bottom:12px;"></div>
        <div style="display:flex;gap:10px;justify-content:flex-end;">
            <button class="btn btn-ghost" onclick="closeModal('newStickerModal')">
                Cancel
            </button>
            <button class="btn btn-primary" id="nsSave">Create</button>
        </div>
    </div>
</div>

<style>
    .modal-backdrop {
        position:fixed;inset:0;background:rgba(15,23,42,.7);
        backdrop-filter:blur(6px);display:flex;align-items:center;
        justify-content:center;padding:20px;z-index:999;
    }
    .modal {
        background:#fff;border-radius:18px;padding:26px 28px;
        width:100%;max-width:480px;box-shadow:0 30px 60px -12px rgba(0,0,0,.5);
    }
    .modal-head {
        display:flex;justify-content:space-between;align-items:center;
        margin-bottom:20px;
    }
    .modal-close {
        background:none;border:none;font-size:24px;cursor:pointer;
        color:var(--muted);padding:4px 10px;border-radius:8px;
    }
</style>

<script>
    function openModal(id) {
        document.getElementById(id).style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }
    function closeModal(id) {
        document.getElementById(id).style.display = 'none';
        document.body.style.overflow = '';
    }

    const nsName  = document.getElementById('nsName');
    const nsEmoji = document.getElementById('nsEmoji');
    const nsColor = document.getElementById('nsColor');
    const nsPrev  = document.getElementById('nsPreview');

    function updatePreview() {
        nsPrev.textContent = (nsEmoji.value || '🏷️') + ' ' +
                             (nsName.value.trim() || 'Preview');
        nsPrev.style.background = nsColor.value || '#6366f1';
    }
    [nsName, nsEmoji, nsColor].forEach(el => {
        el.addEventListener('input', updatePreview);
    });
    updatePreview();

    document.getElementById('nsSave').addEventListener('click', async () => {
        const name = nsName.value.trim();
        if (!name) {
            document.getElementById('nsMsg').textContent = '⚠️ Name required.';
            return;
        }

        const fd = new FormData();
        fd.append('action', 'create');
        fd.append('StickerName', name);
        fd.append('IconEmoji', nsEmoji.value || '🏷️');
        fd.append('ColorHex', nsColor.value);

        const res  = await fetch('stickers.php?event=<?= $eventID ?>', {
            method: 'POST', body: fd
        });
        const json = await res.json();

        if (json.ok) {
            window.location.reload();
        } else {
            document.getElementById('nsMsg').textContent = '❌ ' + json.error;
        }
    });
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>