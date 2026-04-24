<?php
require_once '../config/auth.php';
requireTechnician();
require_once '../config/db.php';

$techId = (int)($_SESSION['profile_id'] ?? 0);
$userId = (int)($_SESSION['auth_id']    ?? 0);

$fTab    = $_GET['tab']  ?? 'all';
$fSearch = trim($_GET['q'] ?? '');

$where  = ['b.technician_id = ?'];
$params = [$techId];

if ($fTab === 'new')         { $where[] = "b.status = 'pending'"; }
elseif ($fTab === 'active')  { $where[] = "b.status = 'in_progress'"; }
elseif ($fTab === 'done')    { $where[] = "b.status = 'completed'"; }
elseif ($fTab === 'cancelled'){$where[] = "b.status = 'cancelled'"; }

if ($fSearch) {
    $where[] = '(b.booking_no LIKE ? OR su.name LIKE ? OR s.name LIKE ?)';
    $like = "%$fSearch%";
    $params[] = $like; $params[] = $like; $params[] = $like;
}

$whereStr = implode(' AND ', $where);

$jobs = $pdo->prepare("
    SELECT b.id, b.booking_no, b.status, b.amount, b.scheduled_at, b.created_at,
           su.name AS seeker_name, su.phone AS seeker_phone,
           s.name AS service_name, sc.name AS cat_name, sc.icon, sc.color_hex
    FROM   bookings b
    JOIN   seeks sk  ON b.seeker_id   = sk.id
    JOIN   users su  ON sk.user_id    = su.id
    JOIN   services s ON b.service_id = s.id
    JOIN   service_categories sc ON s.category_id = sc.id
    WHERE  $whereStr
    ORDER  BY FIELD(b.status,'in_progress','pending','completed','cancelled'), b.scheduled_at DESC
");
$jobs->execute($params);
$jobs = $jobs->fetchAll();

/* counts per tab */
function tabCount(PDO $p, int $tid, string $status): int {
    $s = $p->prepare("SELECT COUNT(*) FROM bookings WHERE technician_id=? AND status=?");
    $s->execute([$tid, $status]);
    return (int)$s->fetchColumn();
}
$counts = [
    'all'       => techStat($pdo, 'SELECT COUNT(*) FROM bookings WHERE technician_id=?', [$techId]),
    'new'       => tabCount($pdo, $techId, 'pending'),
    'active'    => tabCount($pdo, $techId, 'in_progress'),
    'done'      => tabCount($pdo, $techId, 'completed'),
    'cancelled' => tabCount($pdo, $techId, 'cancelled'),
];

function techStat(PDO $pdo, string $sql, array $params): int {
    $s = $pdo->prepare($sql); $s->execute($params); return (int)$s->fetchColumn();
}

$statusLabels  = ['pending'=>'New','in_progress'=>'In Progress','completed'=>'Completed','cancelled'=>'Cancelled'];
$statusClasses = ['pending'=>'badge-pending','in_progress'=>'badge-in_progress','completed'=>'badge-completed','cancelled'=>'badge-cancelled'];
$notifCount    = techStat($pdo, 'SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0', [$userId]);
$activePage    = 'jobs';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>My Jobs – Kwiker</title>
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
            <div class="app-bar-name" style="font-size:16px;">My Jobs</div>
        </div>
        <div style="width:36px;"></div>
    </div>
</div>

<!-- Search -->
<form method="GET" style="padding:10px 16px;background:white;border-bottom:1px solid var(--border);">
    <input type="hidden" name="tab" value="<?= htmlspecialchars($fTab) ?>">
    <div style="position:relative;">
        <i class="fa-solid fa-magnifying-glass" style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--muted);font-size:13px;"></i>
        <input type="text" name="q" value="<?= htmlspecialchars($fSearch) ?>"
               placeholder="Search booking #, customer, service…"
               style="width:100%;background:var(--bg);border:1.5px solid var(--border);border-radius:10px;padding:9px 14px 9px 36px;font-size:13px;color:var(--text);outline:none;font-family:inherit;">
    </div>
</form>

