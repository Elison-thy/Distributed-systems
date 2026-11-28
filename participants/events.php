<?php
/* ============================================================
   PC-04 / PC-05: BROWSE + SEARCH + FILTER EVENTS
   Path: participants/events.php
   ============================================================ */
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'participant') {
    header('Location: login.php');
    exit;
}
$participantID = (int)$_SESSION['user_id'];

// ---------- Filters ----------
$q        = trim($_GET['q'] ?? '');
$category = (int)($_GET['category'] ?? 0);
$sticker  = (int)($_GET['sticker']  ?? 0);
$dateFrom = $_GET['date_from'] ?? '';
$dateTo   = $_GET['date_to']   ?? '';
$priceMax = (float)($_GET['price_max'] ?? 0);
$sort     = $_GET['sort'] ?? 'date_asc';
$page     = max(1, (int)($_GET['page'] ?? 1));
$perPage  = 12;
$offset   = ($page - 1) * $perPage;

// ---------- Load filter options ----------
$categories = $conn->query(
    "SELECT CategoryID, CategoryName FROM EventCategories ORDER BY CategoryName"
)->fetch_all(MYSQLI_ASSOC);

$stickers = $conn->query(
    "SELECT StickerID, StickerName, IconEmoji FROM Stickers ORDER BY StickerName"
)->fetch_all(MYSQLI_ASSOC);

// ---------- Build query ----------
$where  = ["e.EventDate >= CURDATE()"];
$types  = '';
$params = [];

if ($q !== '') {
    $where[]  = "(e.EventName LIKE ? OR e.Description LIKE ? OR e.Location LIKE ?)";
    $like     = "%$q%";
    $types   .= 'sss';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
if ($category > 0) {
    $where[]  = "EXISTS (SELECT 1 FROM EventCategoryMapping m
                          WHERE m.EventID = e.EventID AND m.CategoryID = ?)";
    $types   .= 'i';
    $params[] = $category;
}
if ($sticker > 0) {
    $where[]  = "EXISTS (SELECT 1 FROM EventStickers es
                          WHERE es.EventID = e.EventID AND es.StickerID = ?)";
    $types   .= 'i';
    $params[] = $sticker;
}
if ($dateFrom !== '') {
    $where[]  = "e.EventDate >= ?";
    $types   .= 's';
    $params[] = $dateFrom;
}
if ($dateTo !== '') {
    $where[]  = "e.EventDate <= ?";
    $types   .= 's';
    $params[] = $dateTo;
}
if ($priceMax > 0) {
    $where[]  = "EXISTS (SELECT 1 FROM TicketTypes tt
                          WHERE tt.EventID = e.EventID AND tt.Price <= ? AND tt.IsActive = 1)";
    $types   .= 'd';
    $params[] = $priceMax;
}

$whereSql = implode(' AND ', $where);

// Sort
$orderSql = match($sort) {
    'date_desc'  => "e.EventDate DESC, e.StartTime DESC",
    'price_asc'  => "MinPrice ASC, e.EventDate ASC",
    'price_desc' => "MinPrice DESC, e.EventDate ASC",
    default      => "e.EventDate ASC, e.StartTime ASC",
};

