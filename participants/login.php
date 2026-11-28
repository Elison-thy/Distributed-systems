<?php
/* ============================================================
   PC-02: PARTICIPANT LOGIN
   Path: participants/login.php
   ============================================================ */
session_start();
require_once __DIR__ . '/../config/db.php';

if (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'participant') {
    header('Location: dashboard.php');
    exit;
}

$errors = [];
$success = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['Email']    ?? '');
    $password = $_POST['Password'] ?? '';

    if ($email === '')   $errors[] = "Email is required.";
    if ($password === '') $errors[] = "Password is required.";

    if (empty($errors)) {
        try {
            $stmt = $conn->prepare(
                "SELECT ParticipantID, FirstName, LastName, PasswordHash
                 FROM Participants WHERE Email = ? LIMIT 1"
            );
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$user || !password_verify($password, $user['PasswordHash'])) {
                $errors[] = "Invalid email or password.";
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id']   = $user['ParticipantID'];
                $_SESSION['user_name'] = $user['FirstName'] . ' ' . $user['LastName'];
                $_SESSION['role']      = 'participant';
                header('Location: dashboard.php');
                exit;
            }
        } catch (mysqli_sql_exception $e) {
            $errors[] = "Login error: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Participant Login — EventHub</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
        font-family: 'Inter', sans-serif;
        min-height: 100vh;
        display: flex;
        align-items: center;
        justify-content: center;
        padding: 20px;
        background: #0f172a;
        overflow-x: hidden;
        position: relative;
    }
    body::before {
        content: '';
        position: fixed;
        inset: -50%;
        background:
            radial-gradient(circle at 20% 30%, #ec4899 0%, transparent 40%),
            radial-gradient(circle at 80% 70%, #8b5cf6 0%, transparent 40%),
            radial-gradient(circle at 50% 50%, #f59e0b 0%, transparent 50%);
        filter: blur(80px);
        opacity: 0.55;
        z-index: -2;
        animation: drift 20s ease-in-out infinite;
    }
    @keyframes drift {
        0%,100% { transform: translate(0,0) rotate(0deg); }
        50%     { transform: translate(5%,-5%) rotate(15deg); }
    }
    .container {
        width: 100%;
        max-width: 440px;
        background: rgba(255,255,255,0.98);
        backdrop-filter: blur(20px);
        border-radius: 24px;
        padding: 44px 40px 36px;
        box-shadow: 0 30px 60px -12px rgba(0,0,0,0.35);
        position: relative;
        overflow: hidden;
        animation: cardIn 0.7s cubic-bezier(0.16,1,0.3,1);
    }
    @keyframes cardIn {
        from { opacity: 0; transform: translateY(40px) scale(0.96); }
        to   { opacity: 1; transform: translateY(0) scale(1); }
    }
    .container::before {
        content: '';
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 5px;
        background: linear-gradient(90deg, #ec4899, #8b5cf6, #f59e0b, #ec4899);
        background-size: 300% 100%;
        animation: stripe 6s linear infinite;
    }
    @keyframes stripe {
        0%   { background-position: 0% 50%; }
        100% { background-position: 300% 50%; }
    }
    .header { text-align: center; margin-bottom: 28px; }
    .icon-badge {
        width: 72px; height: 72px;
        margin: 0 auto 18px;
        border-radius: 20px;
        background: linear-gradient(135deg, #ec4899 0%, #8b5cf6 50%, #f59e0b 100%);
        display: flex; align-items: center; justify-content: center;
        box-shadow: 0 12px 28px -8px rgba(236,72,153,0.6);
        animation: badgePop 0.6s cubic-bezier(0.34,1.56,0.64,1) 0.2s both;
    }
    @keyframes badgePop {
        from { opacity: 0; transform: scale(0.3) rotate(-30deg); }
        to   { opacity: 1; transform: scale(1) rotate(0deg); }
    }
    .icon-badge svg { width: 34px; height: 34px; color: #fff; }
    h2 { font-size: 26px; font-weight: 800; letter-spacing: -0.5px; margin-bottom: 6px; }
    .subtitle { font-size: 14px; color: #64748b; font-weight: 500; }

    .alert {
        padding: 14px 16px; border-radius: 12px; margin-bottom: 20px;
        font-size: 13.5px; display: flex; gap: 12px; align-items: flex-start;
    }
    .alert svg { flex-shrink: 0; width: 20px; height: 20px; margin-top: 1px; }
    .alert-error   { background: #fef2f2; color: #991b1b; border-left: 4px solid #ef4444; }
    .alert-success { background: #ecfdf5; color: #065f46; border-left: 4px solid #10b981; }
    .alert ul { margin-left: 18px; }

    .form-group { margin-bottom: 16px; }
    label { display: block; margin-bottom: 6px; font-weight: 600; font-size: 13.5px; }
    .req { color: #ec4899; }
    .pwd-wrap { position: relative; }
    input {
        width: 100%;
        padding: 12px 44px 12px 14px;
        border: 2px solid #e2e8f0;
        border-radius: 10px;
        font-size: 14px;
        font-family: inherit;
        background: #f9fafb;
        transition: 0.2s;
    }
    input:focus {
        outline: none;
        border-color: #ec4899;
        background: #fff;
        box-shadow: 0 0 0 4px rgba(236,72,153,0.15);
    }
    .pwd-toggle {
        position: absolute; right: 10px; top: 50%;
        transform: translateY(-50%);
        background: none; border: none; cursor: pointer;
        color: #94a3b8; padding: 6px; border-radius: 6px;
        transition: 0.2s; display: flex;
    }
    .pwd-toggle:hover { color: #ec4899; background: rgba(236,72,153,0.08); }
    .pwd-toggle svg { width: 18px; height: 18px; }
    .pwd-toggle .eye-off { display: none; }
    .pwd-toggle.active .eye-on  { display: none; }
    .pwd-toggle.active .eye-off { display: block; }

    .options-row {
        display: flex; justify-content: space-between; align-items: center;
        margin: 6px 0 20px; font-size: 13px;
    }
    .remember { display: flex; align-items: center; gap: 8px;
                color: #64748b; cursor: pointer; user-select: none; font-weight: 500; }
    .remember input { display: none; }
    .checkbox-custom {
        width: 18px; height: 18px; border: 2px solid #cbd5e1;
        border-radius: 5px; display: flex; align-items: center;
        justify-content: center; transition: 0.2s; flex-shrink: 0;
    }
    .checkbox-custom svg { width: 11px; height: 11px; color: #fff;
                           opacity: 0; transform: scale(0.5); transition: 0.2s; }
    .remember input:checked + .checkbox-custom {
        background: #ec4899; border-color: #ec4899;
    }
    .remember input:checked + .checkbox-custom svg { opacity: 1; transform: scale(1); }

    .forgot { color: #ec4899; text-decoration: none; font-weight: 600; }
    .forgot:hover { text-decoration: underline; }

    .btn {
        width: 100%;
        padding: 13px;
        background: linear-gradient(135deg, #ec4899, #8b5cf6);
        color: #fff;
        border: none;
        border-radius: 10px;
        font-size: 15px;
        font-weight: 700;
        font-family: inherit;
        cursor: pointer;
        transition: 0.3s;
        box-shadow: 0 10px 24px -8px rgba(236,72,153,0.7);
    }
    .btn:hover { transform: translateY(-2px); box-shadow: 0 14px 30px -8px rgba(236,72,153,0.9); }
    .switch-link {
        text-align: center; margin-top: 20px;
        font-size: 13.5px; color: #64748b;
    }
    .switch-link a { color: #ec4899; text-decoration: none; font-weight: 700; }
    .switch-link a:hover { text-decoration: underline; }
</style>
</head>
<body>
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
        <p class="subtitle">Sign in to explore events</p>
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
            <ul><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <form method="POST">
        <div class="form-group">
            <label>Email Address <span class="req">*</span></label>
            <input type="email" name="Email" required
                   value="<?= htmlspecialchars($email) ?>"
                   placeholder="you@example.com">
        </div>

        <div class="form-group">
            <label>Password <span class="req">*</span></label>
            <div class="pwd-wrap">
                <input type="password" name="Password" id="pw" required
                       placeholder="Enter password">
                <button type="button" class="pwd-toggle" id="pwToggle">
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
            <a href="#" class="forgot">Forgot password?</a>
        </div>

        <button class="btn" type="submit">Sign In</button>
    </form>

    <div class="switch-link">
        No account yet? <a href="register.php">Create one now</a>
    </div>
</div>

<script>
    document.getElementById('pwToggle').addEventListener('click', function() {
        const input = document.getElementById('pw');
        const showing = input.type === 'text';
        input.type = showing ? 'password' : 'text';
        this.classList.toggle('active', !showing);
    });
</script>
</body>
</html>