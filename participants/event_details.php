<?php
/* ============================================================
   PC-06: VIEW EVENT DETAILS
   Path: participants/event_details.php
   ============================================================ */
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'participant') {
    header('Location: login.php');
    exit;
}
$participantID = (int)$_SESSION['user_id'];

$eventID = (int)($_GET['id'] ?? 0);
if (!$eventID) { header('Location: events.php'); exit; }

// ---------- Load event ----------
$stmt = $conn->prepare(
    "SELECT e.*,
            o.OrganizerName, o.Email AS OrganizerEmail, o.ContactNumber AS OrganizerPhone,
            (SELECT AVG(f.Rating) FROM EventFeedback f WHERE f.EventID = e.EventID) AS AvgRating,
            (SELECT COUNT(*) FROM EventFeedback f WHERE f.EventID = e.EventID) AS FeedbackCount,
            (SELECT COUNT(*) FROM EventParticipants ep WHERE ep.EventID = e.EventID) AS ParticipantCount
     FROM Events e
     LEFT JOIN EventOrganizers eo ON eo.EventID = e.EventID
     LEFT JOIN Organizers o ON o.OrganizerID = eo.OrganizerID
     WHERE e.EventID = ? LIMIT 1"
);
$stmt->bind_param('i', $eventID);
$stmt->execute();
$event = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$event) { header('Location: events.php'); exit; }

// ---------- Ticket types ----------
$stmt = $conn->prepare(
    "SELECT TicketTypeID, TicketName, Price, QuantityTotal, QuantitySold, Description
     FROM TicketTypes
     WHERE EventID = ? AND IsActive = 1
     ORDER BY Price ASC"
);
$stmt->bind_param('i', $eventID);
$stmt->execute();
$ticketTypes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ---------- Categories ----------
$stmt = $conn->prepare(
    "SELECT c.CategoryName FROM EventCategoryMapping m
     JOIN EventCategories c ON c.CategoryID = m.CategoryID
     WHERE m.EventID = ?"
);
$stmt->bind_param('i', $eventID);
$stmt->execute();
$cats = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ---------- Stickers ----------
$stmt = $conn->prepare(
    "SELECT s.IconEmoji, s.StickerName, s.ColorHex FROM EventStickers es
     JOIN Stickers s ON s.StickerID = es.StickerID
     WHERE es.EventID = ?"
);
$stmt->bind_param('i', $eventID);
$stmt->execute();
$stickers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ---------- Resources ----------
try {
    $stmt = $conn->prepare(
        "SELECT ResourceName, Description, ResourceFile
         FROM EventResources WHERE EventID = ?"
    );
    $stmt->bind_param('i', $eventID);
    $stmt->execute();
    $resources = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $e) { $resources = []; }

// ---------- Feedback (recent 5) ----------
$stmt = $conn->prepare(
    "SELECT f.Rating, f.FeedbackText, f.FeedbackDate,
            p.FirstName, p.LastName
     FROM EventFeedback f
     JOIN Participants p ON p.ParticipantID = f.ParticipantID
     WHERE f.EventID = ?
     ORDER BY f.FeedbackDate DESC LIMIT 5"
);
$stmt->bind_param('i', $eventID);
$stmt->execute();
$feedbacks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ---------- My tickets for this event ----------
$stmt = $conn->prepare(
    "SELECT TicketID, TicketCode, Quantity, Status
     FROM Tickets
     WHERE EventID = ? AND ParticipantID = ? AND Status IN ('paid','reserved','used')"
);
$stmt->bind_param('ii', $eventID, $participantID);
$stmt->execute();
$myTickets = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// ---------- Wishlist status ----------
$inWishlist = false;
try {
    $stmt = $conn->prepare(
        "SELECT 1 FROM Wishlist WHERE ParticipantID = ? AND EventID = ? LIMIT 1"
    );
    $stmt->bind_param('ii', $participantID, $eventID);
    $stmt->execute();
    $inWishlist = (bool)$stmt->get_result()->fetch_assoc();
    $stmt->close();
} catch (mysqli_sql_exception $e) {}

$isPast = strtotime($event['EventDate']) < strtotime('today');

$pageTitle = $event['EventName'];
$activeNav = 'events';
include __DIR__ . '/partials/header.php';
?>

<div class="breadcrumb" style="margin-bottom:16px;">
    <a href="dashboard.php">Dashboard</a> /
    <a href="events.php">Events</a> /
    <?= htmlspecialchars($event['EventName']) ?>
