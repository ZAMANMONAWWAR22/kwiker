<?php
require_once '../config/auth.php';
requireAdmin();
require_once '../config/db.php';

$fFrom = $_GET['date_from'] ?? date('Y-m-01');
$fTo   = $_GET['date_to']   ?? date('Y-m-d');
$fPay  = $_GET['payment_mode'] ?? '';

$where  = ['DATE(e.created_at) BETWEEN ? AND ?'];
$params = [$fFrom, $fTo];

if ($fPay) { $where[] = 'e.payment_mode = ?'; $params[] = $fPay; }
$whereStr = implode(' AND ', $where);

// Summary
$summary = $pdo->prepare("SELECT COALESCE(SUM(total_amount),0) AS total, COALESCE(SUM(platform_fee),0) AS fee, COALESCE(SUM(technician_payout),0) AS payout, COUNT(*) AS txn FROM earnings e WHERE $whereStr");
$summary->execute($params);
$summary = $summary->fetch();

// Daily chart
$daily = $pdo->prepare("SELECT DATE(e.created_at) AS d, SUM(total_amount) AS total, SUM(platform_fee) AS fee, SUM(technician_payout) AS payout FROM earnings e WHERE $whereStr GROUP BY DATE(e.created_at) ORDER BY d");
$daily->execute($params);
$daily = $daily->fetchAll();

$chartLabels = array_map(fn($r) => date('d M', strtotime($r['d'])), $daily);
$chartTotal  = array_map(fn($r) => (float)$r['total'],  $daily);
$chartFee    = array_map(fn($r) => (float)$r['fee'],    $daily);
$chartPayout = array_map(fn($r) => (float)$r['payout'], $daily);

// Earnings table
$pageNum = max(1,(int)($_GET['page'] ?? 1));
$perPage = 15;
$offset  = ($pageNum-1)*$perPage;

$total = (int)$pdo->prepare("SELECT COUNT(*) FROM earnings e WHERE $whereStr")->execute($params) ? 0 : 0;
$cS = $pdo->prepare("SELECT COUNT(*) FROM earnings e WHERE $whereStr"); $cS->execute($params); $total=(int)$cS->fetchColumn();
$totalPages = max(1,ceil($total/$perPage));

