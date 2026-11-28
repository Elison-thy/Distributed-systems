<?php
/* ============================================================
   PC-14: MANAGE PROFILE
   Path: participants/profile.php
   ============================================================ */
session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'participant') {
    header('Location: login.php');
    exit;
}
$participantID = (int)$_SESSION['user_id'];

$errors = $pwdErrors = [];

// Update profile
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_profile') {
    $first   = trim($_POST['FirstName']     ?? '');
    $last    = trim($_POST['LastName']      ?? '');
    $email   = trim($_POST['Email']         ?? '');
    $contact = trim($_POST['ContactNumber'] ?? '');

    if ($first === '') $errors[] = "First name is required.";
    if ($last  === '') $errors[] = "Last name is required.";

    if ($email === '') {
        $errors[] = "Email is required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email.";
    }

    if ($contact !== '' && mb_strlen($contact) > 20) {
        $errors[] = "Contact number is too long.";
    }

    if (empty($errors)) {
        $chk = $conn->prepare(
            "SELECT ParticipantID FROM Participants
             WHERE Email = ? AND ParticipantID != ?"
        );
        $chk->bind_param('si', $email, $participantID);
        $chk->execute();
        if ($chk->get_result()->fetch_assoc()) {
            $errors[] = "That email is already used.";
        }
        $chk->close();
    }

    if (empty($errors)) {
        try {
            $stmt = $conn->prepare(
                "UPDATE Participants
                 SET FirstName = ?, LastName = ?, Email = ?, ContactNumber = ?
                 WHERE ParticipantID = ?"
            );
            $c = $contact !== '' ? $contact : null;
            $stmt->bind_param('ssssi', $first, $last, $email, $c, $participantID);
            $stmt->execute();
            $stmt->close();

            $_SESSION['user_name'] = "$first $last";
            $_SESSION['flash_success'] = "Profile updated!";
            header('Location: profile.php');
            exit;
        } catch (mysqli_sql_exception $e) {
            $errors[] = "Update failed: " . $e->getMessage();
        }
    }
}

// Change password
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password') {
    $cur = $_POST['CurrentPassword'] ?? '';
    $new = $_POST['NewPassword']     ?? '';
    $cnf = $_POST['ConfirmPassword'] ?? '';

    $stmt = $conn->prepare(
        "SELECT PasswordHash FROM Participants WHERE ParticipantID = ?"
    );
    $stmt->bind_param('i', $participantID);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || !password_verify($cur, $row['PasswordHash'])) {
        $pwdErrors[] = "Current password is incorrect.";
    }
    if (strlen($new) < 6)     $pwdErrors[] = "New password must be at least 6 characters.";
    if ($new !== $cnf)        $pwdErrors[] = "New passwords do not match.";
    if ($cur === $new && $new !== '') $pwdErrors[] = "New password must differ from current.";

    if (empty($pwdErrors)) {
        try {
            $hash = password_hash($new, PASSWORD_DEFAULT);
            $stmt = $conn->prepare(
                "UPDATE Participants SET PasswordHash = ? WHERE ParticipantID = ?"
            );
            $stmt->bind_param('si', $hash, $participantID);
            $stmt->execute();
            $stmt->close();
            $_SESSION['flash_success'] = "Password changed!";
            header('Location: profile.php');
            exit;
        } catch (mysqli_sql_exception $e) {
            $pwdErrors[] = "Change failed: " . $e->getMessage();
        }
    }
}

$success = $_SESSION['flash_success'] ?? '';
unset($_SESSION['flash_success']);

// Load user
$stmt = $conn->prepare(
    "SELECT ParticipantID, FirstName, LastName, ContactNumber, Email, CreatedAt
     FROM Participants WHERE ParticipantID = ?"
);
$stmt->bind_param('i', $participantID);
$stmt->execute();
$me = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$me) { session_destroy(); header('Location: login.php'); exit; }

// Quick stats
$stats = ['tickets' => 0, 'events' => 0, 'feedback' => 0];

$stmt = $conn->prepare("SELECT COUNT(*) AS c FROM Tickets WHERE ParticipantID = ?");
$stmt->bind_param('i', $participantID);
$stmt->execute();
$stats['tickets'] = (int)$stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

