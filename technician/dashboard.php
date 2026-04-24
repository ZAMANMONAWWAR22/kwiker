<?php
require_once '../config/auth.php';
requireTechnician();
require_once '../config/db.php';

$techId = (int)($_SESSION['profile_id'] ?? 0);
$userId = (int)($_SESSION['auth_id']    ?? 0);

/* ── Technician profile ─────────────────────────────────────── */
$pStmt = $pdo->prepare("
    SELECT t.*, u.name, u.phone, u.email, u.status AS user_status,
           sc.name AS category_name
    FROM   technicians t
    JOIN   users u  ON t.user_id = u.id
    LEFT JOIN service_categories sc ON t.category_id = sc.id
    WHERE  t.id = ?
");
$pStmt->execute([$techId]);
$tech = $pStmt->fetch();
if (!$tech) { header('Location: /kwiker/login.php'); exit; }

$firstName = explode(' ', trim($tech['name']))[0];

/* ── Today's stats ──────────────────────────────────────────── */
$q = fn(string $sql, array $p=[]) => (int)$pdo->prepare($sql)->execute($p) ? (function($s,$p){$s->execute($p);return (int)$s->fetchColumn();})(($st=$pdo->prepare($sql)),$p) : 0;

// cleaner helper
function techStat(PDO $pdo, string $sql, array $params): int {
    $s = $pdo->prepare($sql);
    $s->execute($params);
    return (int)$s->fetchColumn();
}

function techFloat(PDO $pdo, string $sql, array $params): float {
    $s = $pdo->prepare($sql);
    $s->execute($params);
    return (float)$s->fetchColumn();
}

$newJobs       = techStat($pdo,  "SELECT COUNT(*) FROM bookings WHERE technician_id=? AND status='pending'",      [$techId]);
$inProgressJobs= techStat($pdo,  "SELECT COUNT(*) FROM bookings WHERE technician_id=? AND status='in_progress'",  [$techId]);
$completedToday= techStat($pdo,  "SELECT COUNT(*) FROM bookings WHERE technician_id=? AND status='completed' AND DATE(completed_at)=CURDATE()", [$techId]);
$totalToday    = $newJobs + $inProgressJobs + $completedToday;

/* ── Earnings ───────────────────────────────────────────────── */
$todayEarnings = techFloat($pdo,
    "SELECT COALESCE(SUM(e.technician_payout),0) FROM earnings e JOIN bookings b ON e.booking_id=b.id WHERE b.technician_id=? AND DATE(e.created_at)=CURDATE()",
    [$techId]);
$monthEarnings = techFloat($pdo,
    "SELECT COALESCE(SUM(e.technician_payout),0) FROM earnings e JOIN bookings b ON e.booking_id=b.id WHERE b.technician_id=? AND MONTH(e.created_at)=MONTH(CURDATE()) AND YEAR(e.created_at)=YEAR(CURDATE())",
    [$techId]);

/* ── Today's Jobs (pending + in_progress + completed today) ─── */
$todayJobsStmt = $pdo->prepare("
    SELECT b.id, b.booking_no, b.status, b.amount, b.scheduled_at,
           su.name AS seeker_name, su.phone AS seeker_phone,
           s.name AS service_name, sc.name AS cat_name, sc.icon, sc.color_hex
    FROM   bookings b
    JOIN   seeks sk  ON b.seeker_id   = sk.id
    JOIN   users su  ON sk.user_id    = su.id
    JOIN   services s ON b.service_id = s.id
    JOIN   service_categories sc ON s.category_id = sc.id
    WHERE  b.technician_id = ?
      AND  (b.status IN ('pending','in_progress')
         OR (b.status = 'completed' AND DATE(b.completed_at) = CURDATE()))
    ORDER  BY FIELD(b.status,'in_progress','pending','completed'), b.scheduled_at ASC
    LIMIT  10
");
$todayJobsStmt->execute([$techId]);
$todayJobs = $todayJobsStmt->fetchAll();

/* ── Unread notifications ────────────────────────────────────── */
$notifCount = techStat($pdo, 'SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0', [$userId]);

$statusLabels  = ['pending'=>'New','in_progress'=>'In Progress','completed'=>'Completed','cancelled'=>'Cancelled'];
$statusClasses = ['pending'=>'badge-pending','in_progress'=>'badge-in_progress','completed'=>'badge-completed','cancelled'=>'badge-cancelled'];

$hour = (int)date('H');
$greeting = $hour < 12 ? 'Good Morning' : ($hour < 17 ? 'Good Afternoon' : 'Good Evening');

$activePage = 'dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>Dashboard – Kwiker Technician</title>
    <link rel="stylesheet" href="/kwiker/assets/css/technician.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

<!-- App Bar -->
<div class="app-bar">
    <div class="app-bar-row">
        <div class="app-bar-left">
            <div class="app-bar-greeting"><?= $greeting ?>, <?= htmlspecialchars($firstName) ?> 👋</div>
            <div class="app-bar-name"><?= htmlspecialchars($tech['name']) ?></div>
        </div>
        <div class="app-bar-actions">
            <a href="/kwiker/technician/notifications.php" class="icon-btn" title="Notifications">
                <i class="fa-regular fa-bell"></i>
                <?php if ($notifCount > 0): ?><span class="notif-dot"></span><?php endif; ?>
            </a>
            <a href="/kwiker/technician/profile.php" class="icon-btn" title="Profile">
                <i class="fa-regular fa-user"></i>
            </a>
        </div>
    </div>
    <!-- Availability pill -->
    <form method="POST" action="/kwiker/technician/profile.php" style="display:inline;">
        <input type="hidden" name="action" value="toggle_availability">
        <button type="submit" class="availability-pill" style="cursor:pointer;border:none;">
            <span class="avail-dot <?= $tech['availability'] ?>"></span>
            <?= ucfirst($tech['availability']) ?>
            <i class="fa-solid fa-chevron-down" style="font-size:9px;opacity:0.7;"></i>
        </button>
    </form>
</div>

<div class="page-content">

    <!-- Today's Stats -->
    <div style="margin-bottom:6px;margin-top:4px;">
        <div style="font-size:12px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:0.5px;margin-bottom:10px;">Today's Overview</div>
        <div class="stat-pills">
            <div class="stat-pill new-jobs">
                <div class="stat-pill-value"><?= $newJobs ?></div>
                <div class="stat-pill-label">New Jobs</div>
            </div>
            <div class="stat-pill in-prog">
                <div class="stat-pill-value"><?= $inProgressJobs ?></div>
                <div class="stat-pill-label">In Progress</div>
            </div>
            <div class="stat-pill completed">
                <div class="stat-pill-value"><?= $completedToday ?></div>
                <div class="stat-pill-label">Completed</div>
            </div>
            <div class="stat-pill total">
                <div class="stat-pill-value"><?= $totalToday ?></div>
                <div class="stat-pill-label">Total</div>
            </div>
        </div>
    </div>

    <!-- Earnings Card -->
    <div class="earnings-card" style="margin-bottom:20px;">
        <div class="earnings-card-row">
            <div>
                <div class="earnings-card-label">Today's Earning</div>
                <div class="earnings-card-value">₹<?= number_format($todayEarnings) ?></div>
            </div>
            <div class="earnings-card-divider"></div>
            <div>
                <div class="earnings-card-label">This Month</div>
                <div class="earnings-card-value">₹<?= number_format($monthEarnings) ?></div>
            </div>
        </div>
    </div>

    <!-- Today's Jobs -->
    <div class="section-header">
        <span class="section-title">Today's Jobs</span>
        <a href="/kwiker/technician/jobs.php" class="see-all">View All</a>
    </div>

    <?php if (empty($todayJobs)): ?>
    <div style="text-align:center;padding:32px 20px;color:var(--muted);">
        <i class="fa-solid fa-calendar-day" style="font-size:36px;opacity:0.3;display:block;margin-bottom:10px;"></i>
        <p style="font-size:13.5px;font-weight:600;">No jobs scheduled for today</p>
        <p style="font-size:12px;margin-top:4px;">New bookings will appear here.</p>
    </div>
    <?php else: ?>
    <?php foreach ($todayJobs as $job): ?>
    <a href="/kwiker/technician/job-detail.php?booking_no=<?= urlencode($job['booking_no']) ?>" class="job-card status-<?= $job['status'] ?>" style="text-decoration:none;">
        <div class="job-card-top">
            <div>
                <div class="job-no">#<?= htmlspecialchars($job['booking_no']) ?></div>
                <div class="job-service"><?= htmlspecialchars($job['service_name']) ?></div>
                <div class="job-sub"><?= htmlspecialchars($job['seeker_name']) ?></div>
            </div>
            <span class="badge <?= $statusClasses[$job['status']] ?>"><?= $statusLabels[$job['status']] ?></span>
        </div>
        <div class="job-card-bottom">
            <div class="job-meta">
                <i class="fa-regular fa-clock"></i>
                <?= $job['scheduled_at'] ? date('h:i A', strtotime($job['scheduled_at'])) : 'Flexible' ?>
            </div>
            <div class="job-amount">₹<?= number_format($job['amount']) ?></div>
        </div>
    </a>
    <?php endforeach; ?>
    <?php endif; ?>

</div>

<!-- Bottom Nav -->
<nav class="bottom-nav">
    <a href="/kwiker/technician/dashboard.php"     class="bottom-nav-item active"><i class="fa-solid fa-house"></i>Home</a>
    <a href="/kwiker/technician/jobs.php"           class="bottom-nav-item"><i class="fa-solid fa-briefcase"></i>My Jobs</a>
    <a href="/kwiker/technician/earnings.php"       class="bottom-nav-item"><i class="fa-solid fa-indian-rupee-sign"></i>Earnings</a>
    <a href="/kwiker/technician/notifications.php"  class="bottom-nav-item" style="position:relative;">
        <i class="fa-regular fa-bell"></i>
        <?php if ($notifCount > 0): ?><span style="position:absolute;top:8px;right:18px;width:8px;height:8px;background:var(--red);border-radius:50%;border:2px solid white;"></span><?php endif; ?>
        Alerts
    </a>
    <a href="/kwiker/technician/profile.php"        class="bottom-nav-item"><i class="fa-regular fa-user"></i>Profile</a>
</nav>

</body>
</html>
