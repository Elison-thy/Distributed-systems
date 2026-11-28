<?php
/* ============================================================
   PC-16: WISHLIST
   Path: participants/wishlist.php
   ============================================================ */
session_start();
require_once __DIR__ . '/../config/db.php';

/* ---------- AUTH ---------- */
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'participant') {
    header('Location: login.php');
    exit;
}
$participantID = (int)$_SESSION['user_id'];

/* ---------- AUTO-CREATE TABLE ---------- */
try {
    $conn->query(
        "CREATE TABLE IF NOT EXISTS Wishlist (
            WishlistID    INT AUTO_INCREMENT PRIMARY KEY,
            ParticipantID INT NOT NULL,
            EventID       INT NOT NULL,
            AddedAt       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_wl_participant FOREIGN KEY (ParticipantID)
                REFERENCES Participants(ParticipantID) ON DELETE CASCADE,
            CONSTRAINT fk_wl_event FOREIGN KEY (EventID)
                REFERENCES Events(EventID) ON DELETE CASCADE,
            CONSTRAINT uq_wishlist UNIQUE (ParticipantID, EventID)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
} catch (mysqli_sql_exception $e) { /* ignore */ }

/* ---------- HANDLE: REMOVE ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'remove') {
    $eid = (int)($_POST['EventID'] ?? 0);
    if ($eid) {
        try {
            $stmt = $conn->prepare(
                "DELETE FROM Wishlist WHERE ParticipantID = ? AND EventID = ?"
            );
            $stmt->bind_param('ii', $participantID, $eid);
            $stmt->execute();
            $stmt->close();
            $_SESSION['flash_success'] = "Removed from wishlist.";
        } catch (mysqli_sql_exception $e) {
            $_SESSION['flash_error'] = "Failed to remove: " . $e->getMessage();
        }
    }
    header('Location: wishlist.php');
    exit;
}

/* ---------- HANDLE: CLEAR ALL ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'clear_all') {
    try {
        $stmt = $conn->prepare("DELETE FROM Wishlist WHERE ParticipantID = ?");
        $stmt->bind_param('i', $participantID);
        $stmt->execute();
        $stmt->close();
        $_SESSION['flash_success'] = "Wishlist cleared.";
    } catch (mysqli_sql_exception $e) {
        $_SESSION['flash_error'] = "Failed to clear: " . $e->getMessage();
    }
    header('Location: wishlist.php');
    exit;
}

$success = $_SESSION['flash_success'] ?? '';
$error   = $_SESSION['flash_error']   ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

/* ---------- FETCH WISHLIST ---------- */
$stmt = $conn->prepare(
    "SELECT e.EventID, e.EventName, e.EventDate, e.StartTime, e.EndTime, e.Location,
            w.AddedAt,
            (SELECT MIN(tt.Price) FROM TicketTypes tt
             WHERE tt.EventID = e.EventID AND tt.IsActive = 1) AS MinPrice,
            (SELECT SUM(tt.QuantityTotal - tt.QuantitySold) FROM TicketTypes tt
             WHERE tt.EventID = e.EventID AND tt.IsActive = 1) AS Remaining,
            (SELECT AVG(f.Rating) FROM EventFeedback f
             WHERE f.EventID = e.EventID) AS AvgRating,
            (SELECT o.OrganizerName FROM EventOrganizers eo
             JOIN Organizers o ON o.OrganizerID = eo.OrganizerID
             WHERE eo.EventID = e.EventID LIMIT 1) AS OrganizerName
     FROM Wishlist w
     JOIN Events e ON e.EventID = w.EventID
     WHERE w.ParticipantID = ?
     ORDER BY e.EventDate ASC"
);
$stmt->bind_param('i', $participantID);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* ---------- SPLIT UPCOMING / PAST ---------- */
$today    = strtotime('today');
$upcoming = [];
$past     = [];
foreach ($items as $it) {
    if (strtotime($it['EventDate']) >= $today) {
        $upcoming[] = $it;
    } else {
        $past[] = $it;
    }
}

/* ---------- ATTACH STICKERS ---------- */
$stickersByEvent = [];
if (!empty($items)) {
    $ids = array_column($items, 'EventID');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $t   = str_repeat('i', count($ids));

    try {
        $stmt = $conn->prepare(
            "SELECT es.EventID, s.IconEmoji, s.StickerName, s.ColorHex
             FROM EventStickers es
             JOIN Stickers s ON s.StickerID = es.StickerID
             WHERE es.EventID IN ($in)"
        );
        $stmt->bind_param($t, ...$ids);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
            $stickersByEvent[$r['EventID']][] = $r;
        }
        $stmt->close();
    } catch (mysqli_sql_exception $e) { /* ignore */ }
}