$stmt = $conn->prepare("SELECT COUNT(*) AS c FROM EventParticipants WHERE ParticipantID = ?");
$stmt->bind_param('i', $participantID);
$stmt->execute();
$stats['events'] = (int)$stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

$stmt = $conn->prepare("SELECT COUNT(*) AS c FROM EventFeedback WHERE ParticipantID = ?");
$stmt->bind_param('i', $participantID);
$stmt->execute();
$stats['feedback'] = (int)$stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

$pageTitle = 'My Profile';
$activeNav = 'profile';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <h2>My Profile</h2>
        <p>Manage your account</p>
    </div>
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

<!-- Hero -->
<div class="card" style="padding:0;overflow:hidden;margin-bottom:24px;position:relative;">
    <div style="position:absolute;top:0;left:0;right:0;height:120px;
                background:linear-gradient(135deg,#ec4899,#8b5cf6);"></div>

    <div style="position:relative;display:flex;align-items:flex-end;gap:20px;
                padding:70px 28px 20px;flex-wrap:wrap;">
        <div style="width:96px;height:96px;border-radius:24px;
                    background:linear-gradient(135deg,#ec4899,#8b5cf6);
                    display:flex;align-items:center;justify-content:center;
                    color:#fff;font-size:42px;font-weight:900;
                    box-shadow:0 15px 35px -10px rgba(236,72,153,0.7),
                               0 0 0 5px #fff;">
            <?= htmlspecialchars(strtoupper(substr($me['FirstName'], 0, 1))) ?>
        </div>
        <div style="flex:1;min-width:200px;">
            <h3 style="font-size:24px;font-weight:800;letter-spacing:-0.5px;
                       margin-bottom:6px;">
                <?= htmlspecialchars($me['FirstName'] . ' ' . $me['LastName']) ?>
            </h3>
            <p style="font-size:13px;color:var(--muted);">
                ✉️ <?= htmlspecialchars($me['Email']) ?>
            </p>
            <?php if ($me['ContactNumber']): ?>
                <p style="font-size:13px;color:var(--muted);">
                    📞 <?= htmlspecialchars($me['ContactNumber']) ?>
                </p>
            <?php endif; ?>
        </div>
        <div style="display:inline-flex;align-items:center;gap:6px;
                    padding:6px 14px;background:linear-gradient(135deg,#fce7f3,#ede9fe);
                    color:#ec4899;font-size:12px;font-weight:800;border-radius:20px;
                    text-transform:uppercase;letter-spacing:0.5px;">
            🎟️ Participant
        </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));
                border-top:1px solid var(--border);">
        <div style="padding:16px 20px;text-align:center;border-right:1px solid var(--border);">
            <div style="font-size:20px;font-weight:800;"><?= $stats['tickets'] ?></div>
            <div style="font-size:11px;color:var(--muted);font-weight:600;
                        text-transform:uppercase;letter-spacing:0.5px;margin-top:4px;">
                Tickets
            </div>
        </div>
        <div style="padding:16px 20px;text-align:center;border-right:1px solid var(--border);">
            <div style="font-size:20px;font-weight:800;"><?= $stats['events'] ?></div>
            <div style="font-size:11px;color:var(--muted);font-weight:600;
                        text-transform:uppercase;letter-spacing:0.5px;margin-top:4px;">
                Events
            </div>
        </div>
        <div style="padding:16px 20px;text-align:center;border-right:1px solid var(--border);">
            <div style="font-size:20px;font-weight:800;"><?= $stats['feedback'] ?></div>
            <div style="font-size:11px;color:var(--muted);font-weight:600;
                        text-transform:uppercase;letter-spacing:0.5px;margin-top:4px;">
                Reviews
            </div>
        </div>
        <div style="padding:16px 20px;text-align:center;">
            <div style="font-size:20px;font-weight:800;">
                <?= date('M Y', strtotime($me['CreatedAt'])) ?>
            </div>
            <div style="font-size:11px;color:var(--muted);font-weight:600;
                        text-transform:uppercase;letter-spacing:0.5px;margin-top:4px;">
                Member Since
            </div>
        </div>
    </div>
</div>

<div style="display:grid;grid-template-columns:1.2fr 1fr;gap:20px;">
    <!-- Profile form -->
    <div class="card">
        <div class="card-head"><h3>📝 Edit Profile</h3></div>

        <?php if ($errors): ?>
            <div class="alert alert-error">
                <ul><?php foreach ($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <input type="hidden" name="action" value="update_profile">
            <div class="form-row">
                <div class="form-group">
                    <label class="field-label">First Name <span class="req">*</span></label>
                    <input type="text" name="FirstName" required maxlength="100"
                           value="<?= htmlspecialchars($me['FirstName']) ?>">
                </div>
                <div class="form-group">
                    <label class="field-label">Last Name <span class="req">*</span></label>
                    <input type="text" name="LastName" required maxlength="100"
                           value="<?= htmlspecialchars($me['LastName']) ?>">
                </div>
            </div>
            <div class="form-group">
                <label class="field-label">Email <span class="req">*</span></label>
                <input type="email" name="Email" required maxlength="255"
                       value="<?= htmlspecialchars($me['Email']) ?>">
            </div>
            <div class="form-group">
                <label class="field-label">Contact Number</label>
                <input type="tel" name="ContactNumber" maxlength="20"
                       value="<?= htmlspecialchars($me['ContactNumber'] ?? '') ?>"
                       placeholder="09171234567">
            </div>
            <div style="display:flex;justify-content:flex-end;gap:10px;">
                <button type="reset" class="btn btn-ghost">Reset</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </div>

    <!-- Password form -->
    <div class="card">
        <div class="card-head"><h3>🔒 Change Password</h3></div>

        <?php if ($pwdErrors): ?>
            <div class="alert alert-error">
                <ul><?php foreach ($pwdErrors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <input type="hidden" name="action" value="change_password">
            <div class="form-group">
                <label class="field-label">Current Password <span class="req">*</span></label>
                <input type="password" name="CurrentPassword" required>
            </div>
            <div class="form-group">
                <label class="field-label">New Password <span class="req">*</span></label>
                <input type="password" name="NewPassword" minlength="6" required
                       id="newPwd">
                <div id="strengthBar" style="display:flex;gap:4px;margin-top:8px;">
                    <span style="flex:1;height:4px;background:#e2e8f0;border-radius:2px;"></span>
                    <span style="flex:1;height:4px;background:#e2e8f0;border-radius:2px;"></span>
                    <span style="flex:1;height:4px;background:#e2e8f0;border-radius:2px;"></span>
                    <span style="flex:1;height:4px;background:#e2e8f0;border-radius:2px;"></span>
                </div>
                <div id="strengthText" style="font-size:12px;color:var(--muted);
                                              margin-top:6px;font-weight:600;">
                </div>
            </div>
            <div class="form-group">
                <label class="field-label">Confirm New Password <span class="req">*</span></label>
                <input type="password" name="ConfirmPassword" minlength="6" required>
            </div>
            <div style="display:flex;justify-content:flex-end;">
                <button type="submit" class="btn btn-primary">Update Password</button>
            </div>
        </form>
    </div>
</div>

<script>
    const pwd = document.getElementById('newPwd');
    const bars = document.querySelectorAll('#strengthBar span');
    const txt  = document.getElementById('strengthText');

    function score(p) {
        let s = 0;
        if (p.length >= 6)  s++;
        if (p.length >= 10) s++;
        if (/[A-Z]/.test(p) && /[a-z]/.test(p)) s++;
        if (/\d/.test(p))   s++;
        if (/[^A-Za-z0-9]/.test(p)) s++;
        return Math.min(s, 4);
    }
    const labels = ['', 'Weak', 'Fair', 'Good', 'Strong'];
    const colors = ['#e2e8f0', '#ef4444', '#f59e0b', '#3b82f6', '#10b981'];

    pwd.addEventListener('input', () => {
        const s = score(pwd.value);
        bars.forEach((b, i) => b.style.background = i < s ? colors[s] : '#e2e8f0');
        txt.textContent = pwd.value ? `Strength: ${labels[s]}` : '';
        txt.style.color = pwd.value ? colors[s] : '#64748b';
    });
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>