<!-- Tab Bar -->
<div class="tab-bar" style="margin:0;border-radius:0;box-shadow:none;border-bottom:1px solid var(--border);">
    <?php foreach (['all'=>'All','new'=>'New','active'=>'Active','done'=>'Done','cancelled'=>'Cancelled'] as $key=>$lbl): ?>
    <a href="?tab=<?= $key ?><?= $fSearch?"&q=".urlencode($fSearch):'' ?>" class="tab-btn <?= $fTab===$key?'active':'' ?>" style="text-decoration:none;">
        <?= $lbl ?>
        <?php if ($counts[$key] > 0): ?>
            <span style="background:<?= $fTab===$key?'rgba(255,255,255,0.25)':'#e2e8f0' ?>;color:<?= $fTab===$key?'white':'var(--muted)' ?>;font-size:10px;font-weight:700;padding:1px 6px;border-radius:10px;margin-left:3px;"><?= $counts[$key] ?></span>
        <?php endif; ?>
    </a>
    <?php endforeach; ?>
</div>

<div class="page-content" style="padding-bottom:90px;padding-top:14px;">

    <?php if (empty($jobs)): ?>
    <div style="text-align:center;padding:48px 20px;color:var(--muted);">
        <i class="fa-solid fa-briefcase" style="font-size:40px;opacity:0.3;display:block;margin-bottom:12px;"></i>
        <p style="font-size:14px;font-weight:600;">No jobs found</p>
        <p style="font-size:12.5px;margin-top:4px;">Jobs assigned to you will appear here.</p>
    </div>
    <?php else: ?>
    <?php foreach ($jobs as $job): ?>
    <a href="/kwiker/technician/job-detail.php?booking_no=<?= urlencode($job['booking_no']) ?>" class="job-card status-<?= $job['status'] ?>" style="text-decoration:none;">
        <div class="job-card-top">
            <div>
                <div class="job-no">#<?= htmlspecialchars($job['booking_no']) ?></div>
                <div class="job-service"><?= htmlspecialchars($job['service_name']) ?></div>
                <div class="job-sub"><?= htmlspecialchars($job['cat_name']) ?> · <?= htmlspecialchars($job['seeker_name']) ?></div>
            </div>
            <div style="text-align:right;">
                <span class="badge <?= $statusClasses[$job['status']] ?>"><?= $statusLabels[$job['status']] ?></span>
                <div class="job-amount" style="margin-top:6px;">₹<?= number_format($job['amount']) ?></div>
            </div>
        </div>
        <div class="job-card-bottom">
            <div class="job-meta">
                <i class="fa-regular fa-calendar"></i>
                <?= $job['scheduled_at'] ? date('d M Y, h:i A', strtotime($job['scheduled_at'])) : date('d M Y', strtotime($job['created_at'])) ?>
            </div>
            <div class="job-meta">
                <i class="fa-solid fa-location-dot"></i>
                <?= htmlspecialchars($job['seeker_name']) ?>
            </div>
        </div>
    </a>
    <?php endforeach; ?>
    <?php endif; ?>

</div>

<!-- Bottom Nav -->
<nav class="bottom-nav">
    <a href="/kwiker/technician/dashboard.php"    class="bottom-nav-item"><i class="fa-solid fa-house"></i>Home</a>
    <a href="/kwiker/technician/jobs.php"          class="bottom-nav-item active"><i class="fa-solid fa-briefcase"></i>My Jobs</a>
    <a href="/kwiker/technician/earnings.php"      class="bottom-nav-item"><i class="fa-solid fa-indian-rupee-sign"></i>Earnings</a>
    <a href="/kwiker/technician/notifications.php" class="bottom-nav-item" style="position:relative;">
        <i class="fa-regular fa-bell"></i><?php if($notifCount>0):?><span style="position:absolute;top:8px;right:18px;width:8px;height:8px;background:var(--red);border-radius:50%;border:2px solid white;"></span><?php endif;?>Alerts
    </a>
    <a href="/kwiker/technician/profile.php"       class="bottom-nav-item"><i class="fa-regular fa-user"></i>Profile</a>
</nav>

</body>
</html>