</div>

<!-- Hero -->
<div class="card" style="margin-bottom:24px;padding:0;overflow:hidden;">
    <div style="background:linear-gradient(135deg,#ec4899,#8b5cf6);
                padding:36px 32px;color:#fff;position:relative;">

        <?php if ($stickers): ?>
            <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:14px;">
                <?php foreach ($stickers as $st): ?>
                    <span style="display:inline-flex;align-items:center;gap:4px;
                                 padding:4px 10px;border-radius:20px;font-size:11px;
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

        <h1 style="font-size:30px;font-weight:800;letter-spacing:-0.8px;
                   margin-bottom:14px;line-height:1.2;">
            <?= htmlspecialchars($event['EventName']) ?>
        </h1>

        <div style="display:flex;gap:20px;flex-wrap:wrap;font-size:14px;opacity:0.95;">
            <span>📅 <?= date('l, M d, Y', strtotime($event['EventDate'])) ?></span>
            <span>🕐 <?= date('g:i A', strtotime($event['StartTime'])) ?> –
                       <?= date('g:i A', strtotime($event['EndTime'])) ?></span>
            <span>📍 <?= htmlspecialchars($event['Location']) ?></span>
        </div>

        <?php if ($event['AvgRating']): ?>
            <div style="margin-top:14px;font-size:14px;opacity:0.95;">
                ⭐ <?= number_format((float)$event['AvgRating'], 1) ?> / 5
                (<?= (int)$event['FeedbackCount'] ?> reviews)
                · 👥 <?= (int)$event['ParticipantCount'] ?> attending
            </div>
        <?php endif; ?>

        <?php if ($isPast): ?>
            <div style="margin-top:16px;display:inline-block;background:rgba(0,0,0,0.3);
                        padding:6px 14px;border-radius:8px;font-size:12px;font-weight:800;
                        text-transform:uppercase;letter-spacing:0.5px;">
                Event Ended
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Main grid -->
<div style="display:grid;grid-template-columns:1.6fr 1fr;gap:20px;">
    <!-- LEFT -->
    <div>
        <!-- Description -->
        <div class="card" style="margin-bottom:20px;">
            <div class="card-head"><h3>📖 About This Event</h3></div>
            <p style="font-size:14px;line-height:1.7;color:#334155;white-space:pre-line;">
                <?= htmlspecialchars($event['Description'] ?: 'No description provided.') ?>
            </p>

            <?php if ($cats): ?>
                <div style="margin-top:16px;display:flex;flex-wrap:wrap;gap:6px;">
                    <?php foreach ($cats as $c): ?>
                        <span style="background:#fce7f3;color:#ec4899;padding:4px 12px;
                                     border-radius:20px;font-size:12px;font-weight:700;">
                            <?= htmlspecialchars($c['CategoryName']) ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Organizer -->
        <?php if ($event['OrganizerName']): ?>
            <div class="card" style="margin-bottom:20px;">
                <div class="card-head"><h3>👤 Organized By</h3></div>
                <div style="display:flex;gap:14px;align-items:center;">
                    <div style="width:54px;height:54px;border-radius:14px;
                                background:linear-gradient(135deg,#ec4899,#8b5cf6);
                                display:flex;align-items:center;justify-content:center;
                                color:#fff;font-weight:800;font-size:20px;">
                        <?= htmlspecialchars(strtoupper(substr($event['OrganizerName'],0,1))) ?>
                    </div>
                    <div>
                        <strong style="font-size:15px;display:block;margin-bottom:3px;">
                            <?= htmlspecialchars($event['OrganizerName']) ?>
                        </strong>
                        <?php if ($event['OrganizerEmail']): ?>
                            <div style="font-size:12.5px;color:var(--muted);">
                                ✉️ <?= htmlspecialchars($event['OrganizerEmail']) ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($event['OrganizerPhone']): ?>
                            <div style="font-size:12.5px;color:var(--muted);">
                                📞 <?= htmlspecialchars($event['OrganizerPhone']) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Resources -->
        <?php if ($resources): ?>
            <div class="card" style="margin-bottom:20px;">
                <div class="card-head"><h3>📎 Downloads</h3></div>
                <?php foreach ($resources as $r): ?>
                    <a href="<?= htmlspecialchars($r['ResourceFile']) ?>" target="_blank"
                       style="display:flex;gap:12px;padding:12px;background:#f8fafc;
                              border-radius:10px;text-decoration:none;color:inherit;
                              margin-bottom:8px;transition:0.2s;"
                       onmouseover="this.style.background='#fce7f3'"
                       onmouseout="this.style.background='#f8fafc'">
                        <div style="width:38px;height:38px;border-radius:10px;
                                    background:#fce7f3;color:#ec4899;display:flex;
                                    align-items:center;justify-content:center;flex-shrink:0;">
                            📄
                        </div>
                        <div style="min-width:0;">
                            <strong style="font-size:13.5px;display:block;">
                                <?= htmlspecialchars($r['ResourceName']) ?>
                            </strong>
                            <?php if ($r['Description']): ?>
                                <span style="font-size:12px;color:var(--muted);">
                                    <?= htmlspecialchars($r['Description']) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Feedback -->
        <?php if ($feedbacks): ?>
            <div class="card">
                <div class="card-head"><h3>💬 Recent Feedback</h3></div>
                <?php foreach ($feedbacks as $f): ?>
                    <div style="padding:14px;background:#f8fafc;border-radius:12px;
                                margin-bottom:10px;">
                        <div style="display:flex;justify-content:space-between;
                                    margin-bottom:6px;">
                            <strong style="font-size:13.5px;">
                                <?= htmlspecialchars($f['FirstName'] . ' ' . substr($f['LastName'],0,1)) ?>.
                            </strong>
                            <span style="color:#f59e0b;font-size:14px;">
                                <?= str_repeat('★', (int)$f['Rating']) ?>
                                <?= str_repeat('☆', 5 - (int)$f['Rating']) ?>
                            </span>
                        </div>
                        <?php if ($f['FeedbackText']): ?>
                            <p style="font-size:13px;color:#334155;line-height:1.5;">
                                <?= htmlspecialchars($f['FeedbackText']) ?>
                            </p>
                        <?php endif; ?>
                        <small style="font-size:11px;color:var(--muted);">
                            <?= date('M d, Y', strtotime($f['FeedbackDate'])) ?>
                        </small>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- RIGHT: Tickets sidebar -->
    <div>
        <!-- Wishlist button -->
        <button type="button"
                class="wish-btn-detail"
                data-event="<?= $eventID ?>"
                data-on="<?= $inWishlist ? '1' : '0' ?>"
                style="width:100%;padding:12px;border-radius:12px;
                       border:2px solid <?= $inWishlist ? '#ec4899' : '#e2e8f0' ?>;
                       background:<?= $inWishlist ? '#fce7f3' : '#fff' ?>;
                       color:<?= $inWishlist ? '#ec4899' : '#64748b' ?>;
                       font-weight:700;font-size:13.5px;cursor:pointer;
                       transition:0.2s;margin-bottom:16px;
                       font-family:inherit;display:flex;align-items:center;
                       justify-content:center;gap:8px;">
            <svg viewBox="0 0 24 24" fill="<?= $inWishlist ? '#ec4899' : 'none' ?>"
                 stroke="currentColor" stroke-width="2" stroke-linecap="round"
                 stroke-linejoin="round" style="width:16px;height:16px;">
                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
            </svg>
            <span><?= $inWishlist ? 'Saved to Wishlist' : 'Save to Wishlist' ?></span>
        </button>

        <!-- My tickets (if any) -->
        <?php if ($myTickets): ?>
            <div class="card" style="margin-bottom:16px;background:#ecfdf5;
                                     border:2px solid #6ee7b7;">
                <h3 style="font-size:14.5px;font-weight:800;color:#065f46;
                           margin-bottom:12px;">✅ You Have Tickets</h3>
                <?php foreach ($myTickets as $tk): ?>
                    <div style="padding:10px;background:#fff;border-radius:8px;
                                margin-bottom:6px;font-size:12.5px;">
                        <div style="display:flex;justify-content:space-between;">
                            <code style="color:#059669;font-weight:800;">
                                <?= htmlspecialchars($tk['TicketCode']) ?>
                            </code>
                            <span style="text-transform:uppercase;font-size:10px;
                                         font-weight:800;color:#059669;">
                                <?= htmlspecialchars($tk['Status']) ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
                <a href="my_tickets.php" class="btn btn-success btn-sm"
                   style="width:100%;justify-content:center;margin-top:8px;">
                    View My Tickets
                </a>
            </div>
        <?php endif; ?>

        <!-- Tickets -->
        <div class="card" style="position:sticky;top:90px;">
            <div class="card-head"><h3>🎟️ Tickets</h3></div>

            <?php if ($isPast): ?>
                <div class="alert alert-warning" style="margin-bottom:0;">
                    <span>This event has already ended.</span>
                </div>
            <?php elseif (!$ticketTypes): ?>
                <div class="empty" style="padding:20px;">
                    <p>No tickets available yet.</p>
                </div>
            <?php else: ?>
                <?php foreach ($ticketTypes as $tt):
                    $remaining = (int)$tt['QuantityTotal'] - (int)$tt['QuantitySold'];
                    $isSoldOut = $remaining <= 0;
                    $pct = $tt['QuantityTotal'] > 0
                        ? round(($tt['QuantitySold'] / $tt['QuantityTotal']) * 100) : 0;
                ?>
                    <div style="padding:16px;border:2px solid
                                <?= $isSoldOut ? '#fecaca' : '#e2e8f0' ?>;
                                border-radius:12px;margin-bottom:12px;
                                <?= $isSoldOut ? 'background:#fef2f2;' : '' ?>">
                        <div style="display:flex;justify-content:space-between;
                                    margin-bottom:8px;">
                            <strong style="font-size:14.5px;">
                                <?= htmlspecialchars($tt['TicketName']) ?>
                            </strong>
                            <strong style="font-size:16px;color:#059669;">
                                <?= (float)$tt['Price'] > 0
                                    ? '₱' . number_format((float)$tt['Price'], 2)
                                    : 'FREE' ?>
                            </strong>
                        </div>

                        <?php if ($tt['Description']): ?>
                            <p style="font-size:12.5px;color:var(--muted);
                                      margin-bottom:10px;">
                                <?= htmlspecialchars($tt['Description']) ?>
                            </p>
                        <?php endif; ?>

                        <div style="height:5px;background:#e2e8f0;border-radius:3px;
                                    overflow:hidden;margin-bottom:6px;">
                            <div style="height:100%;width:<?= $pct ?>%;
                                        background:linear-gradient(90deg,#ec4899,#8b5cf6);
                                        border-radius:3px;"></div>
                        </div>

                        <div style="display:flex;justify-content:space-between;
                                    font-size:11.5px;color:var(--muted);font-weight:600;
                                    margin-bottom:10px;">
                            <span><?= (int)$tt['QuantitySold'] ?> sold</span>
                            <span><?= $isSoldOut ? 'SOLD OUT' : $remaining . ' left' ?></span>
                        </div>

                        <?php if ($isSoldOut): ?>
                            <button class="btn btn-ghost btn-sm" disabled
                                    style="width:100%;justify-content:center;">
                                Sold Out
                            </button>
                        <?php else: ?>
                            <a href="buy_ticket.php?event=<?= $eventID ?>&type=<?= (int)$tt['TicketTypeID'] ?>"
                               class="btn btn-primary btn-sm"
                               style="width:100%;justify-content:center;">
                                Buy Now →
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
    // Wishlist toggle on detail page
    const btn = document.querySelector('.wish-btn-detail');
    if (btn) {
        btn.addEventListener('click', async () => {
            const isOn = btn.dataset.on === '1';
            const fd = new FormData();
            fd.append('action', isOn ? 'remove' : 'add');
            fd.append('EventID', btn.dataset.event);

            try {
                const res = await fetch('wishlist_toggle.php', { method: 'POST', body: fd });
                const json = await res.json();
                if (!json.ok) return;

                btn.dataset.on = isOn ? '0' : '1';
                const on = !isOn;
                btn.style.borderColor = on ? '#ec4899' : '#e2e8f0';
                btn.style.background  = on ? '#fce7f3' : '#fff';
                btn.style.color       = on ? '#ec4899' : '#64748b';
                btn.querySelector('span').textContent = on ? 'Saved to Wishlist' : 'Save to Wishlist';
                btn.querySelector('svg').setAttribute('fill', on ? '#ec4899' : 'none');

                btn.animate([
                    { transform: 'scale(1)' },
                    { transform: 'scale(1.05)' },
                    { transform: 'scale(1)' }
                ], { duration: 300 });
            } catch (e) { console.error(e); }
        });
    }
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>