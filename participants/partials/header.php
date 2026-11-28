<?php
/* ============================================================
   PARTICIPANT SHARED HEADER
   Include in every participant page:
       $pageTitle = '...'; $activeNav = '...';
       include __DIR__ . '/partials/header.php';
   ============================================================ */

if (session_status() === PHP_SESSION_NONE) session_start();

// Auth guard
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'participant') {
    header('Location: login.php');
    exit;
}

$participantID   = (int)$_SESSION['user_id'];
$participantName = $_SESSION['user_name'] ?? 'Participant';

// Unread notifications count
$unreadCount = 0;
if (isset($GLOBALS['conn']) && $GLOBALS['conn'] instanceof mysqli) {
    try {
        $stmt = $GLOBALS['conn']->prepare(
            "SELECT COUNT(*) AS c
             FROM Notifications n
             JOIN EventParticipants ep ON ep.EventID = n.EventID
             WHERE ep.ParticipantID = ? AND n.IsRead = 0"
        );
        $stmt->bind_param('i', $participantID);
        $stmt->execute();
        $unreadCount = (int)$stmt->get_result()->fetch_assoc()['c'];
        $stmt->close();
    } catch (mysqli_sql_exception $e) { /* tables not ready */ }
}

$pageTitle = $pageTitle ?? 'Participant Panel';
$activeNav = $activeNav ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($pageTitle) ?> — EventHub</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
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
        --bg: #f8fafc;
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

    /* ============ SIDEBAR ============ */
    .sidebar {
        width: var(--sidebar-w);
        background: linear-gradient(180deg, #1e1b4b 0%, #4c1d95 100%);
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
        background: linear-gradient(135deg, #ec4899, #f59e0b);
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 8px 20px -6px rgba(236,72,153,0.6);
        flex-shrink: 0;
    }
    .brand-icon svg { width: 22px; height: 22px; color: #fff; }
    .brand-text h1 { font-size: 15px; font-weight: 800; color: #fff; }
    .brand-text p  { font-size: 11px; color: #fbcfe8; margin-top: 2px; }

    .nav-group { padding: 20px 12px 0; }
    .nav-group-title {
        font-size: 10px;
        text-transform: uppercase;
        letter-spacing: 1.2px;
        color: #d8b4fe;
        font-weight: 700;
        padding: 0 12px 10px;
    }
    .nav-item {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 11px 14px;
        border-radius: 10px;
        color: #e9d5ff;
        text-decoration: none;
        font-size: 13.5px;
        font-weight: 500;
        transition: all 0.2s;
        margin-bottom: 2px;
    }
    .nav-item:hover {
        background: rgba(255,255,255,0.08);
        color: #fff;
    }
    .nav-item.active {
        background: linear-gradient(135deg, #ec4899, #8b5cf6);
        color: #fff;
        box-shadow: 0 8px 20px -8px rgba(236,72,153,0.7);
    }
    .nav-item svg { width: 18px; height: 18px; flex-shrink: 0; }
    .nav-item .badge {
        margin-left: auto;
        background: rgba(255,255,255,0.18);
        font-size: 10.5px;
        padding: 2px 8px;
        border-radius: 8px;
        font-weight: 700;
    }
    .nav-item.active .badge { background: rgba(255,255,255,0.28); }
    .nav-item .badge.danger { background: #ef4444; color: #fff; }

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

    /* ============ MAIN ============ */
    .main {
        flex: 1;
        margin-left: var(--sidebar-w);
        min-height: 100vh;
        display: flex;
        flex-direction: column;
    }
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
        text-decoration: none;
    }
    .icon-btn:hover { background: #fce7f3; color: var(--accent); }
    .icon-btn svg { width: 18px; height: 18px; }
    .icon-btn .dot {
        position: absolute;
        top: 6px; right: 6px;
        min-width: 18px; height: 18px;
        padding: 0 5px;
        border-radius: 9px;
        background: var(--danger);
        color: #fff;
        font-size: 10px;
        font-weight: 800;
        display: flex;
        align-items: center;
        justify-content: center;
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
        text-decoration: none;
        color: inherit;
    }
    .user-chip:hover { background: #fce7f3; }
    .avatar {
        width: 32px; height: 32px;
        border-radius: 50%;
        background: linear-gradient(135deg, #ec4899, #8b5cf6);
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

    /* ============ CONTENT ============ */
    .content { padding: 28px 32px 48px; flex: 1; }
    .page-header {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 16px;
        margin-bottom: 24px;
    }
    .page-header h2 {
        font-size: 26px;
        font-weight: 800;
        letter-spacing: -0.5px;
        margin-bottom: 4px;
    }
    .page-header p { color: var(--muted); font-size: 14px; }
    .breadcrumb { font-size: 12.5px; color: var(--muted); margin-bottom: 6px; }
    .breadcrumb a { color: var(--primary); text-decoration: none; font-weight: 600; }
    .breadcrumb a:hover { text-decoration: underline; }

    /* ============ BUTTONS ============ */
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
        background: linear-gradient(135deg, #ec4899, #8b5cf6);
        color: #fff;
        box-shadow: 0 8px 20px -8px rgba(236,72,153,0.7);
    }
    .btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 12px 26px -8px rgba(236,72,153,0.9);
    }
    .btn-ghost {
        background: #fff;
        border: 1.5px solid var(--border);
        color: var(--text);
    }
    .btn-ghost:hover { border-color: var(--primary); color: var(--primary); }
    .btn-danger { background: #fee2e2; color: #b91c1c; border: 1.5px solid #fecaca; }
    .btn-danger:hover { background: #fecaca; }
    .btn-success {
        background: linear-gradient(135deg, #10b981, #059669);
        color: #fff;
        box-shadow: 0 8px 20px -8px rgba(16,185,129,0.7);
    }
    .btn-success:hover { transform: translateY(-2px); }
    .btn-sm { padding: 6px 12px; font-size: 12px; }
    .btn:disabled { opacity: 0.5; cursor: not-allowed; }

    /* ============ CARD ============ */
    .card {
        background: var(--card);
        border-radius: 16px;
        padding: 24px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.04), 0 8px 24px -12px rgba(0,0,0,0.08);
        animation: fadeUp 0.5s ease backwards;
    }
    @keyframes fadeUp {
        from { opacity: 0; transform: translateY(16px); }
        to   { opacity: 1; transform: translateY(0); }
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

    /* ============ FORMS ============ */
    .form-group { margin-bottom: 18px; }
    .field-label {
        display: block;
        margin-bottom: 8px;
        font-size: 13.5px;
        font-weight: 600;
        color: var(--text);
    }
    .field-label .req { color: var(--accent); }
    .field-help { font-size: 12px; color: var(--muted); margin-top: 5px; }
    input[type="text"], input[type="email"], input[type="password"],
    input[type="tel"], input[type="number"], input[type="date"],
    input[type="time"], input[type="datetime-local"], input[type="url"],
    select, textarea {
        width: 100%;
        padding: 12px 14px;
        border: 2px solid var(--border);
        border-radius: 10px;
        font-size: 14px;
        font-family: inherit;
        color: var(--text);
        background: #f9fafb;
        transition: all 0.2s;
    }
    input:focus, select:focus, textarea:focus {
        outline: none;
        border-color: var(--primary);
        background: #fff;
        box-shadow: 0 0 0 4px rgba(99,102,241,0.15);
    }
    input.invalid, select.invalid, textarea.invalid {
        border-color: var(--danger);
        background: #fef2f2;
    }
    textarea { resize: vertical; min-height: 100px; }
    .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }

    /* ============ ALERTS ============ */
    .alert {
        padding: 14px 16px;
        border-radius: 12px;
        margin-bottom: 20px;
        font-size: 13.5px;
        line-height: 1.5;
        display: flex;
        gap: 12px;
        align-items: flex-start;
    }
    .alert svg { flex-shrink: 0; width: 20px; height: 20px; margin-top: 1px; }
    .alert-error   { background: #fef2f2; color: #991b1b; border-left: 4px solid var(--danger); }
    .alert-success { background: #ecfdf5; color: #065f46; border-left: 4px solid var(--success); }
    .alert-warning { background: #fffbeb; color: #92400e; border-left: 4px solid var(--warning); }
    .alert-info    { background: #eff6ff; color: #1e40af; border-left: 4px solid #3b82f6; }
    .alert ul { margin-left: 18px; }

    /* ============ TABLES ============ */
    .table-wrap { overflow-x: auto; }
    table { width: 100%; border-collapse: separate; border-spacing: 0; }
    th {
        text-align: left;
        font-size: 11px;
        text-transform: uppercase;
        letter-spacing: 0.8px;
        color: var(--muted);
        font-weight: 700;
        padding: 10px 8px;
        border-bottom: 1px solid var(--border);
    }
    td {
        padding: 14px 8px;
        font-size: 13.5px;
        border-bottom: 1px solid var(--border);
        vertical-align: middle;
    }
    tr:last-child td { border-bottom: none; }
    tbody tr:hover td { background: #f8fafc; }

    /* ============ EMPTY ============ */
    .empty { text-align: center; padding: 36px 20px; color: var(--muted); }
    .empty svg { width: 52px; height: 52px; color: #cbd5e1; margin-bottom: 14px; }
    .empty p { font-size: 13.5px; line-height: 1.6; }
    .empty a { color: var(--primary); font-weight: 700; text-decoration: none; }
    .empty a:hover { text-decoration: underline; }

    /* ============ OVERLAY ============ */
    .overlay {
        display: none;
        position: fixed;
        inset: 0;
        background: rgba(0,0,0,0.5);
        z-index: 90;
    }
    .overlay.show { display: block; }

    /* ============ RESPONSIVE ============ */
    @media (max-width: 768px) {
        .sidebar { transform: translateX(-100%); box-shadow: 0 0 40px rgba(0,0,0,0.3); }
        .sidebar.open { transform: translateX(0); }
        .main { margin-left: 0; }
        .menu-toggle { display: flex; }
        .topbar { padding: 14px 18px; }
        .content { padding: 20px 18px 40px; }
        .user-chip-info { display: none; }
        .user-chip { padding: 5px; }
        .search-box { max-width: none; }
        .page-header h2 { font-size: 21px; }
        .form-row { grid-template-columns: 1fr; }
    }
</style>
</head>
<body>
<?php include __DIR__ . '/sidebar.php'; ?>
<div class="overlay" id="overlay"></div>
<main class="main">
    <header class="topbar">
        <button class="menu-toggle" id="menuToggle" aria-label="Toggle sidebar">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                 stroke-linecap="round" stroke-linejoin="round">
                <line x1="3" y1="12" x2="21" y2="12"/>
                <line x1="3" y1="6" x2="21" y2="6"/>
                <line x1="3" y1="18" x2="21" y2="18"/>
            </svg>
        </button>

        <form class="search-box" method="GET" action="events.php">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round">
                <circle cx="11" cy="11" r="8"/>
                <line x1="21" y1="21" x2="16.65" y2="16.65"/>
            </svg>
            <input type="text" name="q" placeholder="Search events..." autocomplete="off">
        </form>

        <div class="user-menu">
            <a href="notifications.php" class="icon-btn" title="Notifications">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
                    <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
                </svg>
                <?php if ($unreadCount > 0): ?>
                    <span class="dot"><?= $unreadCount > 99 ? '99+' : $unreadCount ?></span>
                <?php endif; ?>
            </a>

            <a href="profile.php" class="user-chip">
                <div class="avatar"><?= htmlspecialchars(strtoupper(substr($participantName,0,1))) ?></div>
                <div class="user-chip-info">
                    <div class="name"><?= htmlspecialchars($participantName) ?></div>
                    <div class="role">Participant</div>
                </div>
            </a>
        </div>
    </header>
    <div class="content">