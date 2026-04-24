<?php
require_once '../config/auth.php';
requireAdmin();
require_once '../config/db.php';

/* ============================================================
   Helper: safe integer from DB
   ============================================================ */
function qi(PDO $pdo, string $sql, array $params = []): int {
    $s = $pdo->prepare($sql);
    $s->execute($params);
    return (int)($s->fetchColumn() ?: 0);
}

function qf(PDO $pdo, string $sql, array $params = []): float {
    $s = $pdo->prepare($sql);
    $s->execute($params);
    return (float)($s->fetchColumn() ?: 0);
}

$currMonth = date('m');
$currYear  = date('Y');
$prevMonth = date('m', strtotime('-1 month'));
$prevYear  = date('Y', strtotime('-1 month'));

/* ============================================================
   Stats
   ============================================================ */
// "Users" on the dashboard means seekers (customers)
$totalUsers        = qi($pdo, 'SELECT COUNT(*) FROM users WHERE role="seeker"');
$totalUsersPrev    = qi($pdo, 'SELECT COUNT(*) FROM users WHERE role="seeker" AND MONTH(created_at)=? AND YEAR(created_at)=?', [$prevMonth, $prevYear]);
$newUsersThisMonth = qi($pdo, 'SELECT COUNT(*) FROM users WHERE role="seeker" AND MONTH(created_at)=? AND YEAR(created_at)=?', [$currMonth, $currYear]);

$totalBookings     = qi($pdo, 'SELECT COUNT(*) FROM bookings WHERE MONTH(created_at)=? AND YEAR(created_at)=?', [$currMonth, $currYear]);
$totalBookingsPrev = qi($pdo, 'SELECT COUNT(*) FROM bookings WHERE MONTH(created_at)=? AND YEAR(created_at)=?', [$prevMonth, $prevYear]);

$totalRevenue     = qf($pdo, 'SELECT COALESCE(SUM(total_amount),0) FROM earnings WHERE MONTH(created_at)=? AND YEAR(created_at)=?', [$currMonth, $currYear]);
$totalRevenuePrev = qf($pdo, 'SELECT COALESCE(SUM(total_amount),0) FROM earnings WHERE MONTH(created_at)=? AND YEAR(created_at)=?', [$prevMonth, $prevYear]);

$pendingRequests  = qi($pdo, 'SELECT COUNT(*) FROM bookings WHERE status="pending"');
$pendingPrev      = qi($pdo, 'SELECT COUNT(*) FROM bookings WHERE status="pending" AND MONTH(created_at)=? AND YEAR(created_at)=?', [$prevMonth, $prevYear]);

