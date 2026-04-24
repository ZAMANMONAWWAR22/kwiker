<?php
require_once '../config/auth.php';
requireAdmin();
require_once '../config/db.php';

$fFrom = $_GET['date_from'] ?? date('Y-m-01');
$fTo   = $_GET['date_to']   ?? date('Y-m-d');

/* ── Summary stats ─────────────────────────────────────────── */
$bkgs  = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE DATE(created_at) BETWEEN ? AND ?'); $bkgs->execute([$fFrom,$fTo]); $bkgs=(int)$bkgs->fetchColumn();
$rev   = $pdo->prepare('SELECT COALESCE(SUM(total_amount),0) FROM earnings WHERE DATE(created_at) BETWEEN ? AND ?'); $rev->execute([$fFrom,$fTo]); $rev=(float)$rev->fetchColumn();
$comp  = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE status="completed" AND DATE(created_at) BETWEEN ? AND ?'); $comp->execute([$fFrom,$fTo]); $comp=(int)$comp->fetchColumn();
$newU  = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role="seeker" AND DATE(created_at) BETWEEN ? AND ?'); $newU->execute([$fFrom,$fTo]); $newU=(int)$newU->fetchColumn();
$compRate = $bkgs > 0 ? round($comp/$bkgs*100) : 0;
$avgOV = $comp > 0 ? round($rev/$comp) : 0;

/* ── Bookings by status ─────────────────────────────────────── */
$statusRows = $pdo->prepare('SELECT status, COUNT(*) AS cnt FROM bookings WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY status'); $statusRows->execute([$fFrom,$fTo]); $statusRows=$statusRows->fetchAll();

/* ── Revenue trend (weekly buckets) ─────────────────────────── */
$trendRows = $pdo->prepare("SELECT DATE_FORMAT(e.created_at,'%d %b') AS wk, SUM(e.total_amount) AS rev FROM earnings e WHERE DATE(e.created_at) BETWEEN ? AND ? GROUP BY DATE(e.created_at) ORDER BY e.created_at LIMIT 30"); $trendRows->execute([$fFrom,$fTo]); $trendRows=$trendRows->fetchAll();
$trendLabels = array_column($trendRows,'wk');
$trendData   = array_map(fn($r)=>(float)$r['rev'], $trendRows);

