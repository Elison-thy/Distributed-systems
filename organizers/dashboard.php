<?php
/* ============================================================
   EVENT MANAGEMENT SYSTEM — Organizer Dashboard
   Covers: UC-13 (Analytics), links to UC-04 through UC-19
   ============================================================ */

session_start();

// ---------- 1. DB CONFIG ----------
$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'event';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    die("DB connection failed: " . htmlspecialchars($e->getMessage()));
}

// ---------- 2. AUTH GUARD (UC-02) ----------
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'organizer') {
    header('Location: login.php');
    exit;
}

$organizerID   = (int)$_SESSION['user_id'];
$organizerName = $_SESSION['user_name'] ?? 'Organizer';

// ---------- 3. HANDLE LOGOUT (UC-03) ----------
if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    header('Location: login.php');
    exit;
}

// ---------- 4. FETCH DASHBOARD DATA ----------

/* UC-13: Summary stats */
$stats = [
    'total_events'       => 0,
    'total_participants' => 0,
    'total_tickets'      => 0,
    'total_earnings'     => 0.0,
    'avg_rating'         => 0.0,
];

// Total events by this organizer
$stmt = $conn->prepare(
    "SELECT COUNT(*) AS c FROM EventOrganizers WHERE OrganizerID = ?"
);
$stmt->bind_param('i', $organizerID);
$stmt->execute();
$stats['total_events'] = (int)$stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

// Total participants across all events
$stmt = $conn->prepare(
    "SELECT COUNT(DISTINCT ep.ParticipantID) AS c
     FROM EventParticipants ep
     JOIN EventOrganizers eo ON eo.EventID = ep.EventID
     WHERE eo.OrganizerID = ?"
);
$stmt->bind_param('i', $organizerID);
$stmt->execute();
$stats['total_participants'] = (int)$stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

// Total tickets sold (safe fallback if tables don't exist yet)
try {
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS c
         FROM Tickets t
         JOIN EventOrganizers eo ON eo.EventID = t.EventID
         WHERE eo.OrganizerID = ?"
    );
    $stmt->bind_param('i', $organizerID);
    $stmt->execute();
    $stats['total_tickets'] = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();
} catch (mysqli_sql_exception $e) { /* Tickets table not created yet */ }

// Total earnings (safe fallback)
try {
    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM(p.Amount), 0) AS s
         FROM Payments p
         JOIN Tickets t ON t.TicketID = p.TicketID
         JOIN EventOrganizers eo ON eo.EventID = t.EventID
         WHERE eo.OrganizerID = ? AND p.Status = 'completed'"
    );
    $stmt->bind_param('i', $organizerID);
    $stmt->execute();
    $stats['total_earnings'] = (float)$stmt->get_result()->fetch_assoc()['s'];
    $stmt->close();
} catch (mysqli_sql_exception $e) { /* Payments table not created yet */ }

// Average rating
$stmt = $conn->prepare(
    "SELECT COALESCE(AVG(f.Rating), 0) AS r
     FROM EventFeedback f
     JOIN EventOrganizers eo ON eo.EventID = f.EventID
     WHERE eo.OrganizerID = ?"
);
$stmt->bind_param('i', $organizerID);
$stmt->execute();
$stats['avg_rating'] = round((float)$stmt->get_result()->fetch_assoc()['r'], 1);
$stmt->close();

/* UC-18: Events this week */
$weekStart = date('Y-m-d', strtotime('monday this week'));
$weekEnd   = date('Y-m-d', strtotime('sunday this week'));

$stmt = $conn->prepare(
    "SELECT e.EventID, e.EventName, e.EventDate, e.StartTime, e.Location
     FROM Events e
     JOIN EventOrganizers eo ON eo.EventID = e.EventID
     WHERE eo.OrganizerID = ?
       AND e.EventDate BETWEEN ? AND ?
     ORDER BY e.EventDate, e.StartTime"
);
$stmt->bind_param('iss', $organizerID, $weekStart, $weekEnd);
$stmt->execute();
$weekEvents = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* UC-07: My upcoming events (with sticker + ticket count) */
$stmt = $conn->prepare(
    "SELECT e.EventID, e.EventName, e.EventDate, e.StartTime, e.EndTime,
            e.Location,
            (SELECT COUNT(*) FROM EventParticipants ep WHERE ep.EventID = e.EventID) AS Participants,
            (SELECT COALESCE(SUM(t.Quantity), 0) FROM Tickets t WHERE t.EventID = e.EventID) AS TicketsSold
     FROM Events e
     JOIN EventOrganizers eo ON eo.EventID = e.EventID
     WHERE eo.OrganizerID = ?
     ORDER BY e.EventDate DESC
     LIMIT 8"
);
$stmt->bind_param('i', $organizerID);
$stmt->execute();
$myEvents = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* Attach stickers to each event */
$eventIDs = array_column($myEvents, 'EventID');
$stickersByEvent = [];
if (!empty($eventIDs)) {
    $in = implode(',', array_fill(0, count($eventIDs), '?'));
    $types = str_repeat('i', count($eventIDs));
    $stmt = $conn->prepare(
        "SELECT es.EventID, s.StickerName, s.IconEmoji, s.ColorHex
         FROM EventStickers es
         JOIN Stickers s ON s.StickerID = es.StickerID
         WHERE es.EventID IN ($in)"
    );
    $stmt->bind_param($types, ...$eventIDs);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($rows as $r) {
        $stickersByEvent[$r['EventID']][] = $r;
    }
}

