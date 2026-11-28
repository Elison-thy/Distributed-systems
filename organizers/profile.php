<?php
/* ============================================================
   UC-14: MANAGE PROFILE
   - View / edit OrganizerName, ContactNumber, Email
   - Change password (requires current password)
   Path: organizers/profile.php
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

// ---------- AUTH GUARD ----------
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'organizer') {
    header('Location: login.php');
    exit;
}
$organizerID = (int)$_SESSION['user_id'];

// ---------- FLASH ----------
$success = $_SESSION['flash_success'] ?? '';
$error   = $_SESSION['flash_error']   ?? '';
unset($_SESSION['flash_success'], $_SESSION['flash_error']);

$errors        = [];
$pwdErrors     = [];

/* ============================================================
   HANDLE: UPDATE PROFILE INFO
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_profile') {

    $name    = trim($_POST['OrganizerName'] ?? '');
    $contact = trim($_POST['ContactNumber'] ?? '');
    $email   = trim($_POST['Email']         ?? '');

    if ($name === '') {
        $errors[] = "Organizer name is required.";
    } elseif (mb_strlen($name) > 255) {
        $errors[] = "Organizer name must be 255 characters or fewer.";
    }

    if ($email === '') {
        $errors[] = "Email is required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    } elseif (mb_strlen($email) > 255) {
        $errors[] = "Email must be 255 characters or fewer.";
    }

    if ($contact !== '' && mb_strlen($contact) > 20) {
        $errors[] = "Contact number must be 20 characters or fewer.";
    }

    // Duplicate email check
    if (empty($errors)) {
        $stmt = $conn->prepare(
            "SELECT OrganizerID FROM Organizers WHERE Email = ? AND OrganizerID != ?"
        );
        $stmt->bind_param('si', $email, $organizerID);
        $stmt->execute();
        $dup = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($dup) {
            $errors[] = "That email is already used by another organizer.";
        }
    }

    if (empty($errors)) {
        try {
            $stmt = $conn->prepare(
                "UPDATE Organizers
                 SET OrganizerName = ?, ContactNumber = ?, Email = ?
                 WHERE OrganizerID = ?"
            );
            $contactParam = ($contact !== '') ? $contact : null;
            $stmt->bind_param('sssi', $name, $contactParam, $email, $organizerID);
            $stmt->execute();
            $stmt->close();

            // Refresh session name
            $_SESSION['user_name']  = $name;
            $_SESSION['user_email'] = $email;

            $_SESSION['flash_success'] = "Profile updated successfully!";
            header('Location: profile.php');
            exit;

        } catch (mysqli_sql_exception $e) {
            $errors[] = "Update failed: " . $e->getMessage();
        }
    }
}

/* ============================================================
   HANDLE: CHANGE PASSWORD
   ============================================================ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'change_password') {

    $current = $_POST['CurrentPassword'] ?? '';
    $new     = $_POST['NewPassword']     ?? '';
    $confirm = $_POST['ConfirmPassword'] ?? '';

    // Fetch current hash
    $stmt = $conn->prepare(
        "SELECT PasswordHash FROM Organizers WHERE OrganizerID = ?"
    );
    $stmt->bind_param('i', $organizerID);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || !password_verify($current, $row['PasswordHash'])) {
        $pwdErrors[] = "Current password is incorrect.";
    }
    if (strlen($new) < 6) {
        $pwdErrors[] = "New password must be at least 6 characters.";
    }
    if ($new !== $confirm) {
        $pwdErrors[] = "New passwords do not match.";
    }
    if ($current === $new && $new !== '') {
        $pwdErrors[] = "New password must be different from current.";
    }

    if (empty($pwdErrors)) {
        try {
            $newHash = password_hash($new, PASSWORD_DEFAULT);
            $stmt = $conn->prepare(
                "UPDATE Organizers SET PasswordHash = ? WHERE OrganizerID = ?"
            );
            $stmt->bind_param('si', $newHash, $organizerID);
            $stmt->execute();
            $stmt->close();

            $_SESSION['flash_success'] = "Password changed successfully!";
            header('Location: profile.php');
            exit;

        } catch (mysqli_sql_exception $e) {
            $pwdErrors[] = "Password update failed: " . $e->getMessage();
        }
    }
}

/* ============================================================
   LOAD CURRENT USER
   ============================================================ */