// Active technicians: user must be active AND tech availability not offline
$activeTechs     = qi($pdo, '
    SELECT COUNT(*) FROM technicians t
    JOIN users u ON u.id = t.user_id
    WHERE u.status = "active" AND t.availability != "offline"
');
$activeTechsPrev = qi($pdo, '
    SELECT COUNT(*) FROM technicians t
    JOIN users u ON u.id = t.user_id
    WHERE u.status = "active" AND t.availability != "offline"
      AND MONTH(u.created_at)=? AND YEAR(u.created_at)=?
', [$prevMonth, $prevYear]);

$completedJobs    = qi($pdo, 'SELECT COUNT(*) FROM bookings WHERE status="completed" AND MONTH(created_at)=? AND YEAR(created_at)=?', [$currMonth, $currYear]);
$completedJobsPrev= qi($pdo, 'SELECT COUNT(*) FROM bookings WHERE status="completed" AND MONTH(created_at)=? AND YEAR(created_at)=?', [$prevMonth, $prevYear]);

/* ----  Pct change helper ---- */
function pct($curr, $prev): array {
    if ($prev == 0) return ['pct' => 0, 'dir' => 'up'];
    $p = round((($curr - $prev) / $prev) * 100, 1);
    return ['pct' => abs($p), 'dir' => $p >= 0 ? 'up' : 'down'];
}

$chgUsers    = pct($totalUsers,    $totalUsersPrev   ?: $totalUsers - 1);
$chgBookings = pct($totalBookings, $totalBookingsPrev ?: $totalBookings - 1);
$chgRevenue  = pct($totalRevenue,  $totalRevenuePrev  ?: $totalRevenue - 1);
$chgPending  = pct($pendingRequests, $pendingPrev     ?: $pendingRequests + 1);
$chgTechs    = pct($activeTechs,   $activeTechsPrev  ?: $activeTechs - 1);
$chgJobs     = pct($completedJobs, $completedJobsPrev ?: $completedJobs - 1);

/* ============================================================
   Bookings trend (last 30 days, daily)
   ============================================================ */
$trendRows = $pdo->query("
    SELECT DATE(created_at) AS d, COUNT(*) AS cnt
    FROM bookings
    WHERE created_at >= CURDATE() - INTERVAL 29 DAY
    GROUP BY DATE(created_at)
    ORDER BY d
")->fetchAll();

$trendLabels = [];
$trendData   = [];
foreach ($trendRows as $r) {
    $trendLabels[] = date('d M', strtotime($r['d']));
    $trendData[]   = (int)$r['cnt'];
}

/* ============================================================
   Revenue bar (last 10 days)
   ============================================================ */
$revRows = $pdo->query("
    SELECT DATE(e.created_at) AS d, COALESCE(SUM(e.total_amount),0) AS rev
    FROM earnings e
    WHERE e.created_at >= CURDATE() - INTERVAL 9 DAY
    GROUP BY DATE(e.created_at)
    ORDER BY d
")->fetchAll();

$revLabels = [];
$revData   = [];
foreach ($revRows as $r) {
    $revLabels[] = date('d M', strtotime($r['d']));
    $revData[]   = round((float)$r['rev'], 2);
}

/* ============================================================
   Payment mode
   ============================================================ */
$payRows = $pdo->query("
    SELECT payment_mode, COUNT(*) AS cnt FROM bookings
    WHERE MONTH(created_at)=MONTH(CURDATE()) AND YEAR(created_at)=YEAR(CURDATE())
    GROUP BY payment_mode
")->fetchAll();

$payTotal = array_sum(array_column($payRows, 'cnt')) ?: 1;
$payMap   = ['upi' => 0, 'cash' => 0, 'card' => 0];
foreach ($payRows as $r) { $payMap[$r['payment_mode']] = $r['cnt']; }

$paymentData = [
    round($payMap['upi']  / $payTotal * 100),
    round($payMap['cash'] / $payTotal * 100),
    round($payMap['card'] / $payTotal * 100),
];

/* ============================================================
   Service Category share
   ============================================================ */
$catRows = $pdo->query("
    SELECT sc.name, COUNT(b.id) AS cnt
    FROM bookings b
    JOIN services s    ON b.service_id  = s.id
    JOIN service_categories sc ON s.category_id = sc.id
    GROUP BY sc.id
    ORDER BY cnt DESC
")->fetchAll();

$catTotal  = array_sum(array_column($catRows, 'cnt')) ?: 1;
$catLabels = [];
$catData   = [];
foreach ($catRows as $r) {
    $catLabels[] = $r['name'];
    $catData[]   = round($r['cnt'] / $catTotal * 100);
}

/* ============================================================
   Booking status
   ============================================================ */
$statusRows = $pdo->query("
    SELECT status, COUNT(*) AS cnt FROM bookings
    WHERE MONTH(created_at)=MONTH(CURDATE()) AND YEAR(created_at)=YEAR(CURDATE())
    GROUP BY status
")->fetchAll();

$statusTotal = array_sum(array_column($statusRows, 'cnt')) ?: 1;
$statusMap   = ['completed' => 0, 'pending' => 0, 'in_progress' => 0, 'cancelled' => 0];
foreach ($statusRows as $r) { $statusMap[$r['status']] = $r['cnt']; }

$completionRate = round(($statusMap['completed'] / $statusTotal) * 100);
$statusData = [
    round(($statusMap['completed']   / $statusTotal) * 100),
    round(($statusMap['pending'] + $statusMap['in_progress']) / $statusTotal * 100),
    round(($statusMap['cancelled']   / $statusTotal) * 100),
];

/* ============================================================
   Top Cities
   ============================================================ */
$cityRows = $pdo->query("
    SELECT city, COUNT(*) AS cnt
    FROM bookings
    WHERE MONTH(created_at)=MONTH(CURDATE()) AND YEAR(created_at)=YEAR(CURDATE())
      AND city IS NOT NULL AND city != ''
    GROUP BY city
    ORDER BY cnt DESC
    LIMIT 7
")->fetchAll();

$cityMax = $cityRows[0]['cnt'] ?? 1;

/* ============================================================
   Top Technicians
   ============================================================ */
$topTechs = $pdo->query("
    SELECT u.name, t.rating, t.total_jobs, t.total_earnings, t.city,
           sc.name AS category
    FROM technicians t
    JOIN  users u ON u.id = t.user_id
    LEFT JOIN service_categories sc ON t.category_id = sc.id
    WHERE u.status = 'active'
    ORDER BY t.total_earnings DESC
    LIMIT 5
")->fetchAll();

/* ============================================================
   Recent Bookings
   ============================================================ */
$recentBookings = $pdo->query("
    SELECT b.booking_no, b.status, b.amount, b.payment_mode, b.created_at,
           su.name  AS user_name,
           s.name   AS service_name,
           sc.name  AS category_name,
           tu.name  AS tech_name
    FROM   bookings b
    JOIN   seeks    sk  ON b.seeker_id     = sk.id
    JOIN   users    su  ON sk.user_id      = su.id
    JOIN   services s   ON b.service_id   = s.id
    JOIN   service_categories sc ON s.category_id = sc.id
    LEFT JOIN technicians t  ON b.technician_id = t.id
    LEFT JOIN users       tu ON t.user_id        = tu.id
    ORDER  BY b.created_at DESC
    LIMIT  10
")->fetchAll();

/* ============================================================
   User overview (daily new users last 30 days)
   ============================================================ */
$userRows = $pdo->query("
    SELECT DATE(created_at) AS d, COUNT(*) AS cnt
    FROM   users
    WHERE  role = 'seeker'
      AND  created_at >= CURDATE() - INTERVAL 29 DAY
    GROUP  BY DATE(created_at)
    ORDER  BY d
")->fetchAll();

$userLabels = [];
$userData   = [];
foreach ($userRows as $r) {
    $userLabels[] = date('d M', strtotime($r['d']));
    $userData[]   = (int)$r['cnt'];
}

$activeUsers = qi($pdo, 'SELECT COUNT(*) FROM users WHERE role="seeker" AND status="active"');
$avgPerDay   = $totalUsers > 0 ? round($newUsersThisMonth / max(1, date('d'))) : 0;

/* ============================================================
   Earnings Overview
   ============================================================ */
$earnRows = $pdo->query("
    SELECT DATE(created_at) AS d,
           COALESCE(SUM(total_amount),0)      AS total,
           COALESCE(SUM(platform_fee),0)      AS fee,
           COALESCE(SUM(technician_payout),0) AS payout
    FROM earnings
    WHERE created_at >= CURDATE() - INTERVAL 29 DAY
    GROUP BY DATE(created_at)
    ORDER BY d
")->fetchAll();

$earnLabels = [];
$earnData   = [];
foreach ($earnRows as $r) {
    $earnLabels[] = date('d M', strtotime($r['d']));
    $earnData[]   = round((float)$r['total'], 2);
}

$platformFee      = qf($pdo, 'SELECT COALESCE(SUM(platform_fee),0)      FROM earnings WHERE MONTH(created_at)=? AND YEAR(created_at)=?', [$currMonth, $currYear]);
$technicianPayout = qf($pdo, 'SELECT COALESCE(SUM(technician_payout),0) FROM earnings WHERE MONTH(created_at)=? AND YEAR(created_at)=?', [$currMonth, $currYear]);
$avgOrderValue    = $totalBookings > 0 ? round($totalRevenue / $totalBookings, 0) : 0;

/* ============================================================
   Format helpers
   ============================================================ */
function fmtInr(float $v): string {
    return '₹' . number_format($v, 0, '.', ',');
}

function fmtNum(int $v): string {
    return number_format($v);
}

function statusBadge(string $status): string {
    $map = [
        'completed'   => ['badge-completed',   'Completed'],
        'pending'     => ['badge-pending',      'Pending'],
        'in_progress' => ['badge-in_progress',  'In Progress'],
        'cancelled'   => ['badge-cancelled',    'Cancelled'],
    ];
    [$cls, $label] = $map[$status] ?? ['badge-pending', ucfirst($status)];
    return "<span class=\"badge $cls\">$label</span>";
}

function timeAgo(string $datetime): string {
    $diff = time() - strtotime($datetime);
    if ($diff < 60)     return 'Just now';
    if ($diff < 3600)   return round($diff/60)   . 'm ago';
    if ($diff < 86400)  return round($diff/3600)  . 'h ago';
    return date('d M', strtotime($datetime));
}

function initials(string $name): string {
    $parts = explode(' ', trim($name));
    $i = strtoupper(substr($parts[0], 0, 1));
    if (isset($parts[1])) $i .= strtoupper(substr($parts[1], 0, 1));
    return $i;
}

$currentPage  = 'dashboard';
$pageTitle    = 'Dashboard';
$pageSubtitle = date('l, d F Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard – Kwiker Admin</title>
    <link rel="stylesheet" href="/kwiker/assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

<div class="app-wrapper">

    <?php require_once '../includes/admin-sidebar.php'; ?>

    <!-- ======================================================
         Main
         ====================================================== -->
    <div class="main-wrapper">

        <?php require_once '../includes/admin-header.php'; ?>

        <!-- Page Content -->
        <main class="page-content">

            <!-- Page Header -->
            <div class="page-header">
                <div class="page-header-left">
                    <h1>Hello, <?= htmlspecialchars($_SESSION['auth_name'] ?? 'Admin') ?> &#128075;</h1>
                    <p>Here's what's happening today — <?= date('l, d F Y') ?></p>
                </div>
                <div class="date-filter">
                    <i class="fa-regular fa-calendar"></i>
                    This Month (<?= date('M Y') ?>)
                </div>
            </div>

            <!-- ================================================
                 Stats Cards
                 ================================================ -->
            <div class="stats-grid">

                <div class="stat-card">
                    <div class="stat-icon blue"><i class="fa-solid fa-users"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">Total Users</div>
                        <div class="stat-value"><?= fmtNum($totalUsers) ?></div>
                        <div class="stat-change <?= $chgUsers['dir'] ?>">
                            <i class="fa-solid fa-arrow-<?= $chgUsers['dir'] ?>"></i>
                            <?= $chgUsers['pct'] ?>% from last month
                        </div>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon green"><i class="fa-solid fa-calendar-check"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">Total Bookings</div>
                        <div class="stat-value"><?= fmtNum($totalBookings) ?></div>
                        <div class="stat-change <?= $chgBookings['dir'] ?>">
                            <i class="fa-solid fa-arrow-<?= $chgBookings['dir'] ?>"></i>
                            <?= $chgBookings['pct'] ?>% from last month
                        </div>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon orange"><i class="fa-solid fa-indian-rupee-sign"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">Revenue</div>
                        <div class="stat-value"><?= fmtInr($totalRevenue) ?></div>
                        <div class="stat-change <?= $chgRevenue['dir'] ?>">
                            <i class="fa-solid fa-arrow-<?= $chgRevenue['dir'] ?>"></i>
                            <?= $chgRevenue['pct'] ?>% from last month
                        </div>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon red"><i class="fa-solid fa-clipboard-list"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">Pending Requests</div>
                        <div class="stat-value"><?= fmtNum($pendingRequests) ?></div>
                        <div class="stat-change <?= $chgPending['dir'] ?>">
                            <i class="fa-solid fa-arrow-<?= $chgPending['dir'] ?>"></i>
                            <?= $chgPending['pct'] ?>% from last month
                        </div>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon purple"><i class="fa-solid fa-user-gear"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">Active Technicians</div>
                        <div class="stat-value"><?= fmtNum($activeTechs) ?></div>
                        <div class="stat-change <?= $chgTechs['dir'] ?>">
                            <i class="fa-solid fa-arrow-<?= $chgTechs['dir'] ?>"></i>
                            <?= $chgTechs['pct'] ?>% from last month
                        </div>
                    </div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon cyan"><i class="fa-solid fa-circle-check"></i></div>
                    <div class="stat-info">
                        <div class="stat-label">Completed Jobs</div>
                        <div class="stat-value"><?= fmtNum($completedJobs) ?></div>
                        <div class="stat-change <?= $chgJobs['dir'] ?>">
                            <i class="fa-solid fa-arrow-<?= $chgJobs['dir'] ?>"></i>
                            <?= $chgJobs['pct'] ?>% from last month
                        </div>
                    </div>
                </div>

            </div><!-- /stats-grid -->

            <!-- ================================================
                 Bookings Trend (full width)
                 ================================================ -->
            <div class="section-row" style="margin-bottom:20px;">
                <div class="card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">Bookings Overview</div>
                            <div class="card-subtitle">Daily booking count – last 30 days</div>
                        </div>
                        <select class="period-select"><option>This Month</option><option>Last Month</option></select>
                    </div>
                    <div class="chart-container">
                        <canvas id="bookingsTrendChart"></canvas>
                    </div>
                    <div class="stats-summary">
                        <div class="summary-item">
                            <div class="summary-label">Total Bookings</div>
                            <div class="summary-value"><?= fmtNum($totalBookings) ?></div>
                            <div class="summary-change up"><i class="fa-solid fa-arrow-up"></i> <?= $chgBookings['pct'] ?>% from last month</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">Completion Rate</div>
                            <div class="summary-value"><?= $completionRate ?>%</div>
                            <div class="summary-change up"><i class="fa-solid fa-arrow-up"></i> Strong performance</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">Average per Day</div>
                            <div class="summary-value"><?= round($totalBookings / max(1, date('d'))) ?></div>
                            <div class="summary-change up"><i class="fa-solid fa-arrow-up"></i> This month</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ================================================
                 Revenue + Payment Mode
                 ================================================ -->
            <div class="section-row col-7-5">

                <div class="card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">Revenue Overview</div>
                            <div class="card-subtitle">Daily earnings – last 10 days</div>
                        </div>
                        <select class="period-select"><option>This Month</option><option>Last Month</option></select>
                    </div>
                    <div class="chart-container">
                        <canvas id="revenueChart"></canvas>
                    </div>
                    <div class="stats-summary">
                        <div class="summary-item">
                            <div class="summary-label">Total Revenue</div>
                            <div class="summary-value"><?= fmtInr($totalRevenue) ?></div>
                            <div class="summary-change up"><i class="fa-solid fa-arrow-up"></i> <?= $chgRevenue['pct'] ?>% from last month</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">Avg Order Value</div>
                            <div class="summary-value"><?= fmtInr($avgOrderValue) ?></div>
                            <div class="summary-change up"><i class="fa-solid fa-arrow-up"></i> This month</div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">Revenue by Payment Mode</div>
                            <div class="card-subtitle">Distribution this month</div>
                        </div>
                    </div>
                    <div class="chart-container" style="display:flex;justify-content:center;">
                        <canvas id="paymentModeChart" style="max-width:200px;max-height:200px;"></canvas>
                    </div>
                    <div class="donut-legend">
                        <div class="legend-item">
                            <div class="legend-dot" style="background:#2563eb"></div>
                            <span class="legend-name">UPI</span>
                            <span class="legend-pct"><?= $paymentData[0] ?>%</span>
                        </div>
                        <div class="legend-item">
                            <div class="legend-dot" style="background:#22c55e"></div>
                            <span class="legend-name">Cash</span>
                            <span class="legend-pct"><?= $paymentData[1] ?>%</span>
                        </div>
                        <div class="legend-item">
                            <div class="legend-dot" style="background:#f97316"></div>
                            <span class="legend-name">Card</span>
                            <span class="legend-pct"><?= $paymentData[2] ?>%</span>
                        </div>
                    </div>
                </div>

            </div><!-- /Revenue + Payment -->

            <!-- ================================================
                 Service Category Share + Booking Status
                 ================================================ -->
            <div class="section-row col-2">

                <div class="card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">Service Category Share</div>
                            <div class="card-subtitle">Bookings by category – all time</div>
                        </div>
                        <select class="period-select"><option>This Month</option></select>
                    </div>
                    <div class="chart-container" style="display:flex;justify-content:center;">
                        <canvas id="categoryChart" style="max-width:200px;max-height:200px;"></canvas>
                    </div>
                    <div class="donut-legend" style="margin-top:16px;">
                        <?php
                        $catColors = ['#2563eb','#22c55e','#f97316','#8b5cf6','#06b6d4','#ef4444'];
                        foreach ($catLabels as $i => $label):
                        ?>
                        <div class="legend-item">
                            <div class="legend-dot" style="background:<?= $catColors[$i % 6] ?>"></div>
                            <span class="legend-name"><?= htmlspecialchars($label) ?></span>
                            <span class="legend-pct"><?= $catData[$i] ?? 0 ?>%</span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="stats-summary" style="margin-top:14px;">
                        <div class="summary-item">
                            <div class="summary-label">Total Services</div>
                            <div class="summary-value"><?= fmtNum(array_sum(array_column($catRows, 'cnt'))) ?></div>
                            <div class="summary-change up"><i class="fa-solid fa-arrow-up"></i> <?= $chgBookings['pct'] ?>% from last month</div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">Booking Status</div>
                            <div class="card-subtitle">Distribution this month</div>
                        </div>
                        <select class="period-select"><option>This Month</option></select>
                    </div>
                    <div class="chart-container" style="display:flex;justify-content:center;">
                        <canvas id="statusChart" style="max-width:200px;max-height:200px;"></canvas>
                    </div>
                    <div class="donut-legend" style="margin-top:16px;">
                        <div class="legend-item">
                            <div class="legend-dot" style="background:#22c55e"></div>
                            <span class="legend-name">Completed</span>
                            <span class="legend-pct"><?= $statusData[0] ?>%</span>
                        </div>
                        <div class="legend-item">
                            <div class="legend-dot" style="background:#f97316"></div>
                            <span class="legend-name">Pending / In Progress</span>
                            <span class="legend-pct"><?= $statusData[1] ?>%</span>
                        </div>
                        <div class="legend-item">
                            <div class="legend-dot" style="background:#ef4444"></div>
                            <span class="legend-name">Cancelled</span>
                            <span class="legend-pct"><?= $statusData[2] ?>%</span>
                        </div>
                    </div>
                    <div class="stats-summary" style="margin-top:14px;">
                        <div class="summary-item">
                            <div class="summary-label">Total Bookings</div>
                            <div class="summary-value"><?= fmtNum($totalBookings) ?></div>
                            <div class="summary-change up"><i class="fa-solid fa-arrow-up"></i> <?= $chgBookings['pct'] ?>%</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">Completion Rate</div>
                            <div class="summary-value"><?= $completionRate ?>%</div>
                            <div class="summary-change up"><i class="fa-solid fa-arrow-up"></i> vs. last month</div>
                        </div>
                    </div>
                </div>

            </div><!-- /Category + Status -->

            <!-- ================================================
                 Top Cities + Top Technicians
                 ================================================ -->
            <div class="section-row col-2">

                <!-- Top Cities -->
                <div class="card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">Top Cities by Bookings</div>
                            <div class="card-subtitle">Highest booking volume this month</div>
                        </div>
                        <select class="period-select"><option>This Month</option></select>
                    </div>
                    <div class="city-list">
                        <?php foreach ($cityRows as $city):
                            $pct = $cityMax > 0 ? round($city['cnt'] / $cityMax * 100) : 0;
                        ?>
                        <div class="city-item">
                            <span class="city-name"><?= htmlspecialchars($city['city']) ?></span>
                            <div class="city-bar-wrap">
                                <div class="city-bar" data-width="<?= $pct ?>" style="width:0%"></div>
                            </div>
                            <span class="city-count"><?= number_format($city['cnt']) ?></span>
                        </div>
                        <?php endforeach; ?>
                        <?php if (empty($cityRows)): ?>
                            <p style="color:#94a3b8;font-size:13px;text-align:center;padding:20px 0;">No data for this period.</p>
                        <?php endif; ?>
                    </div>
                    <div class="stats-summary">
                        <div class="summary-item">
                            <div class="summary-label">Bookings This Month</div>
                            <div class="summary-value"><?= fmtNum(array_sum(array_column($cityRows, 'cnt'))) ?></div>
                            <div class="summary-change up"><i class="fa-solid fa-arrow-up"></i> Growing</div>
                        </div>
                    </div>
                </div>

                <!-- Top Technicians -->
                <div class="card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">Top Technicians</div>
                            <div class="card-subtitle">By total earnings</div>
                        </div>
                        <select class="period-select"><option>This Month</option><option>All Time</option></select>
                    </div>
                    <div class="tech-list">
                        <?php foreach ($topTechs as $i => $tech): ?>
                        <div class="tech-item">
                            <span class="tech-rank"><?= $i + 1 ?></span>
                            <div class="tech-avatar"><?= initials($tech['name']) ?></div>
                            <div class="tech-info">
                                <div class="tech-name"><?= htmlspecialchars($tech['name']) ?></div>
                                <div class="tech-meta"><?= htmlspecialchars($tech['category'] ?? 'General') ?> &bull; <?= (int)$tech['total_jobs'] ?> Jobs</div>
                            </div>
                            <div class="tech-stats">
                                <div class="tech-earnings"><?= fmtInr($tech['total_earnings']) ?></div>
                                <div class="tech-rating">
                                    <i class="fa-solid fa-star"></i>
                                    <span><?= number_format($tech['rating'], 1) ?></span>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                        <?php if (empty($topTechs)): ?>
                            <p style="color:#94a3b8;font-size:13px;text-align:center;padding:20px 0;">No technicians found.</p>
                        <?php endif; ?>
                    </div>
                    <a href="#" class="view-all-link">
                        View All Technicians <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>

            </div><!-- /Cities + Techs -->

            <!-- ================================================
                 Recent Bookings
                 ================================================ -->
            <div class="section-row" style="margin-bottom:20px;">
                <div class="card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">Recent Bookings</div>
                            <div class="card-subtitle">Latest service requests</div>
                        </div>
                        <a href="#" class="view-all-link" style="margin:0;padding:5px 12px;background:#f0f4ff;border-radius:8px;">
                            View All <i class="fa-solid fa-arrow-right" style="font-size:11px;"></i>
                        </a>
                    </div>
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th>Booking #</th>
                                    <th>Customer</th>
                                    <th>Service</th>
                                    <th>Technician</th>
                                    <th>Amount</th>
                                    <th>Payment</th>
                                    <th>Status</th>
                                    <th>Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentBookings as $b): ?>
                                <tr>
                                    <td><span class="booking-no">#<?= htmlspecialchars($b['booking_no']) ?></span></td>
                                    <td>
                                        <div class="booking-user"><?= htmlspecialchars($b['user_name']) ?></div>
                                    </td>
                                    <td>
                                        <div><?= htmlspecialchars($b['service_name']) ?></div>
                                        <div class="booking-service"><?= htmlspecialchars($b['category_name']) ?></div>
                                    </td>
                                    <td style="font-size:12.5px;color:#475569;">
                                        <?= $b['tech_name'] ? htmlspecialchars($b['tech_name']) : '<span style="color:#94a3b8">Unassigned</span>' ?>
                                    </td>
                                    <td class="booking-amount"><?= fmtInr($b['amount']) ?></td>
                                    <td><span style="text-transform:uppercase;font-size:11.5px;font-weight:600;color:#475569;"><?= htmlspecialchars($b['payment_mode']) ?></span></td>
                                    <td><?= statusBadge($b['status']) ?></td>
                                    <td class="booking-time"><?= timeAgo($b['created_at']) ?></td>
                                </tr>
                                <?php endforeach; ?>
                                <?php if (empty($recentBookings)): ?>
                                <tr><td colspan="8" style="text-align:center;padding:24px;color:#94a3b8;">No bookings yet.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ================================================
                 User Overview + Earnings Overview
                 ================================================ -->
            <div class="section-row col-2">

                <!-- User Overview -->
                <div class="card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">User Overview</div>
                            <div class="card-subtitle">New registrations – last 30 days</div>
                        </div>
                        <select class="period-select"><option>This Month</option></select>
                    </div>
                    <div class="stats-summary" style="margin-bottom:14px;padding-bottom:14px;border-bottom:1px solid #f1f5f9;margin-top:0;padding-top:0;">
                        <div class="summary-item">
                            <div class="summary-label">Total Users</div>
                            <div class="summary-value"><?= fmtNum($totalUsers) ?></div>
                            <div class="summary-change up"><i class="fa-solid fa-arrow-up"></i> <?= $chgUsers['pct'] ?>% from last month</div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">New Users</div>
                            <div class="summary-value"><?= fmtNum($newUsersThisMonth) ?></div>
                        </div>
                        <div class="summary-item">
                            <div class="summary-label">Active Users</div>
                            <div class="summary-value"><?= fmtNum($activeUsers) ?></div>
                        </div>
                    </div>
                    <div class="chart-container">
                        <canvas id="userChart"></canvas>
                    </div>
                    <div class="stats-summary">
                        <div class="summary-item">
                            <div class="summary-label">Avg per Day</div>
                            <div class="summary-value"><?= $avgPerDay ?></div>
                            <div class="summary-change up"><i class="fa-solid fa-arrow-up"></i> Growing</div>
                        </div>
                    </div>
                </div>

                <!-- Earnings Overview -->
                <div class="card">
                    <div class="card-header">
                        <div>
                            <div class="card-title">Earnings Overview</div>
                            <div class="card-subtitle">Platform earnings – last 30 days</div>
                        </div>
                        <select class="period-select"><option>This Month</option></select>
                    </div>
                    <div class="stats-summary" style="margin-bottom:14px;padding-bottom:14px;border-bottom:1px solid #f1f5f9;margin-top:0;padding-top:0;">
                        <div class="summary-item">
                            <div class="summary-label">Total Earnings</div>
                            <div class="summary-value"><?= fmtInr($totalRevenue) ?></div>
                            <div class="summary-change up"><i class="fa-solid fa-arrow-up"></i> <?= $chgRevenue['pct'] ?>% from last month</div>
                        </div>
                    </div>
                    <div class="chart-container">
                        <canvas id="earningsChart"></canvas>
                    </div>
                    <div class="earnings-row">
                        <div class="earnings-item">
                            <div class="earnings-label">Platform Fee</div>
                            <div class="earnings-value"><?= fmtInr($platformFee) ?></div>
                            <div class="earnings-change up"><i class="fa-solid fa-arrow-up"></i> 14.8%</div>
                        </div>
                        <div class="earnings-item">
                            <div class="earnings-label">Technician Payout</div>
                            <div class="earnings-value"><?= fmtInr($technicianPayout) ?></div>
                            <div class="earnings-change up"><i class="fa-solid fa-arrow-up"></i> 19.3%</div>
                        </div>
                    </div>
                </div>

            </div><!-- /User + Earnings -->

        </main><!-- /page-content -->
    </div><!-- /main-wrapper -->
</div><!-- /app-wrapper -->

<!-- ============================================================
     Pass PHP data to JavaScript
     ============================================================ -->
<script>
window.KWIKER_DATA = {
    trendLabels: <?= json_encode($trendLabels) ?>,
    trendData:   <?= json_encode($trendData)   ?>,
    revLabels:   <?= json_encode($revLabels)   ?>,
    revData:     <?= json_encode($revData)     ?>,
    paymentData: <?= json_encode($paymentData) ?>,
    catLabels:   <?= json_encode($catLabels)   ?>,
    catData:     <?= json_encode($catData)     ?>,
    statusData:  <?= json_encode($statusData)  ?>,
    userLabels:  <?= json_encode($userLabels)  ?>,
    userData:    <?= json_encode($userData)    ?>,
    earnLabels:  <?= json_encode($earnLabels)  ?>,
    earnData:    <?= json_encode($earnData)    ?>,
};
</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script src="/kwiker/assets/js/dashboard.js"></script>

</body>
</html>
