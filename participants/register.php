<?php
/* ============================================================
   PC-01: PARTICIPANT REGISTRATION
   Path: participants/register.php
   ============================================================ */
session_start();
require_once __DIR__ . '/../config/db.php';

// If already logged in → dashboard
if (isset($_SESSION['user_id']) && ($_SESSION['role'] ?? '') === 'participant') {
    header('Location: dashboard.php');
    exit;
}

// Ensure PasswordHash column exists
$check = $conn->query(
    "SELECT COUNT(*) AS c FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'Participants'
       AND COLUMN_NAME = 'PasswordHash'"
);
if ((int)$check->fetch_assoc()['c'] === 0) {
    $conn->query("ALTER TABLE Participants
                  ADD COLUMN PasswordHash VARCHAR(255) NOT NULL AFTER Email");
}

$errors = [];
$success = false;
$firstName = $lastName = $email = $contact = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $firstName = trim($_POST['FirstName']     ?? '');
    $lastName  = trim($_POST['LastName']      ?? '');
    $email     = trim($_POST['Email']         ?? '');
    $contact   = trim($_POST['ContactNumber'] ?? '');
    $password  = $_POST['Password']        ?? '';
    $confirm   = $_POST['ConfirmPassword'] ?? '';

    if ($firstName === '') $errors[] = "First name is required.";
    if ($lastName  === '') $errors[] = "Last name is required.";

    if ($email === '') {
        $errors[] = "Email is required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }

    if ($contact !== '' && mb_strlen($contact) > 20) {
        $errors[] = "Contact number must be 20 characters or fewer.";
    }

    if (strlen($password) < 6)     $errors[] = "Password must be at least 6 characters.";
    if ($password !== $confirm)    $errors[] = "Passwords do not match.";

    if (empty($errors)) {
        try {
            $stmt = $conn->prepare(
                "SELECT ParticipantID FROM Participants WHERE Email = ?"
            );
            $stmt->bind_param('s', $email);
            $stmt->execute();
            $exists = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($exists) {
                $errors[] = "This email is already registered.";
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $contactParam = ($contact !== '') ? $contact : null;

                $stmt = $conn->prepare(
                    "INSERT INTO Participants
                     (FirstName, LastName, ContactNumber, Email, PasswordHash)
                     VALUES (?, ?, ?, ?, ?)"
                );
                $stmt->bind_param('sssss',
                    $firstName, $lastName, $contactParam, $email, $hash);
                $stmt->execute();
                $stmt->close();

                $success = true;
                $firstName = $lastName = $email = $contact = '';
            }
        } catch (mysqli_sql_exception $e) {
            $errors[] = "Registration failed: " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Participant Registration — EventHub</title>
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
        max-width: 500px;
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
    .icon-badge svg { width: 36px; height: 36px; color: #fff; }
    h2 { font-size: 26px; font-weight: 800; letter-spacing: -0.5px; margin-bottom: 6px; }
    .subtitle { font-size: 14px; color: #64748b; font-weight: 500; }

    .alert {
        padding: 14px 16px; border-radius: 12px; margin-bottom: 20px;
        font-size: 13.5px; line-height: 1.5; display: flex; gap: 12px;
        align-items: flex-start;
    }
    .alert svg { flex-shrink: 0; width: 20px; height: 20px; margin-top: 1px; }
    .alert-error   { background: #fef2f2; color: #991b1b; border-left: 4px solid #ef4444; }
    .alert-success { background: #ecfdf5; color: #065f46; border-left: 4px solid #10b981; }
    .alert ul { margin-left: 18px; }
    .alert a { color: inherit; font-weight: 700; text-decoration: underline; }

    .form-group { margin-bottom: 16px; }
    label {
        display: block; margin-bottom: 6px;
        font-weight: 600; font-size: 13.5px;
    }
    .req { color: #ec4899; }
    input {
        width: 100%;
        padding: 12px 14px;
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
    .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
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
        margin-top: 8px;
        box-shadow: 0 10px 24px -8px rgba(236,72,153,0.7);
    }
    .btn:hover { transform: translateY(-2px); box-shadow: 0 14px 30px -8px rgba(236,72,153,0.9); }
    .switch-link {
        text-align: center; margin-top: 20px;
        font-size: 13.5px; color: #64748b;
    }
    .switch-link a { color: #ec4899; text-decoration: none; font-weight: 700; }
    .switch-link a:hover { text-decoration: underline; }
    @media (max-width: 480px) {
        .container { padding: 32px 24px 28px; border-radius: 20px; }
        h2 { font-size: 22px; }
        .form-row { grid-template-columns: 1fr; }
    }
</style>
</head>
<body>
<div class="container">
    <div class="header">
        <div class="icon-badge">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M3 8a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-2a2 2 0 0 0 0-4V8z"/>
                <line x1="9" y1="8" x2="9" y2="16" stroke-dasharray="2 2"/>
            </svg>
        </div>
        <h2>Create Your Account</h2>
        <p class="subtitle">Join events, buy tickets, share feedback</p>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                <polyline points="22 4 12 14.01 9 11.01"/>
            </svg>
            <div>Account created! <a href="login.php">Log in here →</a></div>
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

    <form method="POST" id="regForm" novalidate>
        <div class="form-row">
            <div class="form-group">
                <label>First Name <span class="req">*</span></label>
                <input type="text" name="FirstName" maxlength="100" required
                       value="<?= htmlspecialchars($firstName) ?>" placeholder="Juan">
            </div>
            <div class="form-group">
                <label>Last Name <span class="req">*</span></label>
                <input type="text" name="LastName" maxlength="100" required
                       value="<?= htmlspecialchars($lastName) ?>" placeholder="Dela Cruz">
            </div>
        </div>

        <div class="form-group">
            <label>Email Address <span class="req">*</span></label>
            <input type="email" name="Email" maxlength="255" required
                   value="<?= htmlspecialchars($email) ?>" placeholder="you@example.com">
        </div>

        <div class="form-group">
            <label>Contact Number</label>
            <input type="tel" name="ContactNumber" maxlength="20"
                   value="<?= htmlspecialchars($contact) ?>" placeholder="09171234567">
        </div>

        <div class="form-group">
            <label>Password <span class="req">*</span></label>
            <input type="password" name="Password" id="pw" minlength="6" required
                   placeholder="Minimum 6 characters">
        </div>

        <div class="form-group">
            <label>Confirm Password <span class="req">*</span></label>
            <input type="password" name="ConfirmPassword" id="cpw" minlength="6" required
                   placeholder="Re-enter password">
        </div>

        <button class="btn" type="submit">Create Account</button>
    </form>

    <div class="switch-link">
        Already registered? <a href="login.php">Sign in</a>
    </div>
</div>

<script>
    document.getElementById('regForm').addEventListener('submit', function(e) {
        const pw = document.getElementById('pw').value;
        const cpw = document.getElementById('cpw').value;
        if (pw !== cpw) {
            e.preventDefault();
            alert('Passwords do not match!');
        }
    });
</script>
</body>
</html>