$rows = $pdo->prepare("
    SELECT e.*, b.booking_no, b.payment_mode AS pay_mode,
           su.name AS seeker_name, tu.name AS tech_name,
           s.name AS service_name
    FROM earnings e
    JOIN bookings b ON e.booking_id=b.id
    JOIN seeks sk ON b.seeker_id=sk.id JOIN users su ON sk.user_id=su.id
    JOIN services s ON b.service_id=s.id
    LEFT JOIN technicians t ON b.technician_id=t.id LEFT JOIN users tu ON t.user_id=tu.id
    WHERE $whereStr
    ORDER BY e.created_at DESC
    LIMIT $perPage OFFSET $offset
");
$rows->execute($params);
$rows = $rows->fetchAll();

// Previous period for comparison
$days  = max(1,(new DateTime($fTo))->diff(new DateTime($fFrom))->days + 1);
$prev1 = date('Y-m-d', strtotime($fFrom . " -$days days"));
$prev2 = date('Y-m-d', strtotime($fFrom . ' -1 day'));
$prevSum = $pdo->prepare('SELECT COALESCE(SUM(total_amount),0) FROM earnings WHERE DATE(created_at) BETWEEN ? AND ?');
$prevSum->execute([$prev1, $prev2]);
$prevTotal = (float)$prevSum->fetchColumn();
$chgPct  = $prevTotal > 0 ? round((($summary['total'] - $prevTotal) / $prevTotal) * 100, 1) : 0;

$currentPage  = 'earnings';
$pageTitle    = 'Earnings';
$pageSubtitle = 'Revenue breakdown ' . date('d M', strtotime($fFrom)) . ' – ' . date('d M Y', strtotime($fTo));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Earnings – Kwiker Admin</title>
    <link rel="stylesheet" href="/kwiker/assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
<div class="app-wrapper">
<?php require_once '../includes/admin-sidebar.php'; ?>
<div class="main-wrapper">
<?php require_once '../includes/admin-header.php'; ?>
<main class="page-content">

    <!-- Header + date filter -->
    <div class="page-header">
        <div class="page-header-left"><h1>Earnings</h1><p><?= number_format($summary['txn']) ?> transactions in selected period</p></div>
        <form method="GET" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
            <input type="date" name="date_from" class="filter-input" style="width:auto;" value="<?= htmlspecialchars($fFrom) ?>">
            <input type="date" name="date_to"   class="filter-input" style="width:auto;" value="<?= htmlspecialchars($fTo) ?>">
            <select name="payment_mode" class="filter-select" style="width:auto;">
                <option value="">All Modes</option>
                <?php foreach (['upi'=>'UPI','cash'=>'Cash','card'=>'Card'] as $v=>$l): ?><option value="<?= $v ?>" <?= $fPay===$v?'selected':'' ?>><?= $l ?></option><?php endforeach; ?>
            </select>
            <button type="submit" class="btn-primary-sm"><i class="fa-solid fa-filter"></i> Apply</button>
            <a href="earnings.php" class="btn-icon" title="Reset"><i class="fa-solid fa-xmark"></i></a>
        </form>
    </div>

    <!-- Summary cards -->
    <div class="stats-grid" style="margin-bottom:20px;">
        <div class="stat-card">
            <div class="stat-icon orange"><i class="fa-solid fa-indian-rupee-sign"></i></div>
            <div class="stat-info">
                <div class="stat-label">Total Revenue</div>
                <div class="stat-value">₹<?= number_format($summary['total']) ?></div>
                <div class="stat-change <?= $chgPct >= 0 ? 'up' : 'down' ?>"><i class="fa-solid fa-arrow-<?= $chgPct>=0?'up':'down' ?>"></i> <?= abs($chgPct) ?>% vs prev period</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon blue"><i class="fa-solid fa-building"></i></div>
            <div class="stat-info">
                <div class="stat-label">Platform Fee</div>
                <div class="stat-value">₹<?= number_format($summary['fee']) ?></div>
                <div class="stat-change up"><?= $summary['total'] > 0 ? round($summary['fee']/$summary['total']*100) : 0 ?>% of revenue</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon green"><i class="fa-solid fa-user-gear"></i></div>
            <div class="stat-info">
                <div class="stat-label">Technician Payout</div>
                <div class="stat-value">₹<?= number_format($summary['payout']) ?></div>
                <div class="stat-change up"><?= $summary['total'] > 0 ? round($summary['payout']/$summary['total']*100) : 0 ?>% of revenue</div>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon purple"><i class="fa-solid fa-receipt"></i></div>
            <div class="stat-info">
                <div class="stat-label">Avg Order Value</div>
                <div class="stat-value">₹<?= $summary['txn'] > 0 ? number_format($summary['total']/$summary['txn']) : 0 ?></div>
                <div class="stat-change up">Per transaction</div>
            </div>
        </div>
    </div>

    <!-- Chart -->
    <div class="card" style="margin-bottom:20px;">
        <div class="card-header"><div class="card-title">Daily Earnings Breakdown</div></div>
        <div class="chart-container"><canvas id="earningsChart"></canvas></div>
    </div>

    <!-- Table -->
    <div class="card">
        <div class="card-header"><div class="card-title">Transaction Breakdown</div><span class="card-badge"><?= number_format($total) ?> records</span></div>
        <div class="table-responsive">
            <table>
                <thead><tr><th>Booking #</th><th>Customer</th><th>Service</th><th>Technician</th><th>Total</th><th>Platform Fee</th><th>Tech Payout</th><th>Mode</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                <tr>
                    <td><span class="booking-no">#<?= htmlspecialchars($r['booking_no']) ?></span></td>
                    <td style="font-size:12.5px;"><?= htmlspecialchars($r['seeker_name']) ?></td>
                    <td style="font-size:12.5px;"><?= htmlspecialchars($r['service_name']) ?></td>
                    <td style="font-size:12.5px;"><?= htmlspecialchars($r['tech_name'] ?? '—') ?></td>
                    <td style="font-weight:700;">₹<?= number_format($r['total_amount']) ?></td>
                    <td style="color:var(--accent);font-weight:600;">₹<?= number_format($r['platform_fee']) ?></td>
                    <td style="color:var(--green);font-weight:600;">₹<?= number_format($r['technician_payout']) ?></td>
                    <td style="font-size:12px;font-weight:600;text-transform:uppercase;"><?= $r['pay_mode'] ?></td>
                    <td style="font-size:12px;color:var(--muted);"><?= date('d M Y', strtotime($r['created_at'])) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($rows)): ?><tr><td colspan="9"><div class="empty-state"><i class="fa-solid fa-receipt"></i><p>No earnings records.</p></div></td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="pagination">
            <div class="pagination-info">Showing <?= min(($pageNum-1)*$perPage+1,$total) ?>–<?= min($pageNum*$perPage,$total) ?> of <?= number_format($total) ?></div>
            <div class="pagination-btns">
                <?php if ($pageNum>1): ?><a href="?<?= http_build_query(array_filter(['date_from'=>$fFrom,'date_to'=>$fTo,'payment_mode'=>$fPay,'page'=>$pageNum-1])) ?>" class="page-btn"><i class="fa-solid fa-chevron-left"></i></a><?php endif; ?>
                <?php for($i=max(1,$pageNum-2);$i<=min($totalPages,$pageNum+2);$i++): ?><a href="?<?= http_build_query(array_filter(['date_from'=>$fFrom,'date_to'=>$fTo,'payment_mode'=>$fPay,'page'=>$i])) ?>" class="page-btn <?= $i===$pageNum?'active':'' ?>"><?= $i ?></a><?php endfor; ?>
                <?php if ($pageNum<$totalPages): ?><a href="?<?= http_build_query(array_filter(['date_from'=>$fFrom,'date_to'=>$fTo,'payment_mode'=>$fPay,'page'=>$pageNum+1])) ?>" class="page-btn"><i class="fa-solid fa-chevron-right"></i></a><?php endif; ?>
            </div>
        </div>
    </div>