/* ── Top technicians ────────────────────────────────────────── */
$topTechs = $pdo->prepare("
    SELECT u.name, t.rating, t.total_jobs,
           COUNT(b.id) AS period_jobs,
           COALESCE(SUM(e.total_amount),0) AS period_rev
    FROM technicians t
    JOIN users u ON t.user_id=u.id
    LEFT JOIN bookings b ON b.technician_id=t.id AND DATE(b.created_at) BETWEEN ? AND ? AND b.status='completed'
    LEFT JOIN earnings e ON e.booking_id=b.id
    GROUP BY t.id
    ORDER BY period_rev DESC LIMIT 10
"); $topTechs->execute([$fFrom,$fTo]); $topTechs=$topTechs->fetchAll();

/* ── Bookings by city ───────────────────────────────────────── */
$cityRows = $pdo->prepare('SELECT city, COUNT(*) AS cnt FROM bookings WHERE DATE(created_at) BETWEEN ? AND ? AND city IS NOT NULL GROUP BY city ORDER BY cnt DESC LIMIT 7'); $cityRows->execute([$fFrom,$fTo]); $cityRows=$cityRows->fetchAll();
$cityMax = $cityRows[0]['cnt'] ?? 1;

/* ── Service category breakdown ─────────────────────────────── */
$catRows = $pdo->prepare("SELECT sc.name, COUNT(b.id) AS cnt FROM bookings b JOIN services s ON b.service_id=s.id JOIN service_categories sc ON s.category_id=sc.id WHERE DATE(b.created_at) BETWEEN ? AND ? GROUP BY sc.id ORDER BY cnt DESC"); $catRows->execute([$fFrom,$fTo]); $catRows=$catRows->fetchAll();
$catTotal = array_sum(array_column($catRows,'cnt')) ?: 1;
$catLabels = array_column($catRows,'name');
$catData   = array_map(fn($r)=>round($r['cnt']/$catTotal*100), $catRows);

$currentPage='reports'; $pageTitle='Reports'; $pageSubtitle='Analytics for '.date('d M', strtotime($fFrom)).' – '.date('d M Y', strtotime($fTo));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports – Kwiker Admin</title>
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

    <div class="page-header">
        <div class="page-header-left"><h1>Reports</h1><p>Business analytics snapshot</p></div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
            <form method="GET" style="display:flex;gap:8px;">
                <input type="date" name="date_from" class="filter-input" style="width:auto;" value="<?= htmlspecialchars($fFrom) ?>">
                <input type="date" name="date_to"   class="filter-input" style="width:auto;" value="<?= htmlspecialchars($fTo) ?>">
                <button type="submit" class="btn-primary-sm"><i class="fa-solid fa-filter"></i> Apply</button>
            </form>
            <button class="btn-outline-sm" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
        </div>
    </div>

    <!-- Key Metrics -->
    <div class="stats-grid" style="margin-bottom:20px;">
        <div class="stat-card"><div class="stat-icon green"><i class="fa-solid fa-calendar-check"></i></div>
            <div class="stat-info"><div class="stat-label">Total Bookings</div><div class="stat-value"><?= number_format($bkgs) ?></div><div class="stat-change up"><?= $compRate ?>% completion rate</div></div></div>
        <div class="stat-card"><div class="stat-icon orange"><i class="fa-solid fa-indian-rupee-sign"></i></div>
            <div class="stat-info"><div class="stat-label">Total Revenue</div><div class="stat-value">₹<?= number_format($rev) ?></div><div class="stat-change up">Avg ₹<?= number_format($avgOV) ?>/order</div></div></div>
        <div class="stat-card"><div class="stat-icon blue"><i class="fa-solid fa-circle-check"></i></div>
            <div class="stat-info"><div class="stat-label">Completed Jobs</div><div class="stat-value"><?= number_format($comp) ?></div><div class="stat-change up"><?= $compRate ?>% of bookings</div></div></div>
        <div class="stat-card"><div class="stat-icon purple"><i class="fa-solid fa-user-plus"></i></div>
            <div class="stat-info"><div class="stat-label">New Users</div><div class="stat-value"><?= number_format($newU) ?></div><div class="stat-change up">Joined in period</div></div></div>
    </div>

    <!-- Revenue Trend -->
    <div class="card" style="margin-bottom:20px;">
        <div class="card-header"><div class="card-title">Revenue Trend</div></div>
        <div class="chart-container"><canvas id="trendChart"></canvas></div>
    </div>

    <!-- Service Distribution + City Breakdown -->
    <div class="section-row col-2" style="margin-bottom:20px;">

        <div class="card">
            <div class="card-header"><div class="card-title">Service Category Breakdown</div></div>
            <div class="chart-container" style="display:flex;justify-content:center;">
                <canvas id="catChart" style="max-width:200px;max-height:200px;"></canvas>
            </div>
            <div class="donut-legend" style="margin-top:14px;">
                <?php $catColors=['#2563eb','#22c55e','#f97316','#8b5cf6','#06b6d4','#ef4444'];
                foreach ($catLabels as $i=>$lbl): ?>
                <div class="legend-item">
                    <div class="legend-dot" style="background:<?= $catColors[$i%6] ?>"></div>
                    <span class="legend-name"><?= htmlspecialchars($lbl) ?></span>
                    <span class="legend-pct"><?= $catData[$i] ?? 0 ?>%</span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><div class="card-title">Top Cities</div></div>
            <div class="city-list">
                <?php foreach ($cityRows as $city): $pct=$cityMax>0?round($city['cnt']/$cityMax*100):0; ?>
                <div class="city-item">
                    <span class="city-name"><?= htmlspecialchars($city['city']) ?></span>
                    <div class="city-bar-wrap"><div class="city-bar" data-width="<?= $pct ?>" style="width:0%"></div></div>
                    <span class="city-count"><?= number_format($city['cnt']) ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- Top Technicians -->
    <div class="card" style="margin-bottom:20px;">
        <div class="card-header"><div class="card-title">Top Technicians — Selected Period</div><span class="card-badge">Top 10</span></div>
        <div class="table-responsive">
            <table>
                <thead><tr><th>#</th><th>Technician</th><th>Rating</th><th>Jobs (Period)</th><th>Revenue (Period)</th><th>Total Jobs</th></tr></thead>
                <tbody>
                <?php foreach ($topTechs as $i=>$t): ?>
                <tr>
                    <td style="font-weight:700;color:var(--muted);"><?= $i+1 ?></td>
                    <td><div style="font-weight:600;font-size:13px;"><?= htmlspecialchars($t['name']) ?></div></td>
                    <td>
                        <div style="display:flex;gap:2px;"><?php for($s=1;$s<=5;$s++): ?><i class="fa-solid fa-star" style="font-size:11px;color:<?= $s<=$t['rating']?'var(--yellow)':'#e2e8f0' ?>;"></i><?php endfor; ?></div>
                    </td>
                    <td style="font-weight:700;"><?= number_format($t['period_jobs']) ?></td>
                    <td style="font-weight:700;color:var(--green);">₹<?= number_format($t['period_rev']) ?></td>
                    <td style="color:var(--muted);"><?= number_format($t['total_jobs']) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($topTechs)): ?><tr><td colspan="6"><div class="empty-state"><i class="fa-solid fa-chart-bar"></i><p>No data for this period.</p></div></td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Booking Status Summary -->
    <div class="card">
        <div class="card-header"><div class="card-title">Booking Status Summary</div></div>
        <div style="display:flex;gap:16px;flex-wrap:wrap;">
            <?php
            $statusConfig = ['completed'=>['green','Completed'],'pending'=>['orange','Pending'],'in_progress'=>['blue','In Progress'],'cancelled'=>['red','Cancelled']];
            $statusMap = [];
            foreach ($statusRows as $sr) $statusMap[$sr['status']] = $sr['cnt'];
            foreach ($statusConfig as $key=>[$color,$label]):
                $cnt = $statusMap[$key] ?? 0;
                $pct = $bkgs > 0 ? round($cnt/$bkgs*100) : 0;
            ?>
            <div class="mini-stat <?= $color ?>" style="flex:1;min-width:140px;">
                <div class="mini-stat-value"><?= number_format($cnt) ?></div>
                <div class="mini-stat-label"><?= $label ?> (<?= $pct ?>%)</div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

