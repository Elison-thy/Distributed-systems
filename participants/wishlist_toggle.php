<?php
/* ============================================================
   WISHLIST TOGGLE — AJAX Endpoint
   POST: action=add|remove, EventID=<int>
   Returns JSON:
     { ok: true, action: 'add'|'remove', count: <int>, icon_svg: '<svg...>' }
   Path: participants/wishlist_toggle.php
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

/* ---------- AUTH ---------- */
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'participant') {
    echo json_encode(['ok' => false, 'error' => 'Please log in first.']);
    exit;
}
$participantID = (int)$_SESSION['user_id'];

/* ---------- INPUT ---------- */
$eventID = (int)($_POST['EventID'] ?? 0);
$action  = $_POST['action'] ?? '';

if (!$eventID || !in_array($action, ['add', 'remove'], true)) {
    echo json_encode(['ok' => false, 'error' => 'Invalid request.']);
    exit;
}

/* ---------- AUTO-CREATE Wishlist TABLE IF MISSING ---------- */
try {
    $conn->query(
        "CREATE TABLE IF NOT EXISTS Wishlist (
            WishlistID    INT AUTO_INCREMENT PRIMARY KEY,
            ParticipantID INT NOT NULL,
            EventID       INT NOT NULL,
            AddedAt       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_wl_participant FOREIGN KEY (ParticipantID)
                REFERENCES Participants(ParticipantID) ON DELETE CASCADE,
            CONSTRAINT fk_wl_event FOREIGN KEY (EventID)
                REFERENCES Events(EventID) ON DELETE CASCADE,
            CONSTRAINT uq_wishlist UNIQUE (ParticipantID, EventID)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
} catch (mysqli_sql_exception $e) {
    echo json_encode(['ok' => false, 'error' => 'Wishlist table error: ' . $e->getMessage()]);
    exit;
}

/* ---------- VERIFY EVENT EXISTS ---------- */
$stmt = $conn->prepare("SELECT EventID FROM Events WHERE EventID = ? LIMIT 1");
$stmt->bind_param('i', $eventID);
$stmt->execute();
$exists = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$exists) {
    echo json_encode(['ok' => false, 'error' => 'Event not found.']);
    exit;
}

/* ---------- PERFORM ACTION ---------- */
try {
    if ($action === 'add') {
        $stmt = $conn->prepare(
            "INSERT IGNORE INTO Wishlist (ParticipantID, EventID) VALUES (?, ?)"
        );
        $stmt->bind_param('ii', $participantID, $eventID);
        $stmt->execute();
        $stmt->close();
    } else {
        $stmt = $conn->prepare(
            "DELETE FROM Wishlist WHERE ParticipantID = ? AND EventID = ?"
        );
        $stmt->bind_param('ii', $participantID, $eventID);
        $stmt->execute();
        $stmt->close();
    }

    /* ---------- GET UPDATED COUNT ---------- */
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS c FROM Wishlist WHERE ParticipantID = ?"
    );
    $stmt->bind_param('i', $participantID);
    $stmt->execute();
    $count = (int)$stmt->get_result()->fetch_assoc()['c'];
    $stmt->close();

    /* ---------- SVG ICONS ---------- */
    $svgOn = '<svg viewBox="0 0 24 24" fill="#ef4444" stroke="#fff"
                   stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                   style="width:18px;height:18px;">
                <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
              </svg>';

    $svgOff = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                    stroke-width="2" stroke-linecap="round" stroke-linejoin="round"
                    style="width:18px;height:18px;">
                 <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
               </svg>';

    echo json_encode([
        'ok'       => true,
        'action'   => $action,
        'count'    => $count,
        'icon_svg' => $action === 'add' ? $svgOn : $svgOff,
    ]);

} catch (mysqli_sql_exception $e) {
    echo json_encode(['ok' => false, 'error' => 'DB error: ' . $e->getMessage()]);
}