$pageTitle = 'Wishlist';
$activeNav = 'wishlist';
include __DIR__ . '/partials/header.php';
?>

<!-- ============ PAGE HEADER ============ -->
<div class="page-header">
    <div>
        <h2>♡ My Wishlist</h2>
        <p>
            <?= count($items) ?> saved event<?= count($items) === 1 ? '' : 's' ?>
            <?php if ($upcoming): ?>
                · <strong><?= count($upcoming) ?> upcoming</strong>
            <?php endif; ?>
        </p>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <a href="events.php" class="btn btn-ghost">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                 stroke-linecap="round" stroke-linejoin="round">
                <line x1="12" y1="5" x2="12" y2="19"/>
                <line x1="5" y1="12" x2="19" y2="12"/>
            </svg>
            Browse More
        </a>
        <?php if ($items): ?>
            <form method="POST" style="margin:0;"
                  onsubmit="return confirm('Clear your entire wishlist? This cannot be undone.');">
                <input type="hidden" name="action" value="clear_all">
                <button class="btn btn-danger" type="submit">
                    🗑️ Clear All
                </button>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- ============ FLASH MESSAGES ============ -->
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

<?php if ($items): ?>

    <!-- ============ UPCOMING ============ -->
    <?php if ($upcoming): ?>
        <h3 style="font-size:16px;font-weight:800;margin-bottom:14px;
                   display:flex;align-items:center;gap:8px;">
            🟢 Upcoming (<?= count($upcoming) ?>)
        </h3>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));
                    gap:18px;margin-bottom:32px;">
            <?php foreach ($upcoming as $ev): ?>
                <?php
                    $stickers = $stickersByEvent[$ev['EventID']] ?? [];
                    $soldOut  = ($ev['Remaining'] !== null && (int)$ev['Remaining'] <= 0);
                ?>
                <div class="wish-card">
                    <!-- Card header with sticker + remove button -->
                    <div class="wish-card-header">
                        <div class="wish-stickers">
                            <?php if ($stickers): ?>
                                <?php foreach (array_slice($stickers, 0, 2) as $st): ?>
                                    <span class="sticker-badge"
                                          style="background:<?= htmlspecialchars($st['ColorHex']) ?>;">
                                        <?= htmlspecialchars($st['IconEmoji']) ?>
                                        <?= htmlspecialchars($st['StickerName']) ?>
                                    </span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <button type="button"
                                class="remove-wish"
                                data-event="<?= (int)$ev['EventID'] ?>"
                                data-name="<?= htmlspecialchars($ev['EventName'], ENT_QUOTES) ?>"
                                title="Remove from wishlist">
                            <svg viewBox="0 0 24 24" fill="#ef4444" stroke="#fff"
                                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                 style="width:18px;height:18px;">
                                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                            </svg>
                        </button>
                    </div>

                    <!-- Card body -->
                    <div class="wish-card-body">
                        <h4><?= htmlspecialchars($ev['EventName']) ?></h4>

                        <div class="wish-meta">
                            <span>📅 <?= date('D, M d, Y', strtotime($ev['EventDate'])) ?></span>
                            <span>🕐 <?= date('g:i A', strtotime($ev['StartTime'])) ?> –
                                        <?= date('g:i A', strtotime($ev['EndTime'])) ?></span>
                            <span>📍 <?= htmlspecialchars($ev['Location']) ?></span>
                            <?php if ($ev['OrganizerName']): ?>
                                <span>👤 <?= htmlspecialchars($ev['OrganizerName']) ?></span>
                            <?php endif; ?>
                        </div>

                        <?php if ($ev['AvgRating']): ?>
                            <div style="font-size:12.5px;color:#f59e0b;font-weight:700;
                                        margin-top:6px;">
                                ⭐ <?= number_format((float)$ev['AvgRating'], 1) ?>
                            </div>
                        <?php endif; ?>

                        <!-- Card footer: price + actions -->
                        <div class="wish-card-footer">
                            <div>
                                <?php if ($ev['MinPrice'] !== null): ?>
                                    <div style="font-size:10.5px;color:var(--muted);
                                                font-weight:700;text-transform:uppercase;
                                                letter-spacing:0.5px;">
                                        From
                                    </div>
                                    <div style="font-size:17px;font-weight:800;
                                                color:#059669;">
                                        ₱<?= number_format((float)$ev['MinPrice'], 2) ?>
                                    </div>
                                <?php else: ?>
                                    <span style="font-size:12px;color:var(--muted);">
                                        No tickets
                                    </span>
                                <?php endif; ?>
                            </div>

                            <div style="display:flex;gap:6px;">
                                <a href="event_details.php?id=<?= (int)$ev['EventID'] ?>"
                                   class="btn btn-primary btn-sm">
                                    View →
                                </a>
                                <?php if ($soldOut): ?>
                                    <span class="btn btn-ghost btn-sm" style="cursor:default;">
                                        Sold Out
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- ============ PAST ============ ?>
    <?php if ($past): ?>
        <h3 style="font-size:16px;font-weight:800;margin-bottom:14px;
                   display:flex;align-items:center;gap:8px;">
            ⚪ Past (<?= count($past) ?>)
        </h3>
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));
                    gap:18px;opacity:0.7;">
            <?php foreach ($past as $ev): ?>
                <div class="wish-card" style="filter:grayscale(0.3);">
                    <div class="wish-card-header"
                         style="background:linear-gradient(135deg,#94a3b8,#64748b);">
                        <div class="wish-stickers"></div>
                        <button type="button"
                                class="remove-wish"
                                data-event="<?= (int)$ev['EventID'] ?>"
                                data-name="<?= htmlspecialchars($ev['EventName'], ENT_QUOTES) ?>">
                            <svg viewBox="0 0 24 24" fill="#ef4444" stroke="#fff"
                                 stroke-width="2" stroke-linecap="round"
                                 stroke-linejoin="round"
                                 style="width:18px;height:18px;">
                                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                            </svg>
                        </button>
                    </div>
                    <div class="wish-card-body">
                        <h4><?= htmlspecialchars($ev['EventName']) ?></h4>
                        <div class="wish-meta">
                            <span>📅 <?= date('M d, Y', strtotime($ev['EventDate'])) ?></span>
                            <span>📍 <?= htmlspecialchars($ev['Location']) ?></span>
                        </div>
                        <div class="wish-card-footer">
                            <span style="font-size:11.5px;background:#f1f5f9;
                                         color:#64748b;padding:4px 10px;
                                         border-radius:8px;font-weight:700;">
                                ENDED
                            </span>
                            <a href="event_details.php?id=<?= (int)$ev['EventID'] ?>"
                               class="btn btn-ghost btn-sm">View →</a>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php else: ?>
    <!-- ============ EMPTY STATE ============ -->
    <div class="card">
        <div class="empty" style="padding:56px 20px;">
            <div style="font-size:64px;margin-bottom:12px;">♡</div>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
                 style="width:64px;height:64px;color:#cbd5e1;margin-bottom:16px;">
                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
            </svg>
            <h3 style="font-size:18px;font-weight:800;color:var(--text);
                       margin-bottom:8px;">
                Your wishlist is empty
            </h3>
            <p style="max-width:400px;margin:0 auto 20px;line-height:1.6;">
                Tap the ♡ on any event to save it here for later.
                Never miss an event you're interested in!
            </p>
            <a href="events.php" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                     stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"/>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                Discover Events
            </a>
        </div>
    </div>