$stmt = $conn->prepare(
    "SELECT OrganizerID, OrganizerName, ContactNumber, Email, CreatedAt
     FROM Organizers WHERE OrganizerID = ?"
);
$stmt->bind_param('i', $organizerID);
$stmt->execute();
$me = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$me) {
    session_destroy();
    header('Location: login.php');
    exit;
}

/* ============================================================
   QUICK STATS (uses tickets + payments if available)
   ============================================================ */
$quickStats = [
    'total_events' => 0,
    'total_tickets'=> 0,
    'total_earned' => 0.0,
    'member_since' => $me['CreatedAt'] ?? null,
];

$stmt = $conn->prepare(
    "SELECT COUNT(*) AS c FROM EventOrganizers WHERE OrganizerID = ?"
);
$stmt->bind_param('i', $organizerID);
$stmt->execute();
$quickStats['total_events'] = (int)$stmt->get_result()->fetch_assoc()['c'];
$stmt->close();

try {
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS c
         FROM Tickets t
         JOIN EventOrganizers eo ON eo.EventID = t.EventID
         WHERE eo.OrganizerID = ?"
    );
    $stmt->bind_param('i', $organizerID);
    $stmt->execute();
    $quickStats['total_tickets'] = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();

    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM(p.Amount), 0) AS s
         FROM Payments p
         JOIN Tickets t ON t.TicketID = p.TicketID
         JOIN EventOrganizers eo ON eo.EventID = t.EventID
         WHERE eo.OrganizerID = ? AND p.Status = 'completed'"
    );
    $stmt->bind_param('i', $organizerID);
    $stmt->execute();
    $quickStats['total_earned'] = (float)$stmt->get_result()->fetch_assoc()['s'];
    $stmt->close();
} catch (mysqli_sql_exception $e) {
    // Optional tables missing — ignore
}

/* ============================================================
   RENDER
   ============================================================ */
$pageTitle = 'My Profile';
$activeNav = 'profile';
include __DIR__ . '/partials/header.php';
?>

<!-- ============ PAGE HEADER ============ -->
<div class="page-header">
    <div>
        <div class="breadcrumb">
            <a href="dashboard.php">Dashboard</a> / Profile
        </div>
        <h2>My Profile</h2>
        <p>Manage your account information and security.</p>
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

<!-- ============ HERO CARD ============ -->
<div class="card profile-hero" style="margin-bottom:24px;">
    <div class="hero-bg"></div>

    <div class="hero-content">
        <div class="hero-avatar">
            <?= htmlspecialchars(strtoupper(substr($me['OrganizerName'], 0, 1))) ?>
        </div>

        <div class="hero-info">
            <h3><?= htmlspecialchars($me['OrganizerName']) ?></h3>
            <p>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                     stroke-linecap="round" stroke-linejoin="round"
                     style="width:14px;height:14px;vertical-align:-2px;">
                    <rect x="2" y="4" width="20" height="16" rx="2"/>
                    <path d="m22 7-10 6L2 7"/>
                </svg>
                <?= htmlspecialchars($me['Email'] ?? '—') ?>
            </p>
            <?php if (!empty($me['ContactNumber'])): ?>
                <p>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                         stroke-linecap="round" stroke-linejoin="round"
                         style="width:14px;height:14px;vertical-align:-2px;">
                        <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/>
                    </svg>
                    <?= htmlspecialchars($me['ContactNumber']) ?>
                </p>
            <?php endif; ?>
        </div>

        <div class="hero-badge">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                 stroke-linecap="round" stroke-linejoin="round">
                <path d="M20 7h-4V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2H4a2 2 0 0 0-2 2v11a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2z"/>
            </svg>
            Organizer
        </div>
    </div>

    <!-- Quick stats row -->
    <div class="hero-stats">
        <div class="hero-stat">
            <div class="hs-value"><?= number_format($quickStats['total_events']) ?></div>
            <div class="hs-label">Events Created</div>
        </div>
        <div class="hero-stat">
            <div class="hs-value"><?= number_format($quickStats['total_tickets']) ?></div>
            <div class="hs-label">Tickets Sold</div>
        </div>
        <div class="hero-stat">
            <div class="hs-value">₱<?= number_format($quickStats['total_earned'], 2) ?></div>
            <div class="hs-label">Total Earned</div>
        </div>
        <div class="hero-stat">
            <div class="hs-value">
                <?= $quickStats['member_since']
                      ? date('M Y', strtotime($quickStats['member_since']))
                      : '—' ?>
            </div>
            <div class="hs-label">Member Since</div>
        </div>
    </div>
