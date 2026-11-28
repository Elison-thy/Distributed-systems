<?php
/* ============================================================
   EVENT MANAGEMENT SYSTEM — Organizer Registration (Modern UI)
   Single file: DB + logic + HTML/CSS/JS (MySQLi)
   ============================================================ */

session_start();

// ---------- 1. DATABASE CONFIG ----------
$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'event';

// ---------- 2. CONNECT WITH MYSQLI ----------
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    die("<p style='color:red'>Database connection failed: "
        . htmlspecialchars($e->getMessage()) . "</p>");
}

// ---------- 3. AUTO-ADD PasswordHash COLUMN IF MISSING ----------
$check = $conn->query(
    "SELECT COUNT(*) AS c FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'Organizers'
       AND COLUMN_NAME = 'PasswordHash'"
);
if ((int)$check->fetch_assoc()['c'] === 0) {
    $conn->query(
        "ALTER TABLE Organizers
         ADD COLUMN PasswordHash VARCHAR(255) NOT NULL AFTER Email"
    );
}

// ---------- 4. HANDLE FORM SUBMISSION ----------
$errors  = [];
$success = false;
$organizerName = $contactNumber = $email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $organizerName = trim($_POST['OrganizerName'] ?? '');
    $contactNumber = trim($_POST['ContactNumber'] ?? '');
    $email         = trim($_POST['Email']         ?? '');
    $password      = $_POST['Password']        ?? '';
    $confirm       = $_POST['ConfirmPassword'] ?? '';

    if ($organizerName === '') {
        $errors[] = "Organizer name is required.";
    } elseif (mb_strlen($organizerName) > 255) {
        $errors[] = "Organizer name must be 255 characters or fewer.";
    }

    if ($email === '') {
        $errors[] = "Email is required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    } elseif (mb_strlen($email) > 255) {
        $errors[] = "Email must be 255 characters or fewer.";
    }

    if ($contactNumber !== '' && mb_strlen($contactNumber) > 20) {
        $errors[] = "Contact number must be 20 characters or fewer.";
    }

    if (strlen($password) < 6) {
        $errors[] = "Password must be at least 6 characters.";
    }
    if ($password !== $confirm) {
        $errors[] = "Passwords do not match.";
    }

    if (empty($errors)) {
        try {
            $stmt = $conn->prepare(
                "SELECT OrganizerID FROM Organizers WHERE Email = ?"
            );
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $exists = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($exists) {
                $errors[] = "This email is already registered as an Organizer.";
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $contactParam = ($contactNumber !== '') ? $contactNumber : null;

                $stmt = $conn->prepare(
                    "INSERT INTO Organizers
                     (OrganizerName, ContactNumber, Email, PasswordHash)
                     VALUES (?, ?, ?, ?)"
                );
                $stmt->bind_param('ssss',
                    $organizerName, $contactParam, $email, $passwordHash);
                $stmt->execute();
                $stmt->close();

                $_SESSION['flash_success'] =
                    'Registration successful. Sign in to open your organizer dashboard.';
                header('Location: login.php');
                exit;
            }
        } catch (mysqli_sql_exception $e) {
            $errors[] = "Database error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Organizer Registration — Event Management</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
    :root {
        --primary: #6366f1;
        --primary-dark: #4f46e5;
        --accent: #ec4899;
        --success: #10b981;
        --danger: #ef4444;
        --warning: #f59e0b;
        --text: #1f2937;
        --muted: #6b7280;
        --border: #e5e7eb;
        --bg-input: #f9fafb;
    }

    * { box-sizing: border-box; margin: 0; padding: 0; }

    html, body { height: 100%; }

    body {
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 20px;
        color: var(--text);
        background: #0f172a;
        overflow-x: hidden;
        position: relative;
    }

    /* ---------- Animated gradient background ---------- */
    body::before {
        content: '';
        position: fixed;
        inset: -50%;
        background:
            radial-gradient(circle at 20% 30%, #6366f1 0%, transparent 40%),
            radial-gradient(circle at 80% 70%, #ec4899 0%, transparent 40%),
            radial-gradient(circle at 50% 50%, #8b5cf6 0%, transparent 50%);
        filter: blur(80px);
        opacity: 0.55;
        z-index: -2;
        animation: drift 20s ease-in-out infinite;
    }

    /* Floating orbs */
    .orb {
        position: fixed;
        border-radius: 50%;
        filter: blur(60px);
        opacity: 0.35;
        z-index: -1;
        pointer-events: none;
    }
    .orb-1 { width: 300px; height: 300px; background: #6366f1;
             top: -80px; left: -80px; animation: float1 12s ease-in-out infinite; }
    .orb-2 { width: 250px; height: 250px; background: #ec4899;
             bottom: -60px; right: -60px; animation: float2 15s ease-in-out infinite; }
    .orb-3 { width: 200px; height: 200px; background: #06b6d4;
             top: 40%; right: 10%; animation: float3 18s ease-in-out infinite; }

    @keyframes drift {
        0%, 100% { transform: translate(0, 0) rotate(0deg); }
        50%      { transform: translate(5%, -5%) rotate(15deg); }
    }
    @keyframes float1 {
        0%, 100% { transform: translate(0, 0); }
        50%      { transform: translate(40px, 60px); }
    }
    @keyframes float2 {
        0%, 100% { transform: translate(0, 0); }
        50%      { transform: translate(-50px, -40px); }
    }
    @keyframes float3 {
        0%, 100% { transform: translate(0, 0) scale(1); }
        50%      { transform: translate(-30px, 50px) scale(1.15); }
    }

    /* ---------- Card ---------- */
    .container {
        width: 100%;
        max-width: 520px;
        background: rgba(255, 255, 255, 0.98);
        backdrop-filter: blur(20px);
        -webkit-backdrop-filter: blur(20px);
        border-radius: 24px;
        padding: 44px 40px 36px;
        box-shadow:
            0 30px 60px -12px rgba(0, 0, 0, 0.35),
            0 0 0 1px rgba(255, 255, 255, 0.6) inset;
        position: relative;
        overflow: hidden;
        animation: cardIn 0.7s cubic-bezier(0.16, 1, 0.3, 1);
    }

    @keyframes cardIn {
        from { opacity: 0; transform: translateY(40px) scale(0.96); }
        to   { opacity: 1; transform: translateY(0)    scale(1); }
    }

    /* Top gradient stripe */
    .container::before {
        content: '';
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 5px;
        background: linear-gradient(90deg, #6366f1, #ec4899, #06b6d4, #6366f1);
        background-size: 300% 100%;
        animation: stripeSlide 6s linear infinite;
    }
    @keyframes stripeSlide {
        0%   { background-position: 0% 50%; }
        100% { background-position: 300% 50%; }
    }

    /* ---------- Header ---------- */
    .header { text-align: center; margin-bottom: 32px; }

    .icon-badge {
        width: 72px; height: 72px;
        margin: 0 auto 18px;
        border-radius: 20px;
        background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 50%, #ec4899 100%);
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 12px 28px -8px rgba(99, 102, 241, 0.6);
        animation: badgePop 0.6s cubic-bezier(0.34, 1.56, 0.64, 1) 0.2s both;
    }
    @keyframes badgePop {
        from { opacity: 0; transform: scale(0.3) rotate(-30deg); }
        to   { opacity: 1; transform: scale(1)   rotate(0deg); }
    }
    .icon-badge svg { width: 38px; height: 38px; color: #fff; }

    h2 {
        font-size: 26px;
        font-weight: 800;
        color: var(--text);
        letter-spacing: -0.5px;
        margin-bottom: 6px;
    }
    .subtitle {
        font-size: 14px;
        color: var(--muted);
        font-weight: 500;
    }

    /* ---------- Alerts ---------- */
    .alert {
        padding: 14px 16px;
        border-radius: 12px;
        margin-bottom: 20px;
        font-size: 13.5px;
        line-height: 1.5;
        display: flex;
        gap: 12px;
        align-items: flex-start;
        animation: slideDown 0.4s ease;
    }
    @keyframes slideDown {
        from { opacity: 0; transform: translateY(-10px); }
        to   { opacity: 1; transform: translateY(0); }
    }
    .alert svg { flex-shrink: 0; width: 20px; height: 20px; margin-top: 1px; }
    .alert-error   { background: #fef2f2; color: #991b1b; border-left: 4px solid var(--danger); }
    .alert-success { background: #ecfdf5; color: #065f46; border-left: 4px solid var(--success); }
    .alert ul { margin-left: 18px; }
    .alert li { margin-bottom: 3px; }
    .alert a {
        color: inherit;
        font-weight: 700;
        text-decoration: underline;
        text-underline-offset: 2px;
    }

    /* ---------- Form fields ---------- */
    .form-group {
        margin-bottom: 18px;
        position: relative;
        animation: fieldIn 0.5s ease backwards;
    }
    .form-group:nth-child(1) { animation-delay: 0.10s; }
    .form-group:nth-child(2) { animation-delay: 0.15s; }
    .form-group:nth-child(3) { animation-delay: 0.20s; }
    .form-group:nth-child(4) { animation-delay: 0.25s; }
    .form-group:nth-child(5) { animation-delay: 0.30s; }
    @keyframes fieldIn {
        from { opacity: 0; transform: translateY(12px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    label.field-label {
        display: flex;
        align-items: center;
        gap: 6px;
        margin-bottom: 8px;
        color: var(--text);
        font-weight: 600;
        font-size: 13.5px;
    }
    .req { color: var(--accent); font-weight: 800; }

    .input-wrap { position: relative; }

    .input-wrap .leading-icon {
        position: absolute;
        left: 14px; top: 50%;
        transform: translateY(-50%);
        width: 18px; height: 18px;
        color: #9ca3af;
        pointer-events: none;
        transition: color 0.2s;
    }

    input[type="text"], input[type="email"],
    input[type="password"], input[type="tel"] {
        width: 100%;
        padding: 13px 44px 13px 42px;
        border: 2px solid var(--border);
        border-radius: 12px;
        font-size: 14.5px;
        font-family: inherit;
        color: var(--text);
        background: var(--bg-input);
        transition: all 0.25s ease;
    }
    input::placeholder { color: #9ca3af; }

    input:hover { border-color: #c7d2fe; background: #fff; }

    input:focus {
        outline: none;
        border-color: var(--primary);
        background: #fff;
        box-shadow: 0 0 0 4px rgba(99, 102, 241, 0.15);
    }
    input:focus ~ .leading-icon { color: var(--primary); }

    /* Validation states */
    input.valid   { border-color: var(--success); background: #f0fdf4; }
    input.invalid { border-color: var(--danger);  background: #fef2f2; }

    .input-wrap .status-icon {
        position: absolute;
        right: 14px; top: 50%;
        transform: translateY(-50%);
        width: 20px; height: 20px;
        opacity: 0;
        transition: opacity 0.25s;
    }
    input.valid   ~ .status-icon.valid,
    input.invalid ~ .status-icon.invalid { opacity: 1; }

    /* Password toggle */
    .toggle-pass {
        position: absolute;
        right: 12px; top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        cursor: pointer;
        color: #9ca3af;
        padding: 6px;
        border-radius: 6px;
        transition: all 0.2s;
        display: flex;
        align-items: center;
    }
    .toggle-pass:hover { color: var(--primary); background: rgba(99,102,241,0.08); }
    .toggle-pass svg { width: 18px; height: 18px; }
    .toggle-pass .eye-off { display: none; }
    .toggle-pass.active .eye-on  { display: none; }
    .toggle-pass.active .eye-off { display: block; }

    /* Password strength */
    .strength-bar {
        display: flex;
        gap: 4px;
        margin-top: 8px;
        height: 4px;
    }
    .strength-bar span {
        flex: 1;
        background: var(--border);
        border-radius: 2px;
        transition: background 0.3s;
    }
    .strength-text {
        font-size: 12px;
        color: var(--muted);
        margin-top: 6px;
        font-weight: 600;
        min-height: 16px;
    }

    /* ---------- Button ---------- */
    .btn {
        width: 100%;
        padding: 14px;
        background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 50%, #ec4899 100%);
        background-size: 200% 200%;
        color: #fff;
        border: none;
        border-radius: 12px;
        font-size: 15px;
        font-weight: 700;
        font-family: inherit;
        letter-spacing: 0.3px;
        cursor: pointer;
        margin-top: 8px;
        position: relative;
        overflow: hidden;
        transition: all 0.3s ease;
        box-shadow: 0 10px 24px -8px rgba(99, 102, 241, 0.65);
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
    }
    .btn:hover:not(:disabled) {
        background-position: 100% 50%;
        transform: translateY(-2px);
        box-shadow: 0 16px 32px -8px rgba(99, 102, 241, 0.75);
    }
    .btn:active:not(:disabled) { transform: translateY(0); }
    .btn:disabled { opacity: 0.75; cursor: not-allowed; }

    .btn .spinner {
        width: 18px; height: 18px;
        border: 2.5px solid rgba(255,255,255,0.35);
        border-top-color: #fff;
        border-radius: 50%;
        animation: spin 0.7s linear infinite;
        display: none;
    }
    .btn.loading .spinner { display: block; }
    .btn.loading .btn-text { opacity: 0.85; }
    @keyframes spin { to { transform: rotate(360deg); } }

    /* ---------- Switch link ---------- */
    .switch-link {
        text-align: center;
        margin-top: 24px;
        font-size: 13.5px;
        color: var(--muted);
    }
    .switch-link a {
        color: var(--primary);
        text-decoration: none;
        font-weight: 700;
        transition: color 0.2s;
    }
    .switch-link a:hover { color: var(--primary-dark); text-decoration: underline; }

    /* ---------- Success overlay ---------- */
    .success-overlay {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.85);
        backdrop-filter: blur(8px);
        display: none;
        align-items: center;
        justify-content: center;
        z-index: 999;
        animation: fadeIn 0.3s ease;
    }
    .success-overlay.show { display: flex; }
    @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }

    .success-card {
        background: #fff;
        padding: 40px 36px;
        border-radius: 24px;
        text-align: center;
        max-width: 380px;
        box-shadow: 0 30px 60px -12px rgba(0,0,0,0.5);
        animation: popIn 0.5s cubic-bezier(0.34, 1.56, 0.64, 1);
    }
    @keyframes popIn {
        from { opacity: 0; transform: scale(0.7); }
        to   { opacity: 1; transform: scale(1); }
    }

    .check-circle {
        width: 88px; height: 88px;
        margin: 0 auto 22px;
        border-radius: 50%;
        background: linear-gradient(135deg, #10b981, #059669);
        display: flex;
        align-items: center;
        justify-content: center;
        box-shadow: 0 12px 30px -6px rgba(16, 185, 129, 0.6);
        animation: pulse 1.6s ease-in-out infinite;
    }
    @keyframes pulse {
        0%, 100% { box-shadow: 0 12px 30px -6px rgba(16, 185, 129, 0.6); }
        50%      { box-shadow: 0 12px 42px -4px rgba(16, 185, 129, 0.9); }
    }
    .check-circle svg {
        width: 44px; height: 44px;
        color: #fff;
        stroke-dasharray: 100;
        stroke-dashoffset: 100;
        animation: drawCheck 0.5s 0.3s ease forwards;
    }
    @keyframes drawCheck { to { stroke-dashoffset: 0; } }

    .success-card h3 {
        font-size: 22px;
        color: var(--text);
        margin-bottom: 8px;
        font-weight: 800;
    }
    .success-card p {
        color: var(--muted);
        font-size: 14px;
        margin-bottom: 24px;
        line-height: 1.6;
    }
    .success-card .btn { margin-top: 0; }

    /* Confetti pieces */
    .confetti {
        position: fixed;
        width: 10px; height: 10px;
        top: -20px;
        z-index: 1000;
        pointer-events: none;
        animation: fall linear forwards;
    }
    @keyframes fall {
        to {
            transform: translateY(105vh) rotate(720deg);
            opacity: 0;
        }
    }

    /* ---------- Responsive ---------- */
    @media (max-width: 520px) {
        .container { padding: 32px 24px 28px; border-radius: 20px; }
        h2 { font-size: 22px; }
        .icon-badge { width: 60px; height: 60px; }
        .icon-badge svg { width: 32px; height: 32px; }
    }
</style>
</head>
<body>

<div class="orb orb-1"></div>
<div class="orb orb-2"></div>
<div class="orb orb-3"></div>

<div class="container">
    <div class="header">
        <div class="icon-badge">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M20 7h-4V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2H4a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2z"/>
                <path d="M10 7V5h4v2"/>
                <path d="M8 12h.01M16 12h.01M12 12h.01M8 16h.01M12 16h.01M16 16h.01"/>
            </svg>
        </div>
        <h2>Organizer Registration</h2>
        <p class="subtitle">Create your account to start managing events</p>
    </div>

    <?php if ($errors): ?>
        <div class="alert alert-error">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"/>
                <line x1="12" y1="8" x2="12" y2="12"/>
                <line x1="12" y1="16" x2="12.01" y2="16"/>
            </svg>
            <ul>
                <?php foreach ($errors as $e): ?>
                    <li><?= htmlspecialchars($e) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form method="POST" id="organizerForm" novalidate autocomplete="off">

        <!-- Organizer Name -->
        <div class="form-group">
            <label class="field-label" for="OrganizerName">
                Organizer Name <span class="req">*</span>
            </label>
            <div class="input-wrap">
                <svg class="leading-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h.01M9 13h.01M9 17h.01M15 9h.01M15 13h.01M15 17h.01"/>
                </svg>
                <input type="text" name="OrganizerName" id="OrganizerName"
                       maxlength="255" required
                       value="<?= htmlspecialchars($organizerName) ?>"
                       placeholder="Company / Organization name">
                <svg class="status-icon valid" viewBox="0 0 24 24" fill="none"
                     stroke="#10b981" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 6L9 17l-5-5"/>
                </svg>
                <svg class="status-icon invalid" viewBox="0 0 24 24" fill="none"
                     stroke="#ef4444" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/>
                    <line x1="9" y1="9" x2="15" y2="15"/>
                </svg>
            </div>
        </div>

        <!-- Email -->
        <div class="form-group">
            <label class="field-label" for="Email">
                Email Address <span class="req">*</span>
            </label>
            <div class="input-wrap">
                <svg class="leading-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="2" y="4" width="20" height="16" rx="2"/>
                    <path d="m22 7-10 6L2 7"/>
                </svg>
                <input type="email" name="Email" id="Email"
                       maxlength="255" required
                       value="<?= htmlspecialchars($email) ?>"
                       placeholder="you@example.com">
                <svg class="status-icon valid" viewBox="0 0 24 24" fill="none"
                     stroke="#10b981" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 6L9 17l-5-5"/>
                </svg>
                <svg class="status-icon invalid" viewBox="0 0 24 24" fill="none"
                     stroke="#ef4444" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/>
                    <line x1="9" y1="9" x2="15" y2="15"/>
                </svg>
            </div>
        </div>

        <!-- Contact Number -->
        <div class="form-group">
            <label class="field-label" for="ContactNumber">Contact Number</label>
            <div class="input-wrap">
                <svg class="leading-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/>
                </svg>
                <input type="tel" name="ContactNumber" id="ContactNumber"
                       maxlength="20"
                       value="<?= htmlspecialchars($contactNumber) ?>"
                       placeholder="09171234567">
            </div>
        </div>

        <!-- Password -->
        <div class="form-group">
            <label class="field-label" for="Password">
                Password <span class="req">*</span>
            </label>
            <div class="input-wrap">
                <svg class="leading-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="11" width="18" height="11" rx="2"/>
                    <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                </svg>
                <input type="password" name="Password" id="Password"
                       minlength="6" required
                       placeholder="Minimum 6 characters">
                <button type="button" class="toggle-pass" data-target="Password"
                        aria-label="Show password">
                    <svg class="eye-on" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                    <svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
                        <line x1="1" y1="1" x2="23" y2="23"/>
                    </svg>
                </button>
            </div>
            <div class="strength-bar" id="strengthBar">
                <span></span><span></span><span></span><span></span>
            </div>
            <div class="strength-text" id="strengthText"></div>
        </div>

        <!-- Confirm Password -->
        <div class="form-group">
            <label class="field-label" for="ConfirmPassword">
                Confirm Password <span class="req">*</span>
            </label>
            <div class="input-wrap">
                <svg class="leading-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M9 12l2 2 4-4"/>
                    <path d="M21 12c0 5-4 9-9 9s-9-4-9-9 4-9 9-9c1.5 0 3 .4 4.2 1"/>
                </svg>
                <input type="password" name="ConfirmPassword" id="ConfirmPassword"
                       minlength="6" required
                       placeholder="Re-enter password">
                <button type="button" class="toggle-pass" data-target="ConfirmPassword"
                        aria-label="Show password">
                    <svg class="eye-on" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                    <svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
                        <line x1="1" y1="1" x2="23" y2="23"/>
                    </svg>
                </button>
            </div>
        </div>

        <button class="btn" type="submit" id="submitBtn">
            <span class="spinner"></span>
            <span class="btn-text">Create Account</span>
        </button>
    </form>

    <div class="switch-link">
        Already have an account? <a href="login.php">Sign in here</a>
    </div>
</div>

<!-- Success overlay -->
<div class="success-overlay" id="successOverlay">
    <div class="success-card">
        <div class="check-circle">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                 stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
                <path d="M20 6L9 17l-5-5"/>
            </svg>
        </div>
        <h3>Account Created! 🎉</h3>
        <p>Welcome aboard! Your organizer account is ready. You can now sign in and start creating events.</p>
        <a href="login.php" class="btn" style="text-decoration:none;">
            <span class="btn-text">Go to Login</span>
        </a>
    </div>
</div>

<script>
/* ============================================================
   ORGANIZER REGISTRATION — Front-end Enhancements
   ============================================================ */

document.addEventListener('DOMContentLoaded', () => {

    /* ---------- 1. Password show / hide toggle ---------- */
    document.querySelectorAll('.toggle-pass').forEach(btn => {
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.dataset.target);
            const showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            btn.classList.toggle('active', !showing);
        });
    });

    /* ---------- 2. Live validation ---------- */
    const nameInput   = document.getElementById('OrganizerName');
    const emailInput  = document.getElementById('Email');
    const passInput   = document.getElementById('Password');
    const confirmInput= document.getElementById('ConfirmPassword');

    function markValid(input)   { input.classList.add('valid');   input.classList.remove('invalid'); }
    function markInvalid(input) { input.classList.add('invalid'); input.classList.remove('valid'); }
    function clearState(input)  { input.classList.remove('valid','invalid'); }

    nameInput.addEventListener('input', () => {
        if (nameInput.value.trim().length >= 2) markValid(nameInput);
        else if (nameInput.value.length === 0)  clearState(nameInput);
        else                                     markInvalid(nameInput);
    });

    emailInput.addEventListener('input', () => {
        const ok = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailInput.value);
        emailInput.value ? (ok ? markValid(emailInput) : markInvalid(emailInput))
                         : clearState(emailInput);
    });

    /* ---------- 3. Password strength meter ---------- */
    const barSegments = document.querySelectorAll('#strengthBar span');
    const strengthText = document.getElementById('strengthText');

    function scorePassword(pw) {
        let score = 0;
        if (!pw) return 0;
        if (pw.length >= 6)  score++;
        if (pw.length >= 10) score++;
        if (/[A-Z]/.test(pw) && /[a-z]/.test(pw)) score++;
        if (/\d/.test(pw))   score++;
        if (/[^A-Za-z0-9]/.test(pw)) score++;
        return Math.min(score, 4);
    }

    const strengthLabels = ['', 'Weak', 'Fair', 'Good', 'Strong'];
    const strengthColors = ['#e5e7eb', '#ef4444', '#f59e0b', '#3b82f6', '#10b981'];

    passInput.addEventListener('input', () => {
        const score = scorePassword(passInput.value);

        barSegments.forEach((seg, i) => {
            seg.style.background = i < score ? strengthColors[score] : '#e5e7eb';
        });

        strengthText.textContent = passInput.value
            ? `Password strength: ${strengthLabels[score]}`
            : '';
        strengthText.style.color = passInput.value ? strengthColors[score] : '#6b7280';

        if (passInput.value.length >= 6 && score >= 2) markValid(passInput);
        else if (passInput.value.length === 0)         clearState(passInput);
        else                                            markInvalid(passInput);

        // re-check confirm match
        if (confirmInput.value) checkMatch();
    });

    /* ---------- 4. Confirm password match ---------- */
    function checkMatch() {
        if (!confirmInput.value) { clearState(confirmInput); return; }
        if (confirmInput.value === passInput.value) markValid(confirmInput);
        else                                        markInvalid(confirmInput);
    }
    confirmInput.addEventListener('input', checkMatch);

    /* ---------- 5. Submit: loading state + client-side check ---------- */
    const form = document.getElementById('organizerForm');
    const submitBtn = document.getElementById('submitBtn');

    form.addEventListener('submit', (e) => {
        // Client-side password match guard
        if (passInput.value !== confirmInput.value) {
            e.preventDefault();
            shake(confirmInput);
            return;
        }
        // Show loading spinner
        submitBtn.classList.add('loading');
        submitBtn.disabled = true;
        submitBtn.querySelector('.btn-text').textContent = 'Creating account...';
    });

    /* Shake animation for errors */
    function shake(el) {
        el.animate([
            { transform: 'translateX(0)' },
            { transform: 'translateX(-8px)' },
            { transform: 'translateX(8px)' },
            { transform: 'translateX(-6px)' },
            { transform: 'translateX(6px)' },
            { transform: 'translateX(0)' }
        ], { duration: 400, easing: 'ease-in-out' });
        el.focus();
    }

    /* ---------- 6. Success overlay + confetti ---------- */
    <?php if ($success): ?>
    const overlay = document.getElementById('successOverlay');
    overlay.classList.add('show');
    launchConfetti();

    function launchConfetti() {
        const colors = ['#6366f1', '#ec4899', '#06b6d4', '#10b981', '#f59e0b', '#8b5cf6'];
        for (let i = 0; i < 60; i++) {
            const piece = document.createElement('div');
            piece.className = 'confetti';
            piece.style.left = Math.random() * 100 + 'vw';
            piece.style.background = colors[Math.floor(Math.random() * colors.length)];
            piece.style.animationDuration = (2 + Math.random() * 2) + 's';
            piece.style.animationDelay = (Math.random() * 0.6) + 's';
            piece.style.width = piece.style.height = (6 + Math.random() * 8) + 'px';
            piece.style.borderRadius = Math.random() > 0.5 ? '50%' : '2px';
            document.body.appendChild(piece);
            setTimeout(() => piece.remove(), 5000);
        }
    }
    <?php endif; ?>
});
</script>

</body>
</html>
<?php $conn->close(); ?>