// Count total
$countSql  = "SELECT COUNT(*) AS c FROM Events e WHERE $whereSql";
$stmt = $conn->prepare($countSql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$total = (int)$stmt->get_result()->fetch_assoc()['c'];
$stmt->close();
$totalPages = max(1, (int)ceil($total / $perPage));

// Fetch page
$sql = "SELECT e.EventID, e.EventName, e.EventDate, e.StartTime, e.EndTime, e.Location,
               (SELECT MIN(tt.Price) FROM TicketTypes tt
                WHERE tt.EventID = e.EventID AND tt.IsActive = 1) AS MinPrice,
               (SELECT SUM(tt.QuantityTotal - tt.QuantitySold) FROM TicketTypes tt
                WHERE tt.EventID = e.EventID AND tt.IsActive = 1) AS Remaining,
               (SELECT AVG(f.Rating) FROM EventFeedback f
                WHERE f.EventID = e.EventID) AS AvgRating,
               (SELECT o.OrganizerName FROM EventOrganizers eo
                JOIN Organizers o ON o.OrganizerID = eo.OrganizerID
                WHERE eo.EventID = e.EventID LIMIT 1) AS OrganizerName
        FROM Events e
        WHERE $whereSql
        ORDER BY $orderSql
        LIMIT $perPage OFFSET $offset";

// Handle sort by MinPrice — swap to subquery alias
if ($sort === 'price_asc' || $sort === 'price_desc') {
    $sql = str_replace("ORDER BY MinPrice", "ORDER BY MinPrice", $sql);
}

$stmt = $conn->prepare($sql);
if ($types) $stmt->bind_param($types, ...$params);
$stmt->execute();
$events = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ---------- Attach stickers + wishlist status ----------
$eventIDs = array_column($events, 'EventID');
$stickersByEvent  = [];
$wishlistedEvents = [];
if (!empty($eventIDs)) {
    $in = implode(',', array_fill(0, count($eventIDs), '?'));
    $t  = str_repeat('i', count($eventIDs));

    // Stickers
    $stmt = $conn->prepare(
        "SELECT es.EventID, s.IconEmoji, s.StickerName, s.ColorHex
         FROM EventStickers es JOIN Stickers s ON s.StickerID = es.StickerID
         WHERE es.EventID IN ($in)"
    );
    $stmt->bind_param($t, ...$eventIDs);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
        $stickersByEvent[$r['EventID']][] = $r;
    }
    $stmt->close();

    // Wishlist — safe fallback
    try {
        $t2 = 'i' . str_repeat('i', count($eventIDs));
        $params2 = array_merge([$participantID], $eventIDs);
        $stmt = $conn->prepare(
            "SELECT EventID FROM Wishlist
             WHERE ParticipantID = ? AND EventID IN ($in)"
        );
        $stmt->bind_param($t2, ...$params2);
        $stmt->execute();
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $r) {
            $wishlistedEvents[(int)$r['EventID']] = true;
        }
        $stmt->close();
    } catch (mysqli_sql_exception $e) { /* Wishlist table missing */ }
}

$pageTitle = 'Browse Events';
$activeNav = 'events';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <h2>Browse Events</h2>
        <p><?= number_format($total) ?> event<?= $total === 1 ? '' : 's' ?> found</p>
    </div>
    <?php if ($q !== '' || $category || $sticker || $dateFrom || $dateTo || $priceMax): ?>
        <a href="events.php" class="btn btn-ghost">Clear Filters</a>
    <?php endif; ?>
</div>

