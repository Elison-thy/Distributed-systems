<?php
/* ============================================================
   EVENT MANAGEMENT SYSTEM — Organizer Login (Modern UI)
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

// ---------- 4. IF ALREADY LOGGED IN, REDIRECT ----------
if (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'organizer') {
    header('Location: dashboard.php');
    exit;
}

// ---------- 5. HANDLE FORM SUBMISSION ----------
$errors  = [];
$success = '';
$email   = '';

// Flash message from register.php
if (!empty($_SESSION['flash_success'])) {
    $success = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $email    = trim($_POST['Email']    ?? '');
    $password = $_POST['Password'] ?? '';

    // Validation
    if ($email === '') {
        $errors[] = "Email is required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    if ($password === '') {
        $errors[] = "Password is required.";
    }

    // Authenticate
    if (empty($errors)) {
        try {
            $stmt = $conn->prepare(
                "SELECT OrganizerID, OrganizerName, Email, PasswordHash
                 FROM Organizers WHERE Email = ? LIMIT 1"
            );
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$user || !password_verify($password, $user['PasswordHash'])) {
                $errors[] = "Invalid email or password.";
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id']   = $user['OrganizerID'];
                $_SESSION['user_name'] = $user['OrganizerName'];
                $_SESSION['user_email']= $user['Email'];
                $_SESSION['role']      = 'organizer';

                header('Location: dashboard.php');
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
<title>Organizer Login — Event Management</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
    :root {
        --primary: #6366f1;
        --primary-dark: #4f46e5;
        --accent: #ec4899;
        --success: #10b981;
        --danger: #ef4444;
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
        max-width: 460px;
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

    /* ---------- Form fields ---------- */
    .form-group {
        margin-bottom: 18px;
        position: relative;
        animation: fieldIn 0.5s ease backwards;
    }
    .form-group:nth-child(1) { animation-delay: 0.10s; }
    .form-group:nth-child(2) { animation-delay: 0.15s; }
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

    input[type="email"], input[type="password"], input[type="text"] {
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

    input.valid   { border-color: var(--success); background: #f0fdf4; }
    input.invalid { border-color: var(--danger);  background: #fef2f2; }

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

    /* ---------- Row: remember me + forgot password ---------- */
    .options-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin: 6px 0 20px;
        font-size: 13px;
        animation: fieldIn 0.5s ease 0.2s backwards;
    }

    .remember {
        display: flex;
        align-items: center;
        gap: 8px;
        color: var(--muted);
        cursor: pointer;
        user-select: none;
        font-weight: 500;
    }
    .remember input { display: none; }
    .checkbox-custom {
        width: 18px; height: 18px;
        border: 2px solid #cbd5e1;
        border-radius: 5px;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s;
        flex-shrink: 0;
    }
    .checkbox-custom svg {
        width: 11px; height: 11px;
        color: #fff;
        opacity: 0;
        transform: scale(0.5);
        transition: all 0.2s;
    }
    .remember input:checked + .checkbox-custom {
        background: var(--primary);
        border-color: var(--primary);
    }
    .remember input:checked + .checkbox-custom svg {
        opacity: 1;
        transform: scale(1);
    }
    .remember:hover .checkbox-custom { border-color: var(--primary); }

    .forgot {
        color: var(--primary);
        text-decoration: none;
        font-weight: 600;
        transition: color 0.2s;
    }
    .forgot:hover { color: var(--primary-dark); text-decoration: underline; }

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
        position: relative;
        overflow: hidden;
        transition: all 0.3s ease;
        box-shadow: 0 10px 24px -8px rgba(99, 102, 241, 0.65);
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        animation: fieldIn 0.5s ease 0.25s backwards;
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

    /* ---------- Divider ---------- */
    .divider {
        display: flex;
        align-items: center;
        gap: 12px;
        margin: 22px 0 18px;
        color: #9ca3af;
        font-size: 12px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        animation: fieldIn 0.5s ease 0.3s backwards;
    }
    .divider::before, .divider::after {
        content: '';
        flex: 1;
        height: 1px;
        background: linear-gradient(90deg, transparent, var(--border), transparent);
    }

    /* ---------- Switch link ---------- */
    .switch-link {
        text-align: center;
        font-size: 13.5px;
        color: var(--muted);
        animation: fieldIn 0.5s ease 0.35s backwards;
    }
    .switch-link a {
        color: var(--primary);
        text-decoration: none;
        font-weight: 700;
        transition: color 0.2s;
    }
    .switch-link a:hover { color: var(--primary-dark); text-decoration: underline; }

    /* ---------- Responsive ---------- */
    @media (max-width: 520px) {
        body { padding: 16px; }
        .container { padding: 32px 24px 28px; border-radius: 20px; }
        h2 { font-size: 22px; }
        .icon-badge { width: 60px; height: 60px; }
        .icon-badge svg { width: 32px; height: 32px; }
        .options-row { flex-direction: column; align-items: flex-start; gap: 12px; }
        .forgot { align-self: flex-end; }
        input[type="email"], input[type="password"], input[type="text"] {
            padding: 12px 44px 12px 40px;
            font-size: 14px;
        }
    }

    @media (max-width: 360px) {
        .container { padding: 26px 18px 22px; }
        h2 { font-size: 20px; }
        .subtitle { font-size: 13px; }
    }

    /* Reduce motion for accessibility */
    @media (prefers-reduced-motion: reduce) {
        *, *::before, *::after {
            animation-duration: 0.01ms !important;
            animation-iteration-count: 1 !important;
            transition-duration: 0.01ms !important;
        }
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
                <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/>
                <polyline points="10 17 15 12 10 7"/>
                <line x1="15" y1="12" x2="3" y2="12"/>
            </svg>
        </div>
        <h2>Welcome Back</h2>
        <p class="subtitle">Sign in to manage your events</p>
    </div>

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

    <form method="POST" id="loginForm" novalidate autocomplete="off">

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
                       required placeholder="Enter your password">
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
        </div>

        <!-- Remember + Forgot -->
        <div class="options-row">
            <label class="remember">
                <input type="checkbox" name="RememberMe" value="1">
                <span class="checkbox-custom">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="20 6 9 17 4 12"/>
                    </svg>
                </span>
                <span>Remember me</span>
            </label>
            <a href="forgot_password.php" class="forgot">Forgot password?</a>
        </div>

        <button class="btn" type="submit" id="submitBtn">
            <span class="spinner"></span>
            <span class="btn-text">Sign In</span>
        </button>
    </form>

    <div class="divider">New here?</div>

    <div class="switch-link">
        Don't have an account? <a href="register.php">Create one now</a>
    </div>
</div>

<script>
/* ============================================================
   ORGANIZER LOGIN — Front-end Enhancements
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

    /* ---------- 2. Live email validation ---------- */
    const emailInput = document.getElementById('Email');
    const passInput  = document.getElementById('Password');

    emailInput.addEventListener('input', () => {
        const ok = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailInput.value);
        emailInput.classList.toggle('valid',   ok && emailInput.value.length > 0);
        emailInput.classList.toggle('invalid', !ok && emailInput.value.length > 0);
    });

    /* ---------- 3. Submit: loading state ---------- */
    const form = document.getElementById('loginForm');
    const submitBtn = document.getElementById('submitBtn');

    form.addEventListener('submit', (e) => {
        if (emailInput.value.trim() === '' || passInput.value === '') {
            e.preventDefault();
            shake(emailInput.value.trim() === '' ? emailInput : passInput);
            return;
        }
        submitBtn.classList.add('loading');
        submitBtn.disabled = true;
        submitBtn.querySelector('.btn-text').textContent = 'Signing in...';
    });

    /* Shake animation */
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

    /* ---------- 4. Caps Lock warning on password field ---------- */
    passInput.addEventListener('keyup', (e) => {
        const capsOn = e.getModifierState && e.getModifierState('CapsLock');
        const existing = document.getElementById('capsWarn');
        if (capsOn && !existing) {
            const warn = document.createElement('div');
            warn.id = 'capsWarn';
            warn.textContent = '⚠️ Caps Lock is on';
            warn.style.cssText =
                'font-size:12px;color:#f59e0b;margin-top:6px;font-weight:600;';
            passInput.parentElement.parentElement.appendChild(warn);
        } else if (!capsOn && existing) {
            existing.remove();
        }
    });

    /* ---------- 5. Autofocus email on load ---------- */
    if (!emailInput.value) emailInput.focus();
});
</script>

</body>
</html>
<?php $conn->close(); ?>