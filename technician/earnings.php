<?php
require_once '../config/auth.php';
requireTechnician();
require_once '../config/db.php';

$techId = (int)($_SESSION['profile_id'] ?? 0);
$userId = (int)($_SESSION['auth_id']    ?? 0);

function tFloat(PDO $p, string $sql, array $params): float {
    $s = $p->prepare($sql); $s->execute($params); return (float)$s->fetchColumn();
}
function tInt(PDO $p, string $sql, array $params): int {
    $s = $p->prepare($sql); $s->execute($params); return (int)$s->fetchColumn();
}

/* ── Summary ────────────────────────────────────────────────── */
$todayEarnings = tFloat($pdo,
    "SELECT COALESCE(SUM(e.technician_payout),0) FROM earnings e JOIN bookings b ON e.booking_id=b.id WHERE b.technician_id=? AND DATE(e.created_at)=CURDATE()",
    [$techId]);

$monthEarnings = tFloat($pdo,
    "SELECT COALESCE(SUM(e.technician_payout),0) FROM earnings e JOIN bookings b ON e.booking_id=b.id WHERE b.technician_id=? AND MONTH(e.created_at)=MONTH(CURDATE()) AND YEAR(e.created_at)=YEAR(CURDATE())",
    [$techId]);

$totalEarnings = tFloat($pdo,
    "SELECT COALESCE(SUM(e.technician_payout),0) FROM earnings e JOIN bookings b ON e.booking_id=b.id WHERE b.technician_id=?",
    [$techId]);

$totalJobs = tInt($pdo, "SELECT total_jobs FROM technicians WHERE id=?", [$techId]);

$avgPerDay = $totalJobs > 0
    ? tFloat($pdo, "SELECT COALESCE(AVG(daily_total),0) FROM (SELECT DATE(e.created_at) AS d, SUM(e.technician_payout) AS daily_total FROM earnings e JOIN bookings b ON e.booking_id=b.id WHERE b.technician_id=? GROUP BY DATE(e.created_at)) t", [$techId])
    : 0;

