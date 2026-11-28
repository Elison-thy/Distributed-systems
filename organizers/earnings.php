<?php
/* ============================================================
   UC-19: EARNINGS / REVENUE REPORTS
   Path: organizers/earnings.php
   Features:
     • Total earnings, tickets sold, average ticket price
     • Revenue trend (last 12 months) — Chart.js
     • Per-event revenue breakdown
     • Per-ticket-type breakdown
     • Date range filter
   ============================================================ */

session_start();
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'organizer') {
    header('Location: login.php');
    exit;
}
$organizerID = (int)$_SESSION['user_id'];

/* ---------- DATE RANGE FILTER ---------- */
$from = $_GET['from'] ?? date('Y-m-d', strtotime('-90 days'));
$to   = $_GET['to']   ?? date('Y-m-d');

if (strtotime($from) > strtotime($to)) {
    [$from, $to] = [$to, $from];
}

/* ---------- OVERALL SUMMARY ---------- */
$fromDT = $from . ' 00:00:00';
$toDT   = $to   . ' 23:59:59';

$stmt = $conn->prepare(
    "SELECT
        COALESCE(SUM(p.Amount), 0) AS TotalRevenue,
        COUNT(DISTINCT t.TicketID) AS TicketsSold,
        COUNT(DISTINCT t.EventID)  AS EventsWithSales,
        COALESCE(AVG(p.Amount), 0) AS AvgTicketPrice
     FROM Payments p
     JOIN Tickets t ON t.TicketID = p.TicketID
     JOIN EventOrganizers eo ON eo.EventID = t.EventID
     WHERE eo.OrganizerID = ?
       AND p.Status = 'completed'
       AND p.PaidAt BETWEEN ? AND ?"
);
$stmt->bind_param('iss', $organizerID, $fromDT, $toDT);
$stmt->execute();
$summary = $stmt->get_result()->fetch_assoc();
$stmt->close();

/* ---------- MONTHLY TREND (last 12 months) ---------- */
$stmt = $conn->prepare(
    "SELECT DATE_FORMAT(p.PaidAt, '%Y-%m') AS Month,
            SUM(p.Amount) AS Revenue
     FROM Payments p
     JOIN Tickets t ON t.TicketID = p.TicketID
     JOIN EventOrganizers eo ON eo.EventID = t.EventID
     WHERE eo.OrganizerID = ?
       AND p.Status = 'completed'
       AND p.PaidAt >= DATE_SUB(NOW(), INTERVAL 12 MONTH)
     GROUP BY Month
     ORDER BY Month"
);
$stmt->bind_param('i', $organizerID);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* Fill missing months */
$trend = [];
for ($i = 11; $i >= 0; $i--) {
    $key = date('Y-m', strtotime("-$i months"));
    $trend[$key] = 0.0;
}
foreach ($rows as $r) {
    if (isset($trend[$r['Month']])) {
        $trend[$r['Month']] = (float)$r['Revenue'];
    }
}

/* ---------- PER-EVENT REVENUE ---------- */
$stmt = $conn->prepare(
    "SELECT e.EventID, e.EventName, e.EventDate, e.Location,
            COUNT(DISTINCT t.TicketID) AS TicketsSold,
            COALESCE(SUM(t.TotalPrice), 0) AS GrossRevenue,
            COALESCE(SUM(p.Amount), 0) AS NetRevenue
     FROM Events e
     JOIN EventOrganizers eo ON eo.EventID = e.EventID
     LEFT JOIN Tickets t ON t.EventID = e.EventID
                        AND t.Status IN ('paid','used')
     LEFT JOIN Payments p ON p.TicketID = t.TicketID
                         AND p.Status = 'completed'
     WHERE eo.OrganizerID = ?
     GROUP BY e.EventID
     ORDER BY NetRevenue DESC
     LIMIT 10"
);
$stmt->bind_param('i', $organizerID);
$stmt->execute();
$perEvent = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* ---------- PER-TICKET-TYPE ---------- */
$stmt = $conn->prepare(
    "SELECT tt.TicketName, tt.Price,
            COUNT(DISTINCT t.TicketID) AS Sold,
            COALESCE(SUM(t.Quantity), 0) AS QtySold,
            COALESCE(SUM(t.TotalPrice), 0) AS Revenue
     FROM TicketTypes tt
     JOIN Events e ON e.EventID = tt.EventID
     JOIN EventOrganizers eo ON eo.EventID = e.EventID
     LEFT JOIN Tickets t ON t.TicketTypeID = tt.TicketTypeID
                        AND t.Status IN ('paid','used')
     WHERE eo.OrganizerID = ?
     GROUP BY tt.TicketTypeID
     HAVING Revenue > 0
     ORDER BY Revenue DESC
     LIMIT 8"
);
$stmt->bind_param('i', $organizerID);
$stmt->execute();
$perType = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