</div>

<!-- ============ TWO-COLUMN GRID ============ -->
<div class="profile-grid">

    <!-- ============ LEFT: PROFILE INFO ============ -->
    <div class="card">
        <div class="card-head">
            <h3>📝 Profile Information</h3>
        </div>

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

        <form method="POST" id="profileForm" novalidate>
            <input type="hidden" name="action" value="update_profile">

            <div class="form-group">
                <label class="field-label">Organizer Name <span class="req">*</span></label>
                <input type="text" name="OrganizerName" id="pName"
                       maxlength="255" required
                       value="<?= htmlspecialchars($me['OrganizerName']) ?>">
            </div>

            <div class="form-group">
                <label class="field-label">Email Address <span class="req">*</span></label>
                <input type="email" name="Email" id="pEmail"
                       maxlength="255" required
                       value="<?= htmlspecialchars($me['Email'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label class="field-label">Contact Number</label>
                <input type="tel" name="ContactNumber" id="pContact"
                       maxlength="20"
                       value="<?= htmlspecialchars($me['ContactNumber'] ?? '') ?>"
                       placeholder="09171234567">
            </div>

            <div style="display:flex;gap:12px;justify-content:flex-end;">
                <button type="reset" class="btn btn-ghost">Reset</button>
                <button type="submit" class="btn btn-primary">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                         stroke-linecap="round" stroke-linejoin="round">
                        <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
                        <polyline points="17 21 17 13 7 13 7 21"/>
                        <polyline points="7 3 7 8 15 8"/>
                    </svg>
                    Save Changes
                </button>
            </div>
        </form>
    </div>

    <!-- ============ RIGHT: PASSWORD ============ -->
    <div class="card">
        <div class="card-head">
            <h3>🔒 Change Password</h3>
        </div>

        <?php if ($pwdErrors): ?>
            <div class="alert alert-error">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                     stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"/>
                    <line x1="12" y1="8" x2="12" y2="12"/>
                    <line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                <ul><?php foreach ($pwdErrors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <form method="POST" id="passwordForm" novalidate>
            <input type="hidden" name="action" value="change_password">

            <div class="form-group">
                <label class="field-label">Current Password <span class="req">*</span></label>
                <div class="pwd-wrap">
                    <input type="password" name="CurrentPassword" id="curPwd"
                           required placeholder="Enter current password">
                    <button type="button" class="pwd-toggle" data-target="curPwd">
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

            <div class="form-group">
                <label class="field-label">New Password <span class="req">*</span></label>
                <div class="pwd-wrap">
                    <input type="password" name="NewPassword" id="newPwd"
                           minlength="6" required placeholder="Minimum 6 characters">
                    <button type="button" class="pwd-toggle" data-target="newPwd">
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

            <div class="form-group">
                <label class="field-label">Confirm New Password <span class="req">*</span></label>
                <div class="pwd-wrap">
                    <input type="password" name="ConfirmPassword" id="confPwd"
                           minlength="6" required placeholder="Re-enter new password">
                    <button type="button" class="pwd-toggle" data-target="confPwd">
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

            <div style="display:flex;justify-content:flex-end;">
                <button type="submit" class="btn btn-primary">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"
                         stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="11" width="18" height="11" rx="2"/>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                    </svg>
                    Update Password
                </button>
            </div>
        </form>

        <!-- Security tips -->
        <div class="tips">
            <div class="tips-head">💡 Password tips</div>
            <ul>
                <li>At least 8 characters recommended</li>
                <li>Mix uppercase, lowercase, numbers &amp; symbols</li>
                <li>Avoid dictionary words or personal info</li>
            </ul>
        </div>
    </div>

</div>

<!-- ============ DANGER ZONE ============ -->
<div class="card" style="margin-top:24px;border:2px solid #fee2e2;">
    <div class="card-head">
        <h3 style="color:#b91c1c;">⚠️ Danger Zone</h3>
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;
                flex-wrap:wrap;gap:16px;">
        <div>
            <strong style="display:block;margin-bottom:4px;">Log out of all devices</strong>
            <span style="font-size:13px;color:var(--muted);">
                Ends your current session immediately.
            </span>
        </div>
        <a href="logout.php" class="btn btn-danger"
           onclick="return confirm('Log out now?');">
           Log Out
        </a>
    </div>
</div>

<!-- ============================================================
     STYLES
     ============================================================ -->
<style>
    /* ---------- Hero card ---------- */
    .profile-hero {
        position: relative;
        overflow: hidden;
        padding: 0 !important;
    }
    .hero-bg {
        position: absolute;
        top: 0; left: 0; right: 0;
        height: 130px;
        background: linear-gradient(135deg, #6366f1 0%, #8b5cf6 50%, #ec4899 100%);
    }
    .hero-bg::after {
        content: '';
        position: absolute; inset: 0;
        background:
            radial-gradient(circle at 20% 30%, rgba(255,255,255,.2) 0%, transparent 40%),
            radial-gradient(circle at 80% 70%, rgba(255,255,255,.15) 0%, transparent 50%);
    }
    .hero-content {
        position: relative;
        display: flex;
        align-items: flex-end;
        gap: 20px;
        padding: 70px 28px 20px;
        flex-wrap: wrap;
    }
    .hero-avatar {
        width: 96px;
        height: 96px;
        border-radius: 24px;
        background: linear-gradient(135deg, #6366f1, #ec4899);
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 42px;
        font-weight: 900;
        box-shadow: 0 15px 35px -10px rgba(99,102,241,.7),
                    0 0 0 5px #fff;
        flex-shrink: 0;
    }
    .hero-info {
        flex: 1;
        min-width: 200px;
        padding-bottom: 6px;
    }
    .hero-info h3 {
        font-size: 24px;
        font-weight: 800;
        letter-spacing: -0.5px;
        margin-bottom: 8px;
    }
    .hero-info p {
        font-size: 13px;
        color: var(--muted);
        margin-bottom: 4px;
    }
    .hero-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 14px;
        background: linear-gradient(135deg, #eef2ff, #fce7f3);
        color: #6366f1;
        font-size: 12px;
        font-weight: 800;
        border-radius: 20px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 6px;
    }
    .hero-badge svg { width: 14px; height: 14px; }

    .hero-stats {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        border-top: 1px solid var(--border);
        margin-top: 4px;
    }
    .hero-stat {
        padding: 16px 20px;
        text-align: center;
        border-right: 1px solid var(--border);
    }
    .hero-stat:last-child { border-right: none; }
    .hs-value {
        font-size: 18px;
        font-weight: 800;
        letter-spacing: -0.3px;
        color: var(--text);
    }
    .hs-label {
        font-size: 11px;
        color: var(--muted);
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-top: 4px;
    }

    /* ---------- 2-column grid ---------- */
    .profile-grid {
        display: grid;
        grid-template-columns: 1.2fr 1fr;
        gap: 20px;
    }
    @media (max-width: 900px) {
        .profile-grid { grid-template-columns: 1fr; }
    }

    /* ---------- Password toggle ---------- */
    .pwd-wrap { position: relative; }
    .pwd-wrap input { padding-right: 44px; }
    .pwd-toggle {
        position: absolute;
        right: 10px; top: 50%;
        transform: translateY(-50%);
        background: none;
        border: none;
        cursor: pointer;
        color: #94a3b8;
        padding: 6px;
        border-radius: 6px;
        transition: 0.2s;
        display: flex;
        align-items: center;
    }
    .pwd-toggle:hover { color: var(--primary); background: rgba(99,102,241,.08); }
    .pwd-toggle svg { width: 18px; height: 18px; }
    .pwd-toggle .eye-off { display: none; }
    .pwd-toggle.active .eye-on  { display: none; }
    .pwd-toggle.active .eye-off { display: block; }

    /* ---------- Strength meter ---------- */
    .strength-bar {
        display: flex;
        gap: 4px;
        margin-top: 8px;
    }
    .strength-bar span {
        flex: 1;
        height: 4px;
        background: var(--border);
        border-radius: 2px;
        transition: background .3s;
    }
    .strength-text {
        font-size: 12px;
        color: var(--muted);
        margin-top: 6px;
        font-weight: 600;
        min-height: 16px;
    }

    /* ---------- Tips box ---------- */
    .tips {
        margin-top: 22px;
        padding: 14px 16px;
        background: #f8fafc;
        border-left: 3px solid var(--primary);
        border-radius: 8px;
    }
    .tips-head {
        font-size: 12.5px;
        font-weight: 700;
        margin-bottom: 8px;
        color: var(--primary);
    }
    .tips ul {
        margin: 0;
        padding-left: 18px;
        font-size: 12.5px;
        color: var(--muted);
        line-height: 1.7;
    }

    /* ---------- Responsive ---------- */
    @media (max-width: 520px) {
        .hero-avatar { width: 76px; height: 76px; font-size: 32px; border-radius: 20px; }
        .hero-info h3 { font-size: 20px; }
        .hero-content { padding: 60px 20px 16px; gap: 14px; }
        .hero-badge { font-size: 10.5px; padding: 5px 10px; }
        .hero-stat { padding: 12px 10px; }
        .hs-value { font-size: 16px; }
    }
</style>

<script>
/* ============================================================
   PROFILE JS
   ============================================================ */
document.addEventListener('DOMContentLoaded', () => {

    /* ---------- Password show/hide ---------- */
    document.querySelectorAll('.pwd-toggle').forEach(btn => {
        btn.addEventListener('click', () => {
            const input = document.getElementById(btn.dataset.target);
            const showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            btn.classList.toggle('active', !showing);
        });
    });

    /* ---------- Password strength meter ---------- */
    const newPwd    = document.getElementById('newPwd');
    const strength  = document.querySelectorAll('#strengthBar span');
    const strText   = document.getElementById('strengthText');

    function scorePassword(pw) {
        let s = 0;
        if (!pw) return 0;
        if (pw.length >= 6)   s++;
        if (pw.length >= 10)  s++;
        if (/[A-Z]/.test(pw) && /[a-z]/.test(pw)) s++;
        if (/\d/.test(pw))    s++;
        if (/[^A-Za-z0-9]/.test(pw)) s++;
        return Math.min(s, 4);
    }

    const labels = ['', 'Weak', 'Fair', 'Good', 'Strong'];
    const colors = ['#e2e8f0', '#ef4444', '#f59e0b', '#3b82f6', '#10b981'];

    newPwd.addEventListener('input', () => {
        const s = scorePassword(newPwd.value);
        strength.forEach((seg, i) => {
            seg.style.background = i < s ? colors[s] : '#e2e8f0';
        });
        strText.textContent = newPwd.value
            ? `Password strength: ${labels[s]}`
            : '';
        strText.style.color = newPwd.value ? colors[s] : '#64748b';
    });

    /* ---------- Profile form: client-side email check ---------- */
    const profileForm = document.getElementById('profileForm');
    profileForm.addEventListener('submit', e => {
        const email = document.getElementById('pEmail').value.trim();
        const re    = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!re.test(email)) {
            e.preventDefault();
            document.getElementById('pEmail').focus();
        }
    });

    /* ---------- Password form: client-side match check ---------- */
    const pwdForm = document.getElementById('passwordForm');
    pwdForm.addEventListener('submit', e => {
        const a = document.getElementById('newPwd').value;
        const b = document.getElementById('confPwd').value;
        if (a !== b) {
            e.preventDefault();
            document.getElementById('confPwd').focus();
        }
    });
});
</script>

<?php include __DIR__ . '/partials/footer.php'; ?>