/* UC-19: Monthly revenue trend (last 6 months) */
$monthlyRevenue = [];
try {
    $stmt = $conn->prepare(
        "SELECT DATE_FORMAT(p.PaidAt, '%Y-%m') AS Month,
                SUM(p.Amount) AS Revenue
         FROM Payments p
         JOIN Tickets t ON t.TicketID = p.TicketID
         JOIN EventOrganizers eo ON eo.EventID = t.EventID
         WHERE eo.OrganizerID = ? AND p.Status = 'completed'
           AND p.PaidAt >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
         GROUP BY Month
         ORDER BY Month"
    );
    $stmt->bind_param('i', $organizerID);
    $stmt->execute();
    $monthlyRevenue = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $e) { /* fallback below */ }

// Fill missing months with 0
$trend = [];
for ($i = 5; $i >= 0; $i--) {
    $key = date('Y-m', strtotime("-$i months"));
    $trend[$key] = 0;
}
foreach ($monthlyRevenue as $r) {
    if (isset($trend[$r['Month']])) {
        $trend[$r['Month']] = (float)$r['Revenue'];
    }
}

/* UC-16: Top ticket types by revenue */
$topTickets = [];
try {
    $stmt = $conn->prepare(
        "SELECT tt.TicketName, tt.Price,
                COALESCE(SUM(t.Quantity), 0) AS Sold,
                COALESCE(SUM(t.TotalPrice), 0) AS Revenue
         FROM TicketTypes tt
         JOIN Events e ON e.EventID = tt.EventID
         JOIN EventOrganizers eo ON eo.EventID = e.EventID
         LEFT JOIN Tickets t ON t.TicketTypeID = tt.TicketTypeID
         WHERE eo.OrganizerID = ?
         GROUP BY tt.TicketTypeID
         ORDER BY Revenue DESC
         LIMIT 5"
    );
    $stmt->bind_param('i', $organizerID);
    $stmt->execute();
    $topTickets = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
} catch (mysqli_sql_exception $e) { /* fallback */ }