/* ---------- REFUNDS ---------- */
$stmt = $conn->prepare(
    "SELECT COALESCE(SUM(p.Amount), 0) AS Refunded
     FROM Payments p
     JOIN Tickets t ON t.TicketID = p.TicketID
     JOIN EventOrganizers eo ON eo.EventID = t.EventID
     WHERE eo.OrganizerID = ? AND p.Status = 'refunded'"
);
$stmt->bind_param('i', $organizerID);
$stmt->execute();
$refunds = (float)$stmt->get_result()->fetch_assoc()['Refunded'];
$stmt->close();
$refunds = abs($refunds); // already negative in DB

$pageTitle = 'Earnings';
$activeNav = 'earnings';
include __DIR__ . '/partials/header.php';
?>

<div class="page-header">
    <div>
        <div class="breadcrumb"><a href="dashboard.php">Dashboard</a> / Earnings</div>
        <h2>💰 Earnings</h2>
        <p>Revenue from <?= date('M d', strtotime($from)) ?>
           to <?= date('M d, Y', strtotime($to)) ?></p>
    </div>
    <a href="earnings_export.php?from=<?= $from ?>&to=<?= $to ?>"
       class="btn btn-primary">
        📥 Export CSV
    </a>
</div>

<!-- Date filter -->
<form method="GET" class="card" style="margin-bottom:24px;padding:18px;">
    <div style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;">
        <div style="flex:1;min-width:160px;">
            <label class="field-label" style="font-size:12.5px;">From</label>
            <input type="date" name="from" value="<?= htmlspecialchars($from) ?>">
        </div>
        <div style="flex:1;min-width:160px;">
            <label class="field-label" style="font-size:12.5px;">To</label>
            <input type="date" name="to" value="<?= htmlspecialchars($to) ?>">
        </div>
        <div style="display:flex;gap:8px;">
            <button type="submit" class="btn btn-primary">Apply</button>
            <a href="earnings.php" class="btn btn-ghost">Reset</a>
        </div>
    </div>

    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;">
        <a href="?from=<?= date('Y-m-d', strtotime('-7 days')) ?>&to=<?= date('Y-m-d') ?>"
           class="btn btn-ghost btn-sm">Last 7 days</a>
        <a href="?from=<?= date('Y-m-d', strtotime('-30 days')) ?>&to=<?= date('Y-m-d') ?>"
           class="btn btn-ghost btn-sm">Last 30 days</a>
        <a href="?from=<?= date('Y-m-d', strtotime('-90 days')) ?>&to=<?= date('Y-m-d') ?>"
           class="btn btn-ghost btn-sm">Last 90 days</a>
        <a href="?from=<?= date('Y-01-01') ?>&to=<?= date('Y-m-d') ?>"
           class="btn btn-ghost btn-sm">This year</a>
        <a href="?from=<?= date('Y-m-d', strtotime('first day of this month')) ?>&to=<?= date('Y-m-d', strtotime('last day of this month')) ?>"
           class="btn btn-ghost btn-sm">This month</a>
    </div>
</form>