<?php endif; ?>

<!-- ============ STYLES ============ -->
<style>
    .wish-card {
        background: #fff;
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0 1px 3px rgba(0,0,0,0.04),
                    0 8px 24px -12px rgba(0,0,0,0.08);
        transition: all 0.3s ease;
        display: flex;
        flex-direction: column;
    }
    .wish-card:hover {
        transform: translateY(-5px);
        box-shadow: 0 20px 40px -16px rgba(236,72,153,0.28);
    }

    .wish-card-header {
        height: 78px;
        background: linear-gradient(135deg, #ec4899, #8b5cf6);
        position: relative;
        padding: 12px;
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
    }
    .wish-stickers {
        display: flex;
        flex-wrap: wrap;
        gap: 5px;
        max-width: calc(100% - 50px);
    }
    .sticker-badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 3px 9px;
        border-radius: 20px;
        font-size: 10px;
        font-weight: 800;
        color: #fff;
        text-transform: uppercase;
        letter-spacing: 0.3px;
        box-shadow: 0 4px 10px rgba(0,0,0,0.2);
    }

    .remove-wish {
        width: 36px;
        height: 36px;
        border-radius: 50%;
        background: rgba(255,255,255,0.25);
        backdrop-filter: blur(10px);
        border: 1.5px solid rgba(255,255,255,0.4);
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: 0.2s;
        flex-shrink: 0;
    }
    .remove-wish:hover {
        background: rgba(255,255,255,0.45);
        transform: scale(1.1);
    }

    .wish-card-body {
        padding: 16px 18px 18px;
        flex: 1;
        display: flex;
        flex-direction: column;
    }
    .wish-card-body h4 {
        font-size: 15px;
        font-weight: 800;
        line-height: 1.3;
        margin-bottom: 10px;
        letter-spacing: -0.3px;
    }

    .wish-meta {
        font-size: 12px;
        color: var(--muted);
        display: flex;
        flex-direction: column;
        gap: 4px;
        margin-bottom: 14px;
        flex: 1;
    }

    .wish-card-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding-top: 12px;
        border-top: 1px solid var(--border);
        gap: 10px;
    }

    @media (max-width: 520px) {
        .wish-card-body h4 { font-size: 14px; }
    }