</main></div></div>
<script>
window.EARN_DATA = { labels:<?= json_encode($chartLabels) ?>, total:<?= json_encode($chartTotal) ?>, fee:<?= json_encode($chartFee) ?>, payout:<?= json_encode($chartPayout) ?> };
</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const D = window.EARN_DATA;
new Chart(document.getElementById('earningsChart'), {
    type: 'bar',
    data: {
        labels: D.labels,
        datasets: [
            { label:'Platform Fee', data:D.fee,    backgroundColor:'#2563eb', borderRadius:4, stack:'s' },
            { label:'Tech Payout',  data:D.payout, backgroundColor:'#22c55e', borderRadius:4, stack:'s' },
        ]
    },
    options: { responsive:true, plugins:{ legend:{ position:'top' }, tooltip:{ callbacks:{ label:ctx=>' ₹'+ctx.parsed.y.toLocaleString('en-IN') } } }, scales:{ x:{ grid:{display:false} }, y:{ beginAtZero:true, grid:{color:'#f1f5f9'}, ticks:{ callback:v=>'₹'+(v>=1000?(v/1000)+'K':v) } } } }
});
document.getElementById('hamburger')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.add('open');document.getElementById('sidebarOverlay').classList.add('active');document.body.style.overflow='hidden';});
document.getElementById('sidebarOverlay')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.remove('open');document.getElementById('sidebarOverlay').classList.remove('active');document.body.style.overflow='';});
</script>
</body></html>