/* ── Chart data: last 30 days ───────────────────────────────── */
$chartRows = $pdo->prepare("
    SELECT DATE(e.created_at) AS d, COALESCE(SUM(e.technician_payout),0) AS earn
    FROM   earnings e
    JOIN   bookings b ON e.booking_id=b.id
    WHERE  b.technician_id=? AND e.created_at >= CURDATE() - INTERVAL 29 DAY
    GROUP  BY DATE(e.created_at)
    ORDER  BY d
");
$chartRows->execute([$techId]);
$chartRows = $chartRows->fetchAll();

$chartLabels = array_map(fn($r) => date('d M', strtotime($r['d'])), $chartRows);
$chartData   = array_map(fn($r) => (float)$r['earn'], $chartRows);

/* ── Earnings list ──────────────────────────────────────────── */
$pageNum = max(1,(int)($_GET['page'] ?? 1));
$perPage = 15;
$offset  = ($pageNum-1)*$perPage;

$total = tInt($pdo, "SELECT COUNT(*) FROM earnings e JOIN bookings b ON e.booking_id=b.id WHERE b.technician_id=?", [$techId]);
$totalPages = max(1,ceil($total/$perPage));

$list = $pdo->prepare("
    SELECT e.*, b.booking_no, b.payment_mode AS pay_mode,
           s.name AS service_name, e.created_at AS earn_date
    FROM   earnings e
    JOIN   bookings b ON e.booking_id=b.id
    JOIN   services s ON b.service_id=s.id
    WHERE  b.technician_id=?
    ORDER  BY e.created_at DESC
    LIMIT  $perPage OFFSET $offset
");
$list->execute([$techId]);
$list = $list->fetchAll();

$notifCount = tInt($pdo, 'SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0', [$userId]);
$activePage = 'earnings';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>Earnings – Kwiker</title>
    <link rel="stylesheet" href="/kwiker/assets/css/technician.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

<!-- App Bar -->
<div class="app-bar">
    <div class="app-bar-row">
        <a href="/kwiker/technician/dashboard.php" class="icon-btn" style="background:rgba(255,255,255,0.15);">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div style="flex:1;text-align:center;">
            <div class="app-bar-name" style="font-size:16px;">Earnings</div>
        </div>
        <div style="width:36px;"></div>
    </div>
</div>

<div class="page-content" style="padding-bottom:90px;">

    <!-- Summary boxes -->
    <div class="earnings-summary">
        <div class="earnings-box">
            <div class="earnings-box-label">Today</div>
            <div class="earnings-box-value">₹<?= number_format($todayEarnings) ?></div>
            <div class="earnings-box-change up"><i class="fa-solid fa-arrow-up"></i> Today</div>
        </div>
        <div class="earnings-box">
            <div class="earnings-box-label">This Month</div>
            <div class="earnings-box-value">₹<?= number_format($monthEarnings) ?></div>
            <div class="earnings-box-change up"><i class="fa-solid fa-arrow-up"></i> <?= date('M Y') ?></div>
        </div>
        <div class="earnings-box">
            <div class="earnings-box-label">Total Earnings</div>
            <div class="earnings-box-value">₹<?= number_format($totalEarnings) ?></div>
            <div class="earnings-box-change" style="color:var(--muted);"><?= number_format($totalJobs) ?> completed jobs</div>
        </div>
        <div class="earnings-box">
            <div class="earnings-box-label">Average / Day</div>
            <div class="earnings-box-value">₹<?= number_format($avgPerDay) ?></div>
            <div class="earnings-box-change" style="color:var(--muted);">Per working day</div>
        </div>
    </div>

    <!-- Chart -->
    <div class="card" style="margin-bottom:20px;">
        <div style="font-size:13px;font-weight:700;color:var(--text);margin-bottom:14px;">Earnings — Last 30 Days</div>
        <div style="position:relative;"><canvas id="earningsChart" height="160"></canvas></div>
    </div>

    <!-- Earnings list -->
    <div style="font-size:13px;font-weight:700;color:var(--text);margin-bottom:12px;">Transaction History</div>

    <?php if (empty($list)): ?>
    <div style="text-align:center;padding:32px 0;color:var(--muted);">
        <i class="fa-solid fa-receipt" style="font-size:36px;opacity:0.3;display:block;margin-bottom:10px;"></i>
        <p style="font-size:13.5px;">No earnings yet.</p>
    </div>
    <?php else: ?>
    <div class="earnings-list">
        <?php foreach ($list as $row): ?>
        <div class="earnings-list-item">
            <div class="earnings-item-left">
                <div class="earnings-item-no">#<?= htmlspecialchars($row['booking_no']) ?></div>
                <div class="earnings-item-svc"><?= htmlspecialchars($row['service_name']) ?></div>
                <div class="earnings-item-date"><?= date('d M Y', strtotime($row['earn_date'])) ?> · <?= strtoupper($row['pay_mode']) ?></div>
            </div>
            <div style="text-align:right;">
                <div class="earnings-item-amount" style="color:var(--green);">₹<?= number_format($row['technician_payout']) ?></div>
                <div style="font-size:11px;color:var(--muted);margin-top:2px;">of ₹<?= number_format($row['total_amount']) ?></div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div style="display:flex;justify-content:center;gap:6px;margin-top:16px;">
        <?php if ($pageNum > 1): ?><a href="?page=<?= $pageNum-1 ?>" style="padding:6px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:12.5px;font-weight:600;color:var(--text);text-decoration:none;">←</a><?php endif; ?>
        <?php for($i=max(1,$pageNum-2);$i<=min($totalPages,$pageNum+2);$i++): ?>
        <a href="?page=<?= $i ?>" style="padding:6px 12px;border:1.5px solid <?= $i===$pageNum?'var(--accent)':'var(--border)' ?>;border-radius:8px;font-size:12.5px;font-weight:700;background:<?= $i===$pageNum?'var(--accent)':'white' ?>;color:<?= $i===$pageNum?'white':'var(--text)' ?>;text-decoration:none;"><?= $i ?></a>
        <?php endfor; ?>
        <?php if ($pageNum < $totalPages): ?><a href="?page=<?= $pageNum+1 ?>" style="padding:6px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:12.5px;font-weight:600;color:var(--text);text-decoration:none;">→</a><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>

</div>

<!-- Bottom Nav -->
<nav class="bottom-nav">
    <a href="/kwiker/technician/dashboard.php"    class="bottom-nav-item"><i class="fa-solid fa-house"></i>Home</a>
    <a href="/kwiker/technician/jobs.php"          class="bottom-nav-item"><i class="fa-solid fa-briefcase"></i>My Jobs</a>
    <a href="/kwiker/technician/earnings.php"      class="bottom-nav-item active"><i class="fa-solid fa-indian-rupee-sign"></i>Earnings</a>
    <a href="/kwiker/technician/notifications.php" class="bottom-nav-item" style="position:relative;"><i class="fa-regular fa-bell"></i><?php if($notifCount>0):?><span style="position:absolute;top:8px;right:18px;width:8px;height:8px;background:var(--red);border-radius:50%;border:2px solid white;"></span><?php endif;?>Alerts</a>
    <a href="/kwiker/technician/profile.php"       class="bottom-nav-item"><i class="fa-regular fa-user"></i>Profile</a>
</nav>

<script>
window.EARN = { labels: <?= json_encode($chartLabels) ?>, data: <?= json_encode($chartData) ?> };
</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
(function(){
    const E = window.EARN;
    const ctx = document.getElementById('earningsChart').getContext('2d');
    const g   = ctx.createLinearGradient(0,0,0,160);
    g.addColorStop(0,'rgba(139,92,246,0.3)');
    g.addColorStop(1,'rgba(139,92,246,0.02)');
    new Chart(ctx,{
        type:'line',
        data:{labels:E.labels,datasets:[{label:'Earnings',data:E.data,borderColor:'#8b5cf6',backgroundColor:g,borderWidth:2.5,fill:true,tension:0.4,pointRadius:3,pointBackgroundColor:'#8b5cf6'}]},
        options:{responsive:true,plugins:{legend:{display:false},tooltip:{callbacks:{label:c=>' ₹'+c.parsed.y.toLocaleString('en-IN')}}},scales:{x:{grid:{display:false},ticks:{maxTicksLimit:7}},y:{beginAtZero:true,grid:{color:'#f1f5f9'},ticks:{callback:v=>'₹'+(v>=1000?(v/1000)+'K':v)}}}}
    });
})();
</script>
</body>
</html>