<!-- Summary cards -->
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));
            gap:16px;margin-bottom:24px;">
    <div class="card" style="padding:22px;
                             background:linear-gradient(135deg,#ecfdf5,#d1fae5);
                             border-left:4px solid #10b981;">
        <div style="font-size:11.5px;color:#065f46;font-weight:800;
                    text-transform:uppercase;letter-spacing:0.5px;">Total Revenue</div>
        <div style="font-size:32px;font-weight:800;color:#059669;margin-top:8px;
                    letter-spacing:-1px;">
            ₱<?= number_format((float)$summary['TotalRevenue'], 2) ?>
        </div>
    </div>

    <div class="card" style="padding:22px;">
        <div style="font-size:11.5px;color:var(--muted);font-weight:800;
                    text-transform:uppercase;letter-spacing:0.5px;">Tickets Sold</div>
        <div style="font-size:32px;font-weight:800;margin-top:8px;
                    letter-spacing:-1px;">
            <?= number_format((int)$summary['TicketsSold']) ?>
        </div>
    </div>

    <div class="card" style="padding:22px;">
        <div style="font-size:11.5px;color:var(--muted);font-weight:800;
                    text-transform:uppercase;letter-spacing:0.5px;">Avg Ticket</div>
        <div style="font-size:32px;font-weight:800;margin-top:8px;
                    letter-spacing:-1px;">
            ₱<?= number_format((float)$summary['AvgTicketPrice'], 2) ?>
        </div>
    </div>

    <div class="card" style="padding:22px;
                             background:linear-gradient(135deg,#fef2f2,#fee2e2);
                             border-left:4px solid #ef4444;">
        <div style="font-size:11.5px;color:#991b1b;font-weight:800;
                    text-transform:uppercase;letter-spacing:0.5px;">Refunded</div>
        <div style="font-size:32px;font-weight:800;color:#dc2626;margin-top:8px;
                    letter-spacing:-1px;">
            ₱<?= number_format($refunds, 2) ?>
        </div>
    </div>
</div>

<!-- Revenue trend chart -->
<div class="card" style="margin-bottom:24px;">
    <div class="card-head">
        <h3>📈 Revenue Trend (Last 12 Months)</h3>
    </div>
    <div style="height:280px;position:relative;">
        <canvas id="revenueChart"></canvas>
    </div>
</div>

<!-- Two-column: per-event + per-type -->
<div style="display:grid;grid-template-columns:1.4fr 1fr;gap:20px;">
    <!-- Top events -->
    <div class="card">
        <div class="card-head"><h3>🏆 Top Events by Revenue</h3></div>
        <?php if ($perEvent): ?>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Event</th>
                            <th>Tickets</th>
                            <th>Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $maxRev = max(array_map(fn($r) => (float)$r['NetRevenue'], $perEvent)) ?: 1;
                    foreach ($perEvent as $ev):
                        $pct = ((float)$ev['NetRevenue'] / $maxRev) * 100;
                    ?>
                        <tr>
                            <td>
                                <strong style="font-size:13px;">
                                    <?= htmlspecialchars($ev['EventName']) ?>
                                </strong>
                                <div style="font-size:11px;color:var(--muted);">
                                    <?= date('M d, Y', strtotime($ev['EventDate'])) ?>
                                </div>
                                <div style="height:4px;background:#f1f5f9;
                                            border-radius:2px;overflow:hidden;
                                            margin-top:6px;max-width:180px;">
                                    <div style="height:100%;width:<?= $pct ?>%;
                                                background:linear-gradient(90deg,#6366f1,#8b5cf6);
                                                border-radius:2px;"></div>
                                </div>
                            </td>
                            <td>
                                <strong><?= (int)$ev['TicketsSold'] ?></strong>
                            </td>
                            <td>
                                <strong style="color:#059669;">
                                    ₱<?= number_format((float)$ev['NetRevenue'], 2) ?>
                                </strong>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty">
                <p>No revenue yet.</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Top ticket types -->
    <div class="card">
        <div class="card-head"><h3>🎟️ Top Ticket Types</h3></div>
        <?php if ($perType): ?>
            <div style="display:flex;flex-direction:column;gap:14px;">
                <?php
                $maxType = max(array_map(fn($r) => (float)$r['Revenue'], $perType)) ?: 1;
                foreach ($perType as $t):
                    $pct = ((float)$t['Revenue'] / $maxType) * 100;
                ?>
                    <div>
                        <div style="display:flex;justify-content:space-between;
                                    margin-bottom:6px;">
                            <strong style="font-size:13px;">
                                <?= htmlspecialchars($t['TicketName']) ?>
                            </strong>
                            <strong style="font-size:13px;color:#059669;">
                                ₱<?= number_format((float)$t['Revenue'], 2) ?>
                            </strong>
                        </div>
                        <div style="font-size:11.5px;color:var(--muted);
                                    margin-bottom:6px;">
                            ₱<?= number_format((float)$t['Price'], 2) ?> ×
                            <?= (int)$t['QtySold'] ?> sold
                        </div>
                        <div style="height:6px;background:#f1f5f9;
                                    border-radius:3px;overflow:hidden;">
                            <div style="height:100%;width:<?= $pct ?>%;
                                        background:linear-gradient(90deg,#ec4899,#f59e0b);
                                        border-radius:3px;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty"><p>No ticket sales yet.</p></div>
        <?php endif; ?>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
/* ============ REVENUE TREND CHART ============ */
const trendLabels = <?= json_encode(array_map(
    fn($k) => date('M Y', strtotime($k . '-01')),
    array_keys($trend)
)) ?>;
const trendValues = <?= json_encode(array_values($trend)) ?>;

const ctx = document.getElementById('revenueChart').getContext('2d');
const gradient = ctx.createLinearGradient(0, 0, 0, 280);
gradient.addColorStop(0, 'rgba(16, 185, 129, 0.35)');
gradient.addColorStop(1, 'rgba(16, 185, 129, 0.0)');

new Chart(ctx, {
    type: 'line',
    data: {
        labels: trendLabels,
        datasets: [{
            label: 'Revenue (₱)',
            data: trendValues,
            borderColor: '#10b981',
            backgroundColor: gradient,
            borderWidth: 3,
            fill: true,
            tension: 0.4,
            pointBackgroundColor: '#fff',
            pointBorderColor: '#10b981',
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
                    label: (c) => '₱' + Number(c.parsed.y).toLocaleString(
                        undefined, { minimumFractionDigits: 2 }
                    )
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

<?php include __DIR__ . '/partials/footer.php'; ?>