</main></div></div>
<script>
window.RPT = { tl:<?= json_encode($trendLabels) ?>, td:<?= json_encode($trendData) ?>, cl:<?= json_encode($catLabels) ?>, cd:<?= json_encode($catData) ?> };
</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const R = window.RPT;
new Chart(document.getElementById('trendChart'), {
    type:'line', data:{ labels:R.tl, datasets:[{ label:'Revenue', data:R.td, borderColor:'#2563eb', backgroundColor:'rgba(37,99,235,0.08)', borderWidth:2.5, fill:true, tension:0.4, pointRadius:3 }] },
    options:{ responsive:true, plugins:{ legend:{display:false}, tooltip:{callbacks:{label:c=>' ₹'+c.parsed.y.toLocaleString('en-IN')}} }, scales:{ x:{grid:{display:false}}, y:{beginAtZero:true,grid:{color:'#f1f5f9'},ticks:{callback:v=>'₹'+(v>=1000?(v/1000)+'K':v)}} } }
});
new Chart(document.getElementById('catChart'), {
    type:'doughnut', data:{ labels:R.cl, datasets:[{ data:R.cd, backgroundColor:['#2563eb','#22c55e','#f97316','#8b5cf6','#06b6d4','#ef4444'], borderWidth:3, borderColor:'#fff', hoverOffset:6 }] },
    options:{ responsive:true, cutout:'72%', plugins:{ legend:{display:false} } }
});
window.addEventListener('load',()=>{ document.querySelectorAll('.city-bar').forEach(b=>{ b.style.width=b.dataset.width+'%'; }); });
document.getElementById('hamburger')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.add('open');document.getElementById('sidebarOverlay').classList.add('active');document.body.style.overflow='hidden';});
document.getElementById('sidebarOverlay')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.remove('open');document.getElementById('sidebarOverlay').classList.remove('active');document.body.style.overflow='';});
</script>
</body></html>