/* UC-12: Recent notifications sent */
$recentNotifs = [];
$stmt = $conn->prepare(
    "SELECT n.Message, n.Timestamp, e.EventName
     FROM Notifications n
     JOIN Events e ON e.EventID = n.EventID
     JOIN EventOrganizers eo ON eo.EventID = e.EventID
     WHERE eo.OrganizerID = ?
     ORDER BY n.Timestamp DESC
     LIMIT 5"
);
$stmt->bind_param('i', $organizerID);
$stmt->execute();
$recentNotifs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Organizer Dashboard — Event Management</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<style>
    :root {
        --primary: #6366f1;
        --primary-dark: #4f46e5;
        --accent: #ec4899;
        --success: #10b981;
        --warning: #f59e0b;
        --danger: #ef4444;
        --cyan: #06b6d4;
        --purple: #8b5cf6;
        --text: #0f172a;
        --muted: #64748b;
        --border: #e2e8f0;
        --bg: #f1f5f9;
        --card: #ffffff;
        --sidebar-w: 260px;
    }

    * { box-sizing: border-box; margin: 0; padding: 0; }

    body {
        font-family: 'Inter', sans-serif;
        background: var(--bg);
        color: var(--text);
        min-height: 100vh;
        display: flex;
    }

    /* ---------- SIDEBAR ---------- */
    .sidebar {
        width: var(--sidebar-w);
        background: linear-gradient(180deg, #1e1b4b 0%, #312e81 100%);
        color: #e0e7ff;
        padding: 24px 0;
        position: fixed;
        top: 0; left: 0; bottom: 0;
        display: flex;
        flex-direction: column;
        transition: transform 0.3s ease;
        z-index: 100;
        overflow-y: auto;
    }

    .brand {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 0 24px 24px;
        border-bottom: 1px solid rgba(255,255,255,0.1);
    }
    .brand-icon {
        width: 42px; height: 42px;
        border-radius: 12px;
        background: linear-gradient(135deg, #6366f1, #ec4899);
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 8px 20px -6px rgba(99,102,241,0.6);
        flex-shrink: 0;
    }
    .brand-icon svg { width: 22px; height: 22px; color: #fff; }
    .brand-text h1 { font-size: 15px; font-weight: 800; color: #fff; }
    .brand-text p  { font-size: 11px; color: #a5b4fc; margin-top: 2px; }

    .nav-group {
        padding: 20px 12px 0;
    }
    .nav-group-title {
        font-size: 10px;
        text-transform: uppercase;
        letter-spacing: 1.2px;
        color: #818cf8;
        font-weight: 700;
        padding: 0 12px 10px;
    }
    .nav-item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 11px 14px;
        border-radius: 10px;
        color: #c7d2fe;
        text-decoration: none;
        font-size: 13.5px;
        font-weight: 500;
        transition: all 0.2s;
        margin-bottom: 2px;
        position: relative;
    }
    .nav-item:hover {
        background: rgba(255,255,255,0.08);
        color: #fff;
    }
    .nav-item.active {
        background: linear-gradient(135deg, #6366f1, #8b5cf6);
        color: #fff;
        box-shadow: 0 8px 20px -8px rgba(99,102,241,0.8);
    }
    .nav-item svg { width: 18px; height: 18px; flex-shrink: 0; }
    .nav-item .badge {
        margin-left: auto;
        background: rgba(255,255,255,0.15);
        font-size: 10.5px;
        padding: 2px 8px;
        border-radius: 8px;
        font-weight: 700;
    }
    .nav-item.active .badge { background: rgba(255,255,255,0.25); }

    .sidebar-footer {
        margin-top: auto;
        padding: 20px 12px 0;
        border-top: 1px solid rgba(255,255,255,0.1);
    }
    .logout-link {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 11px 14px;
        border-radius: 10px;
        color: #fca5a5;
        text-decoration: none;
        font-size: 13.5px;
        font-weight: 600;
        transition: 0.2s;
    }
    .logout-link:hover { background: rgba(239,68,68,0.15); color: #fecaca; }
    .logout-link svg { width: 18px; height: 18px; }

    /* ---------- MAIN ---------- */
    .main {
        flex: 1;
        margin-left: var(--sidebar-w);
        min-height: 100vh;
        display: flex;
        flex-direction: column;
    }

    /* Topbar */
    .topbar {
        background: #fff;
        border-bottom: 1px solid var(--border);
        padding: 16px 32px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        position: sticky;
        top: 0;
        z-index: 50;
    }
    .menu-toggle {
        display: none;
        background: none;
        border: none;
        cursor: pointer;
        padding: 6px;
        border-radius: 8px;
        color: var(--text);
    }
    .menu-toggle:hover { background: var(--bg); }
    .menu-toggle svg { width: 22px; height: 22px; }

    .search-box {
        flex: 1;
        max-width: 400px;
        position: relative;
    }
    .search-box svg {
        position: absolute;
        left: 14px; top: 50%;
        transform: translateY(-50%);
        width: 16px; height: 16px;
        color: #94a3b8;
    }
    .search-box input {
        width: 100%;
        padding: 10px 14px 10px 40px;
        border: 1.5px solid var(--border);
        border-radius: 10px;
        font-size: 13.5px;
        background: var(--bg);
        transition: all 0.2s;
        font-family: inherit;
    }
    .search-box input:focus {
        outline: none;
        border-color: var(--primary);
        background: #fff;
        box-shadow: 0 0 0 3px rgba(99,102,241,0.12);
    }

    .user-menu {
        display: flex;
        align-items: center;
        gap: 14px;
    }
    .icon-btn {
        width: 40px; height: 40px;
        border-radius: 10px;
        background: var(--bg);
        border: none;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        position: relative;
        transition: 0.2s;
        color: var(--muted);
    }
    .icon-btn:hover { background: #e0e7ff; color: var(--primary); }
    .icon-btn svg { width: 18px; height: 18px; }
    .icon-btn .dot {
        position: absolute;
        top: 8px; right: 8px;
        width: 8px; height: 8px;
        border-radius: 50%;
        background: var(--danger);
        border: 2px solid #fff;
    }

    .user-chip {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 6px 14px 6px 6px;
        background: var(--bg);
        border-radius: 30px;
        cursor: pointer;
        transition: 0.2s;
    }
    .user-chip:hover { background: #e0e7ff; }
    .avatar {
        width: 32px; height: 32px;
        border-radius: 50%;
        background: linear-gradient(135deg, #6366f1, #ec4899);
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-weight: 700;
        font-size: 13px;
        flex-shrink: 0;
    }
    .user-chip-info { line-height: 1.2; }
    .user-chip-info .name { font-size: 13px; font-weight: 700; }
    .user-chip-info .role { font-size: 11px; color: var(--muted); font-weight: 500; }

    /* Content */
    .content {
        padding: 28px 32px 48px;
        flex: 1;
    }

    .page-header {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 16px;
        margin-bottom: 24px;
    }
    .greeting h2 {
        font-size: 26px;
        font-weight: 800;
        letter-spacing: -0.5px;
        margin-bottom: 4px;
    }
    .greeting h2 span {
        background: linear-gradient(135deg, #6366f1, #ec4899);
        -webkit-background-clip: text;
        background-clip: text;
        color: transparent;
    }
    .greeting p { color: var(--muted); font-size: 14px; }

    .btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 11px 20px;
        border-radius: 10px;
        font-size: 13.5px;
        font-weight: 700;
        font-family: inherit;
        cursor: pointer;
        border: none;
        text-decoration: none;
        transition: all 0.25s;
        white-space: nowrap;
    }
    .btn svg { width: 16px; height: 16px; }
    .btn-primary {
        background: linear-gradient(135deg, #6366f1, #8b5cf6);
        color: #fff;
        box-shadow: 0 8px 20px -8px rgba(99,102,241,0.7);
    }
    .btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 12px 26px -8px rgba(99,102,241,0.9);
    }
    .btn-ghost {
        background: #fff;
        border: 1.5px solid var(--border);
        color: var(--text);
    }
    .btn-ghost:hover { border-color: var(--primary); color: var(--primary); }

    /* ---------- STAT CARDS ---------- */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
        gap: 18px;
        margin-bottom: 26px;
    }

    .stat-card {
        background: var(--card);
        border-radius: 16px;
        padding: 22px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.04), 0 8px 24px -12px rgba(0,0,0,0.08);
        position: relative;
        overflow: hidden;
        transition: all 0.3s ease;
        animation: fadeUp 0.6s ease backwards;
    }
    .stat-card:nth-child(1) { animation-delay: 0.05s; }
    .stat-card:nth-child(2) { animation-delay: 0.10s; }
    .stat-card:nth-child(3) { animation-delay: 0.15s; }
    .stat-card:nth-child(4) { animation-delay: 0.20s; }
    .stat-card:nth-child(5) { animation-delay: 0.25s; }

    @keyframes fadeUp {
        from { opacity: 0; transform: translateY(16px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    .stat-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 4px 8px rgba(0,0,0,0.04), 0 20px 40px -16px rgba(99,102,241,0.25);
    }
    .stat-card::after {
        content: '';
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 4px;
        border-radius: 16px 16px 0 0;
    }
    .stat-card.c1::after { background: linear-gradient(90deg, #6366f1, #8b5cf6); }
    .stat-card.c2::after { background: linear-gradient(90deg, #06b6d4, #3b82f6); }
    .stat-card.c3::after { background: linear-gradient(90deg, #ec4899, #f43f5e); }
    .stat-card.c4::after { background: linear-gradient(90deg, #10b981, #059669); }
    .stat-card.c5::after { background: linear-gradient(90deg, #f59e0b, #f97316); }

    .stat-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 14px;
    }
    .stat-icon {
        width: 44px; height: 44px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .stat-icon svg { width: 22px; height: 22px; }
    .stat-card.c1 .stat-icon { background: #eef2ff; color: #6366f1; }
    .stat-card.c2 .stat-icon { background: #ecfeff; color: #06b6d4; }
    .stat-card.c3 .stat-icon { background: #fdf2f8; color: #ec4899; }
    .stat-card.c4 .stat-icon { background: #ecfdf5; color: #10b981; }
    .stat-card.c5 .stat-icon { background: #fffbeb; color: #f59e0b; }

    .stat-change {
        font-size: 11.5px;
        font-weight: 700;
        padding: 4px 9px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        gap: 3px;
    }
    .stat-change.up   { background: #ecfdf5; color: #059669; }
    .stat-change.down { background: #fef2f2; color: #dc2626; }

    .stat-value {
        font-size: 30px;
        font-weight: 800;
        letter-spacing: -1px;
        margin-bottom: 4px;
        line-height: 1.1;
    }
    .stat-label {
        font-size: 13px;
        color: var(--muted);
        font-weight: 500;
    }

    /* ---------- CARDS ---------- */
    .grid-2 {
        display: grid;
        grid-template-columns: 1.5fr 1fr;
        gap: 20px;
        margin-bottom: 24px;
    }
    .grid-2-even {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 24px;
    }

    .card {
        background: var(--card);
        border-radius: 16px;
        padding: 24px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.04), 0 8px 24px -12px rgba(0,0,0,0.08);
        animation: fadeUp 0.6s ease backwards;
    }
    .card-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 18px;
    }
    .card-head h3 {
        font-size: 16px;
        font-weight: 800;
        display: flex;
        align-items: center;
        gap: 8px;
        letter-spacing: -0.3px;
    }
    .card-head h3 .emoji { font-size: 18px; }
    .card-head a {
        font-size: 12.5px;
        color: var(--primary);
        text-decoration: none;
        font-weight: 700;
    }
    .card-head a:hover { text-decoration: underline; }

    /* Chart wrapper */
    .chart-wrap {
        position: relative;
        height: 240px;
    }

    /* Events table */
    .events-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
    }
    .events-table th {
        text-align: left;
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 0.8px;
        color: var(--muted);
        font-weight: 700;
        padding: 10px 8px;
        border-bottom: 1px solid var(--border);
    }
    .events-table td {
        padding: 14px 8px;
        font-size: 13.5px;
        border-bottom: 1px solid var(--border);
        vertical-align: middle;
    }
    .events-table tr:last-child td { border-bottom: none; }
    .events-table tr:hover td { background: #f8fafc; }

    .event-cell {
        display: flex;
        align-items: center;
        gap: 12px;
    }
    .event-thumb {
        width: 40px; height: 40px;
        border-radius: 10px;
        background: linear-gradient(135deg, #e0e7ff, #c7d2fe);
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--primary);
        font-weight: 800;
        font-size: 14px;
        flex-shrink: 0;
    }
    .event-info strong {
        display: block;
        font-size: 13.5px;
        font-weight: 700;
        margin-bottom: 2px;
    }
    .event-info span { font-size: 11.5px; color: var(--muted); }

    .sticker {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 3px 9px;
        border-radius: 20px;
        font-size: 10.5px;
        font-weight: 800;
        color: #fff;
        margin: 2px 2px 2px 0;
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }

    .progress-mini {
        width: 90px;
        height: 6px;
        background: var(--border);
        border-radius: 3px;
        overflow: hidden;
    }
    .progress-mini span {
        display: block;
        height: 100%;
        border-radius: 3px;
        background: linear-gradient(90deg, #6366f1, #8b5cf6);
        transition: width 0.4s ease;
    }

    /* Weekly events */
    .week-list { display: flex; flex-direction: column; gap: 10px; }
    .week-item {
        display: flex;
        gap: 14px;
        padding: 12px;
        background: #f8fafc;
        border-radius: 12px;
        border-left: 4px solid var(--primary);
        transition: 0.2s;
    }
    .week-item:hover {
        background: #eef2ff;
        transform: translateX(4px);
    }
    .week-day {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        width: 48px;
        flex-shrink: 0;
        background: #fff;
        border-radius: 8px;
        padding: 6px 0;
        box-shadow: 0 2px 6px rgba(0,0,0,0.05);
    }
    .week-day .d { font-size: 16px; font-weight: 800; color: var(--text); }
    .week-day .m { font-size: 9.5px; color: var(--muted); font-weight: 700; text-transform: uppercase; }
    .week-info { flex: 1; min-width: 0; }
    .week-info strong {
        display: block;
        font-size: 13.5px;
        margin-bottom: 3px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .week-info span {
        font-size: 11.5px;
        color: var(--muted);
        display: flex;
        align-items: center;
        gap: 6px;
    }
    .week-info span svg { width: 11px; height: 11px; }

    /* Ticket breakdown */
    .ticket-row {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 0;
        border-bottom: 1px solid var(--border);
    }
    .ticket-row:last-child { border-bottom: none; }
    .ticket-name {
        flex: 1;
        min-width: 0;
    }
    .ticket-name strong {
        display: block;
        font-size: 13.5px;
        font-weight: 700;
        margin-bottom: 3px;
    }
    .ticket-name span { font-size: 11.5px; color: var(--muted); }
    .ticket-revenue {
        font-weight: 800;
        font-size: 14px;
        color: var(--success);
        white-space: nowrap;
    }

    /* Notifications feed */
    .notif-feed { display: flex; flex-direction: column; gap: 4px; }
    .notif-item {
        display: flex;
        gap: 12px;
        padding: 12px;
        border-radius: 10px;
        transition: 0.2s;
    }
    .notif-item:hover { background: #f8fafc; }
    .notif-icon {
        width: 34px; height: 34px;
        border-radius: 10px;
        background: #eef2ff;
        color: var(--primary);
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .notif-icon svg { width: 16px; height: 16px; }
    .notif-body { flex: 1; min-width: 0; }
    .notif-body p {
        font-size: 13px;
        line-height: 1.4;
        margin-bottom: 4px;
    }
    .notif-body small {
        font-size: 11px;
        color: var(--muted);
    }

    /* Empty state */
    .empty {
        text-align: center;
        padding: 30px 20px;
        color: var(--muted);
    }
    .empty svg {
        width: 48px; height: 48px;
        color: #cbd5e1;
        margin-bottom: 12px;
    }
    .empty p { font-size: 13.5px; }
    .empty a { color: var(--primary); font-weight: 700; text-decoration: none; }

    /* ---------- RESPONSIVE ---------- */
    @media (max-width: 1024px) {
        .grid-2, .grid-2-even { grid-template-columns: 1fr; }
    }

    @media (max-width: 768px) {
        :root { --sidebar-w: 260px; }
        .sidebar {
            transform: translateX(-100%);
            box-shadow: 0 0 40px rgba(0,0,0,0.3);
        }
        .sidebar.open { transform: translateX(0); }
        .main { margin-left: 0; }
        .menu-toggle { display: flex; }
        .topbar { padding: 14px 18px; }
        .content { padding: 20px 18px 40px; }
        .user-chip-info { display: none; }
        .user-chip { padding: 5px; }
        .search-box { max-width: none; }
        .greeting h2 { font-size: 21px; }
        .stat-value { font-size: 24px; }
        .stats-grid { grid-template-columns: repeat(2, 1fr); gap: 12px; }
        .stat-card { padding: 16px; }
        .stat-icon { width: 38px; height: 38px; }
        .stat-icon svg { width: 18px; height: 18px; }
        .events-table { display: block; overflow-x: auto; }
    }

    @media (max-width: 480px) {
        .stats-grid { grid-template-columns: 1fr; }
        .page-header { flex-direction: column; align-items: stretch; }
        .btn { justify-content: center; }
    }

    /* Overlay when sidebar open on mobile */
    .overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0,0,0,0.5);
        z-index: 90;
    }
    .overlay.show { display: block; }
</style>
</head>
<body>

<!-- ================= SIDEBAR ================= -->
<aside class="sidebar" id="sidebar">
    <div class="brand">
        <div class="brand-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="4" width="18" height="18" rx="2"/>
                <line x1="16" y1="2" x2="16" y2="6"/>
                <line x1="8" y1="2" x2="8" y2="6"/>
                <line x1="3" y1="10" x2="21" y2="10"/>
            </svg>
        </div>
        <div class="brand-text">
            <h1>EventHub</h1>
            <p>Organizer Panel</p>
        </div>
    </div>

    <div class="nav-group">
        <div class="nav-group-title">Overview</div>
        <a href="dashboard.php" class="nav-item active">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="3" width="7" height="9"/>
                <rect x="14" y="3" width="7" height="5"/>
                <rect x="14" y="12" width="7" height="9"/>
                <rect x="3" y="16" width="7" height="5"/>
            </svg>
            Dashboard
        </a>
        <a href="weekly.php" class="nav-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="4" width="18" height="18" rx="2"/>
                <line x1="16" y1="2" x2="16" y2="6"/>
                <line x1="8" y1="2" x2="8" y2="6"/>
                <line x1="3" y1="10" x2="21" y2="10"/>
            </svg>
            Weekly Events
            <span class="badge"><?= count($weekEvents) ?></span>
        </a>
        <a href="earnings.php" class="nav-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <line x1="12" y1="1" x2="12" y2="23"/>
                <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
            </svg>
            Earnings
        </a>
    </div>

    <div class="nav-group">
        <div class="nav-group-title">Events</div>
        <a href="create_event.php" class="nav-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <line x1="12" y1="5" x2="12" y2="19"/>
                <line x1="5" y1="12" x2="19" y2="12"/>
            </svg>
            Create Event
        </a>
        <a href="my_events.php" class="nav-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="4" width="18" height="18" rx="2"/>
                <line x1="16" y1="2" x2="16" y2="6"/>
                <line x1="8" y1="2" x2="8" y2="6"/>
                <line x1="3" y1="10" x2="21" y2="10"/>
            </svg>
            My Events
        </a>
        <a href="tickets.php" class="nav-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 8a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4V8z"/>
                <line x1="9" y1="8" x2="9" y2="16" stroke-dasharray="2 2"/>
            </svg>
            Tickets
        </a>
        <a href="stickers.php" class="nav-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/>
                <line x1="7" y1="7" x2="7.01" y2="7"/>
            </svg>
            Stickers
        </a>
    </div>

    <div class="nav-group">
        <div class="nav-group-title">Community</div>
        <a href="participants.php" class="nav-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                <circle cx="9" cy="7" r="4"/>
                <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
            </svg>
            Participants
        </a>
        <a href="feedback.php" class="nav-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
            </svg>
            Feedback
        </a>
        <a href="notify.php" class="nav-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
            </svg>
            Notifications
        </a>
    </div>

    <div class="nav-group">
        <div class="nav-group-title">Account</div>
        <a href="profile.php" class="nav-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                <circle cx="12" cy="7" r="4"/>
            </svg>
            Profile
        </a>
    </div>

    <div class="sidebar-footer">
        <a href= "login.php" class="logout-link"
           onclick="return confirm('Are you sure you want to logout?');">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/>
                <polyline points="16 17 21 12 16 7"/>
                <line x1="21" y1="12" x2="9" y2="12"/>
            </svg>
            Logout
        </a>
    </div>
</aside>

<div class="overlay" id="overlay"></div>

<!-- ================= MAIN ================= -->
<main class="main">

    <!-- Topbar -->
    <header class="topbar">
        <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <line x1="3" y1="12" x2="21" y2="12"/>
                <line x1="3" y1="6" x2="21" y2="6"/>
                <line x1="3" y1="18" x2="21" y2="18"/>
            </svg>
        </button>

        <div class="search-box">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="8"/>
                <line x1="21" y1="21" x2="16.65" y2="16.65"/>
            </svg>
            <input type="text" placeholder="Search events, participants...">
        </div>

        <div class="user-menu">
            <button class="icon-btn" title="Notifications">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                    <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                </svg>
                <?php if (!empty($recentNotifs)): ?><span class="dot"></span><?php endif; ?>
            </button>

            <a href="profile.php" class="user-chip" style="text-decoration:none;color:inherit;">
                <div class="avatar">
                    <?= htmlspecialchars(strtoupper(substr($organizerName, 0, 1))) ?>
                </div>
                <div class="user-chip-info">
                    <div class="name"><?= htmlspecialchars($organizerName) ?></div>
                    <div class="role">Organizer</div>
                </div>
            </a>
        </div>
    </header>

    <!-- Content -->
    <div class="content">

        <div class="page-header">
            <div class="greeting">
                <h2>Welcome back, <span><?= htmlspecialchars($organizerName) ?></span> 👋</h2>
                <p>Here's what's happening with your events today.</p>
            </div>
            <a href="create_event.php" class="btn btn-primary">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                     stroke-linecap="round" stroke-linejoin="round">
                    <line x1="12" y1="5" x2="12" y2="19"/>
                    <line x1="5" y1="12" x2="19" y2="12"/>
                </svg>
                Create New Event
            </a>
        </div>

        <!-- ============ UC-13: STAT CARDS ============ -->
        <div class="stats-grid">
            <div class="stat-card c1">
                <div class="stat-head">
                    <div class="stat-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                             stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="18" rx="2"/>
                            <line x1="16" y1="2" x2="16" y2="6"/>
                            <line x1="8" y1="2" x2="8" y2="6"/>
                            <line x1="3" y1="10" x2="21" y2="10"/>
                        </svg>
                    </div>
                    <span class="stat-change up">Active</span>
                </div>
                <div class="stat-value"><?= number_format($stats['total_events']) ?></div>
                <div class="stat-label">Total Events</div>
            </div>

            <div class="stat-card c2">
                <div class="stat-head">
                    <div class="stat-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                             stroke-linecap="round" stroke-linejoin="round">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                            <circle cx="9" cy="7" r="4"/>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                        </svg>
                    </div>
                </div>
                <div class="stat-value"><?= number_format($stats['total_participants']) ?></div>
                <div class="stat-label">Total Participants</div>
            </div>

            <div class="stat-card c3">
                <div class="stat-head">
                    <div class="stat-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                             stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 8a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4V8z"/>
                        </svg>
                    </div>
                </div>
                <div class="stat-value"><?= number_format($stats['total_tickets']) ?></div>
                <div class="stat-label">Tickets Sold</div>
            </div>

            <div class="stat-card c4">
                <div class="stat-head">
                    <div class="stat-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                             stroke-linecap="round" stroke-linejoin="round">
                            <line x1="12" y1="1" x2="12" y2="23"/>
                            <path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>
                        </svg>
                    </div>
                </div>
                <div class="stat-value">₱<?= number_format($stats['total_earnings'], 2) ?></div>
                <div class="stat-label">Total Earnings</div>
            </div>

            <div class="stat-card c5">
                <div class="stat-head">
                    <div class="stat-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                             stroke-linecap="round" stroke-linejoin="round">
                            <polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>
                        </svg>
                    </div>
                </div>
                <div class="stat-value"><?= $stats['avg_rating'] ?: '—' ?></div>
                <div class="stat-label">Average Rating</div>
            </div>
        </div>

        <!-- ============ UC-19 + UC-18 ROW ============ -->
        <div class="grid-2">
            <!-- Revenue Trend Chart -->
            <div class="card">
                <div class="card-head">
                    <h3><span class="emoji">📈</span> Revenue Trend</h3>
                    <a href="earnings.php">View details →</a>
                </div>
                <div class="chart-wrap">
                    <canvas id="revenueChart"></canvas>
                </div>
            </div>

            <!-- UC-18: Weekly Events -->
            <div class="card">
                <div class="card-head">
                    <h3><span class="emoji">📅</span> This Week</h3>
                    <a href="weekly.php">See all →</a>
                </div>

                <?php if ($weekEvents): ?>
                    <div class="week-list">
                        <?php foreach (array_slice($weekEvents, 0, 4) as $we): ?>
                            <div class="week-item">
                                <div class="week-day">
                                    <div class="d"><?= date('d', strtotime($we['EventDate'])) ?></div>
                                    <div class="m"><?= date('M', strtotime($we['EventDate'])) ?></div>
                                </div>
                                <div class="week-info">
                                    <strong><?= htmlspecialchars($we['EventName']) ?></strong>
                                    <span>
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                                             stroke-linecap="round" stroke-linejoin="round">
                                            <circle cx="12" cy="12" r="10"/>
                                            <polyline points="12 6 12 12 16 14"/>
                                        </svg>
                                        <?= date('g:i A', strtotime($we['StartTime'])) ?>
                                        &nbsp;•&nbsp;
                                        <?= htmlspecialchars($we['Location']) ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                             stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="4" width="18" height="18" rx="2"/>
                            <line x1="16" y1="2" x2="16" y2="6"/>
                            <line x1="8" y1="2" x2="8" y2="6"/>
                            <line x1="3" y1="10" x2="21" y2="10"/>
                        </svg>
                        <p>No events this week.<br><a href="create_event.php">Create one now →</a></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- ============ UC-07: MY EVENTS TABLE ============ -->
        <div class="card" style="margin-bottom:24px;">
            <div class="card-head">
                <h3><span class="emoji">🗓️</span> My Events</h3>
                <a href="my_events.php">Manage all →</a>
            </div>

            <?php if ($myEvents): ?>
                <div style="overflow-x:auto;">
                <table class="events-table">
                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Date & Time</th>
                            <th>Participants</th>
                            <th>Tickets</th>
                            <th>Stickers</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($myEvents as $ev): ?>
                            <tr>
                                <td>
                                    <div class="event-cell">
                                        <div class="event-thumb">
                                            <?= htmlspecialchars(strtoupper(substr($ev['EventName'], 0, 1))) ?>
                                        </div>
                                        <div class="event-info">
                                            <strong><?= htmlspecialchars($ev['EventName']) ?></strong>
                                            <span><?= htmlspecialchars($ev['Location']) ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div style="font-weight:600;">
                                        <?= date('M d, Y', strtotime($ev['EventDate'])) ?>
                                    </div>
                                    <div style="font-size:11.5px;color:var(--muted);">
                                        <?= date('g:i A', strtotime($ev['StartTime'])) ?> –
                                        <?= date('g:i A', strtotime($ev['EndTime'])) ?>
                                    </div>
                                </td>
                                <td>
                                    <strong><?= (int)$ev['Participants'] ?></strong>
                                    <span style="color:var(--muted);font-size:11.5px;">people</span>
                                </td>
                                <td>
                                    <strong><?= (int)$ev['TicketsSold'] ?></strong>
                                    <span style="color:var(--muted);font-size:11.5px;">sold</span>
                                </td>
                                <td>
                                    <?php if (!empty($stickersByEvent[$ev['EventID']])): ?>
                                        <?php foreach ($stickersByEvent[$ev['EventID']] as $st): ?>
                                            <span class="sticker"
                                                  style="background:<?= htmlspecialchars($st['ColorHex']) ?>;">
                                                <?= htmlspecialchars($st['IconEmoji']) ?>
                                                <?= htmlspecialchars($st['StickerName']) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span style="color:var(--muted);font-size:12px;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td style="text-align:right;white-space:nowrap;">
                                    <a href="edit_event.php?id=<?= (int)$ev['EventID'] ?>"
                                       class="btn btn-ghost" style="padding:6px 12px;font-size:12px;">
                                        Edit
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php else: ?>
                <div class="empty">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                         stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="4" width="18" height="18" rx="2"/>
                        <line x1="16" y1="2" x2="16" y2="6"/>
                        <line x1="8" y1="2" x2="8" y2="6"/>
                        <line x1="3" y1="10" x2="21" y2="10"/>
                    </svg>
                    <p>You haven't created any events yet.<br>
                       <a href="create_event.php">Create your first event →</a></p>
                </div>
            <?php endif; ?>
        </div>

        <!-- ============ UC-16 + UC-12 ROW ============ -->
        <div class="grid-2-even">
            <!-- Top Ticket Types -->
            <div class="card">
                <div class="card-head">
                    <h3><span class="emoji">🎟️</span> Top Ticket Types</h3>
                    <a href="tickets.php">Manage →</a>
                </div>

                <?php if ($topTickets): ?>
                    <?php foreach ($topTickets as $t): ?>
                        <div class="ticket-row">
                            <div class="ticket-name">
                                <strong><?= htmlspecialchars($t['TicketName']) ?></strong>
                                <span>
                                    ₱<?= number_format($t['Price'], 2) ?> ×
                                    <?= (int)$t['Sold'] ?> sold
                                </span>
                            </div>
                            <div class="ticket-revenue">
                                ₱<?= number_format($t['Revenue'], 2) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                             stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 8a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4V8z"/>
                        </svg>
                        <p>No ticket types yet.<br>
                           <a href="tickets.php">Set up tickets →</a></p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Recent Notifications -->
            <div class="card">
                <div class="card-head">
                    <h3><span class="emoji">🔔</span> Recent Notifications</h3>
                    <a href="notify.php">Send new →</a>
                </div>

                <?php if ($recentNotifs): ?>
                    <div class="notif-feed">
                        <?php foreach ($recentNotifs as $n): ?>
                            <div class="notif-item">
                                <div class="notif-icon">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                                        <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                                    </svg>
                                </div>
                                <div class="notif-body">
                                    <p><?= htmlspecialchars($n['Message']) ?></p>
                                    <small>
                                        <?= htmlspecialchars($n['EventName']) ?> •
                                        <?= date('M d, g:i A', strtotime($n['Timestamp'])) ?>
                                    </small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"
                             stroke-linecap="round" stroke-linejoin="round">
                            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                            <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                        </svg>
                        <p>No notifications sent yet.<br>
                           <a href="notify.php">Send one →</a></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

    </div>
</main>

<script>
/* ============================================================
   DASHBOARD — Interactions
   ============================================================ */

/* ---------- Sidebar toggle (mobile) ---------- */
const sidebar = document.getElementById('sidebar');
const overlay = document.getElementById('overlay');
const menuToggle = document.getElementById('menuToggle');

menuToggle.addEventListener('click', () => {
    sidebar.classList.toggle('open');
    overlay.classList.toggle('show');
});
overlay.addEventListener('click', () => {
    sidebar.classList.remove('open');
    overlay.classList.remove('show');
});

/* ---------- Revenue Chart (Chart.js) ---------- */
const chartLabels = <?= json_encode(array_map(
    fn($k) => date('M Y', strtotime($k . '-01')),
    array_keys($trend)
)) ?>;
const chartData = <?= json_encode(array_values($trend)) ?>;

const ctx = document.getElementById('revenueChart').getContext('2d');
const gradient = ctx.createLinearGradient(0, 0, 0, 240);
gradient.addColorStop(0, 'rgba(99,102,241,0.35)');
gradient.addColorStop(1, 'rgba(99,102,241,0.0)');

new Chart(ctx, {
    type: 'line',
    data: {
        labels: chartLabels,
        datasets: [{
            label: 'Revenue (₱)',
            data: chartData,
            borderColor: '#6366f1',
            backgroundColor: gradient,
            borderWidth: 3,
            fill: true,
            tension: 0.4,
            pointBackgroundColor: '#fff',
            pointBorderColor: '#6366f1',
            pointBorderWidth: 3,
            pointRadius: 5,
            pointHoverRadius: 7,
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#0f172a',
                padding: 12,
                titleFont: { family: 'Inter', size: 12, weight: '700' },
                bodyFont:  { family: 'Inter', size: 13 },
                callbacks: {
                    label: (c) => '₱' + Number(c.parsed.y).toLocaleString(undefined, {minimumFractionDigits: 2})
                }
            }
        },
        scales: {
            x: {
                grid: { display: false },
                ticks: { font: { family: 'Inter', size: 11 }, color: '#94a3b8' }
            },
            y: {
                beginAtZero: true,
                grid: { color: '#f1f5f9' },
                ticks: {
                    font: { family: 'Inter', size: 11 },
                    color: '#94a3b8',
                    callback: (v) => '₱' + Number(v).toLocaleString()
                }
            }
        }
    }
});
</script>

</body>
</html>
<?php $conn->close(); ?>