</style>

<!-- ============ JS: Remove via AJAX ============ -->
<script>
    document.querySelectorAll('.remove-wish').forEach(btn => {
        btn.addEventListener('click', async () => {
            const eventID = btn.dataset.event;
            const name    = btn.dataset.name || 'this event';

            if (!confirm(`Remove "${name}" from your wishlist?`)) return;

            // Optimistic UI: fade out the card
            const card = btn.closest('.wish-card');
            if (card) {
                card.style.transition = 'all 0.3s ease';
                card.style.opacity = '0';
                card.style.transform = 'scale(0.9)';
            }

            try {
                const fd = new FormData();
                fd.append('action',  'remove');
                fd.append('EventID', eventID);

                const res  = await fetch('wishlist_toggle.php', {
                    method: 'POST',
                    body: fd
                });
                const json = await res.json();

                if (!json.ok) {
                    // Rollback on error
                    if (card) {
                        card.style.opacity = '1';
                        card.style.transform = '';
                    }
                    alert(json.error || 'Failed to remove.');
                    return;
                }

                // Remove from DOM after animation
                if (card) {
                    setTimeout(() => {
                        card.remove();
                        // Reload if list becomes empty
                        if (document.querySelectorAll('.wish-card').length === 0) {
                            window.location.reload();
                        }
                    }, 300);
                }

            } catch (err) {
                if (card) {
                    card.style.opacity = '1';
                    card.style.transform = '';
                }
                console.error(err);
            }
        });
    });
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>