<!-- Filters -->
<form method="GET" class="card" style="margin-bottom:24px;padding:20px;">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));
                gap:12px;margin-bottom:12px;">
        <div>
            <label class="field-label" style="font-size:12.5px;">Search</label>
            <input type="text" name="q" placeholder="Event name, location..."
                   value="<?= htmlspecialchars($q) ?>">
        </div>
        <div>
            <label class="field-label" style="font-size:12.5px;">Category</label>
            <select name="category">
                <option value="0">All Categories</option>
                <?php foreach ($categories as $c): ?>
                    <option value="<?= (int)$c['CategoryID'] ?>"
                        <?= $category === (int)$c['CategoryID'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($c['CategoryName']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="field-label" style="font-size:12.5px;">Sticker</label>
            <select name="sticker">
                <option value="0">All Stickers</option>
                <?php foreach ($stickers as $s): ?>
                    <option value="<?= (int)$s['StickerID'] ?>"
                        <?= $sticker === (int)$s['StickerID'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($s['IconEmoji'] . ' ' . $s['StickerName']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="field-label" style="font-size:12.5px;">Sort By</label>
            <select name="sort">
                <option value="date_asc"   <?= $sort==='date_asc'  ?'selected':'' ?>>Date (Earliest)</option>
                <option value="date_desc"  <?= $sort==='date_desc' ?'selected':'' ?>>Date (Latest)</option>
                <option value="price_asc"  <?= $sort==='price_asc' ?'selected':'' ?>>Price (Low → High)</option>
                <option value="price_desc" <?= $sort==='price_desc'?'selected':'' ?>>Price (High → Low)</option>
            </select>
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px;">
        <div>
            <label class="field-label" style="font-size:12.5px;">From Date</label>
            <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>">
        </div>
        <div>
            <label class="field-label" style="font-size:12.5px;">To Date</label>
            <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>">
        </div>
        <div>
            <label class="field-label" style="font-size:12.5px;">Max Price (₱)</label>
            <input type="number" name="price_max" min="0" step="50"
                   value="<?= $priceMax > 0 ? htmlspecialchars($priceMax) : '' ?>"
                   placeholder="Any">
        </div>
        <div style="display:flex;align-items:flex-end;gap:8px;">
            <button type="submit" class="btn btn-primary" style="flex:1;">
                🔍 Apply Filters
            </button>
        </div>
    </div>
</form>

<!-- Results grid -->
<?php if ($events): ?>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));
                gap:20px;margin-bottom:24px;">
        <?php foreach ($events as $ev):
            $stickers = $stickersByEvent[$ev['EventID']] ?? [];
            $isWish   = isset($wishlistedEvents[$ev['EventID']]);
            $isPast   = strtotime($ev['EventDate']) < strtotime('today');
            $soldOut  = ($ev['Remaining'] !== null && (int)$ev['Remaining'] <= 0);
        ?>
            <div class="event-card"
                 style="background:#fff;border-radius:16px;overflow:hidden;
                        box-shadow:0 1px 3px rgba(0,0,0,0.04),0 8px 24px -12px rgba(0,0,0,0.08);
                        transition:all 0.3s;position:relative;">

                <!-- Header gradient with stickers -->
                <div style="height:120px;background:linear-gradient(135deg,#ec4899,#8b5cf6);
                            position:relative;padding:12px;">

                    <?php if ($stickers): ?>
                        <div style="display:flex;flex-wrap:wrap;gap:5px;position:relative;z-index:2;">
                            <?php foreach ($stickers as $st): ?>
                                <span style="display:inline-flex;align-items:center;gap:4px;
                                             padding:3px 9px;border-radius:20px;font-size:10px;
                                             font-weight:800;color:#fff;
                                             background:<?= htmlspecialchars($st['ColorHex']) ?>;
                                             text-transform:uppercase;letter-spacing:0.3px;
                                             box-shadow:0 4px 10px rgba(0,0,0,.2);">
                                    <?= htmlspecialchars($st['IconEmoji']) ?>
                                    <?= htmlspecialchars($st['StickerName']) ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Wishlist heart -->
                    <button type="button"
                            class="wish-btn"
                            data-event="<?= (int)$ev['EventID'] ?>"
                            data-on="<?= $isWish ? '1' : '0' ?>"
                            style="position:absolute;top:12px;right:12px;z-index:3;
                                   width:36px;height:36px;border-radius:50%;
                                   background:rgba(255,255,255,0.25);backdrop-filter:blur(10px);
                                   border:1.5px solid rgba(255,255,255,0.4);
                                   display:flex;align-items:center;justify-content:center;
                                   cursor:pointer;transition:0.2s;color:#fff;">
                        <?php if ($isWish): ?>
                            <svg viewBox="0 0 24 24" fill="#ef4444" stroke="#fff"
                                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                 style="width:18px;height:18px;">
                                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                            </svg>
                        <?php else: ?>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                 stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                                 style="width:18px;height:18px;">
                                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                            </svg>
                        <?php endif; ?>
                    </button>

                    <!-- Date pill -->
                    <div style="position:absolute;bottom:12px;left:12px;
                                background:rgba(255,255,255,0.95);color:#0f172a;
                                padding:6px 12px;border-radius:10px;font-weight:800;
                                font-size:12.5px;box-shadow:0 4px 12px rgba(0,0,0,.15);">
                        <?= date('M d', strtotime($ev['EventDate'])) ?> ·
                        <?= date('g:i A', strtotime($ev['StartTime'])) ?>
                    </div>

                    <?php if ($soldOut): ?>
                        <div style="position:absolute;bottom:12px;right:12px;
                                    background:#ef4444;color:#fff;padding:5px 10px;
                                    border-radius:8px;font-weight:800;font-size:11px;">
                            SOLD OUT
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Body -->
                <div style="padding:18px;">
                    <h3 style="font-size:15.5px;font-weight:800;margin-bottom:6px;
                               line-height:1.3;letter-spacing:-0.3px;">
                        <?= htmlspecialchars($ev['EventName']) ?>
                    </h3>

                    <div style="font-size:12.5px;color:var(--muted);margin-bottom:12px;
                                display:flex;flex-direction:column;gap:4px;">
                        <span>📍 <?= htmlspecialchars($ev['Location']) ?></span>
                        <?php if ($ev['OrganizerName']): ?>
                            <span>👤 by <?= htmlspecialchars($ev['OrganizerName']) ?></span>
                        <?php endif; ?>
                        <?php if ($ev['AvgRating']): ?>
                            <span>⭐ <?= number_format((float)$ev['AvgRating'], 1) ?> rating</span>
                        <?php endif; ?>
                    </div>

                    <div style="display:flex;justify-content:space-between;align-items:center;
                                padding-top:12px;border-top:1px solid var(--border);">
                        <div>
                            <?php if ($ev['MinPrice'] !== null): ?>
                                <div style="font-size:11px;color:var(--muted);font-weight:600;">
                                    From
                                </div>
                                <div style="font-size:17px;font-weight:800;color:#059669;">
                                    ₱<?= number_format((float)$ev['MinPrice'], 2) ?>
                                </div>
                            <?php else: ?>
                                <span style="font-size:12px;color:var(--muted);">No tickets</span>
                            <?php endif; ?>
                        </div>

                        <a href="event_details.php?id=<?= (int)$ev['EventID'] ?>"
                           class="btn btn-primary btn-sm">
                            View →
                        </a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
        <div style="display:flex;justify-content:center;gap:6px;flex-wrap:wrap;">
            <?php
                $qs = $_GET;
                $mkUrl = function($p) use ($qs) {
                    $qs['page'] = $p;
                    return '?' . http_build_query($qs);
                };
            ?>
            <?php if ($page > 1): ?>
                <a href="<?= htmlspecialchars($mkUrl($page - 1)) ?>"
                   class="btn btn-ghost btn-sm">← Prev</a>
            <?php endif; ?>

            <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                <?php if ($i === $page): ?>
                    <span class="btn btn-primary btn-sm" style="cursor:default;">
                        <?= $i ?>
                    </span>
                <?php else: ?>
                    <a href="<?= htmlspecialchars($mkUrl($i)) ?>"
                       class="btn btn-ghost btn-sm"><?= $i ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($page < $totalPages): ?>
                <a href="<?= htmlspecialchars($mkUrl($page + 1)) ?>"
                   class="btn btn-ghost btn-sm">Next →</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

<?php else: ?>
    <div class="card">
        <div class="empty">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                 stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
            </svg>
            <p>No events match your filters.<br>
               <a href="events.php">Clear filters</a></p>
        </div>
    </div>
<?php endif; ?>

<style>
    .event-card:hover {
        transform: translateY(-6px);
        box-shadow: 0 20px 40px -16px rgba(236,72,153,0.3) !important;
    }
    .wish-btn:hover { background: rgba(255,255,255,0.4) !important; transform: scale(1.1); }
</style>

<script>
    // Wishlist toggle (AJAX)
    document.querySelectorAll('.wish-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
            const eventID = btn.dataset.event;
            const isOn    = btn.dataset.on === '1';

            try {
                const fd = new FormData();
                fd.append('action', isOn ? 'remove' : 'add');
                fd.append('EventID', eventID);

                const res  = await fetch('wishlist_toggle.php', { method: 'POST', body: fd });
                const json = await res.json();

                if (json.ok) {
                    btn.dataset.on = isOn ? '0' : '1';
                    btn.innerHTML = json.icon_svg;
                    btn.animate([
                        { transform: 'scale(1)' },
                        { transform: 'scale(1.35)' },
                        { transform: 'scale(1)' }
                    ], { duration: 350, easing: 'ease-out' });
                } else if (json.error) {
                    alert(json.error);
                }
            } catch (e) {
                console.error(e);
            }
        });
    });
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>