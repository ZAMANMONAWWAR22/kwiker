<?php
require_once '../config/auth.php';
requireSeeker();
require_once '../config/db.php';

$skStmt = $pdo->prepare('SELECT id FROM seeks WHERE user_id=?');
$skStmt->execute([$_SESSION['auth_id']]);
$seekerId = (int)$skStmt->fetchColumn();

$fTab = $_GET['tab'] ?? 'all';

$where  = ['b.seeker_id = ?'];
$params = [$seekerId];

if ($fTab === 'active')    { $where[] = "b.status IN ('pending','in_progress')"; }
if ($fTab === 'completed') { $where[] = "b.status = 'completed'"; }
if ($fTab === 'cancelled') { $where[] = "b.status = 'cancelled'"; }

$whereStr = implode(' AND ', $where);

$bookings = $pdo->prepare("
    SELECT b.id, b.booking_no, b.status, b.amount, b.payment_mode, b.created_at, b.scheduled_at,
           s.name AS service_name, sc.name AS cat_name, sc.icon, sc.color_hex,
           COALESCE(tu.name,'—') AS tech_name
    FROM   bookings b
    JOIN   services s  ON b.service_id=s.id
    JOIN   service_categories sc ON s.category_id=sc.id
    LEFT JOIN technicians t ON b.technician_id=t.id
    LEFT JOIN users tu ON t.user_id=tu.id
    WHERE  $whereStr
    ORDER  BY b.created_at DESC
");
$bookings->execute($params);
$bookings = $bookings->fetchAll();

$statusLabels  = ['completed'=>'Completed','pending'=>'Pending','in_progress'=>'In Progress','cancelled'=>'Cancelled'];
$statusClasses = ['completed'=>'badge-completed','pending'=>'badge-pending','in_progress'=>'badge-in_progress','cancelled'=>'badge-cancelled'];

$iconBg = ['#dbeafe','#dcfce7','#ffedd5','#ede9fe','#cffafe','#fee2e2','#fef9c3','#fce7f3'];
$iconFg = ['#2563eb','#22c55e','#f97316','#8b5cf6','#06b6d4','#ef4444','#eab308','#ec4899'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>My Bookings – Kwiker</title>
    <link rel="stylesheet" href="/kwiker/assets/css/seeker.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

<!-- App Bar -->
<div class="app-bar">
    <div class="app-bar-row">
        <a href="/kwiker/seeker/dashboard.php" class="icon-btn" style="background:rgba(255,255,255,0.15);">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div style="flex:1;text-align:center;">
            <div class="app-bar-name" style="font-size:16px;">My Bookings</div>
        </div>
        <div style="width:36px;"></div>
    </div>
</div>

<!-- Tab Filter -->
<div style="background:white;display:flex;border-bottom:1px solid var(--border);overflow-x:auto;scrollbar-width:none;">
    <?php foreach (['all'=>'All','active'=>'Active','completed'=>'Completed','cancelled'=>'Cancelled'] as $key=>$label): ?>
    <a href="?tab=<?= $key ?>" style="flex:1;min-width:80px;text-align:center;padding:13px 4px;font-size:12.5px;font-weight:600;text-decoration:none;white-space:nowrap;
        color:<?= $fTab===$key?'var(--accent)':'var(--muted)' ?>;
        border-bottom:2.5px solid <?= $fTab===$key?'var(--accent)':'transparent' ?>;">
        <?= $label ?>
    </a>
    <?php endforeach; ?>
</div>

<div class="page-content" style="padding-bottom:90px;">

    <?php if (empty($bookings)): ?>
    <div style="text-align:center;padding:60px 20px;color:var(--muted);">
        <i class="fa-solid fa-calendar-xmark" style="font-size:40px;opacity:0.3;display:block;margin-bottom:12px;"></i>
        <p style="font-size:14px;font-weight:600;">No bookings found</p>
        <p style="font-size:12.5px;margin-top:4px;">Your service bookings will appear here.</p>
        <a href="/kwiker/seeker/book/step1-appliance.php" class="btn-primary" style="margin-top:20px;display:inline-flex;width:auto;padding:12px 24px;">
            <i class="fa-solid fa-plus"></i> Book a Service
        </a>
    </div>
    <?php else: ?>

    <div style="display:flex;flex-direction:column;gap:12px;margin-top:4px;">
        <?php foreach ($bookings as $i=>$b):
            $sCls = $statusClasses[$b['status']] ?? 'badge-pending';
            $sLbl = $statusLabels[$b['status']]  ?? ucfirst($b['status']);
            $bg   = $iconBg[$i % 8];
            $fg   = $iconFg[$i % 8];
        ?>
        <a href="/kwiker/seeker/track.php?booking_no=<?= urlencode($b['booking_no']) ?>" style="text-decoration:none;">
            <div class="card" style="padding:14px 16px;">
                <div style="display:flex;align-items:flex-start;gap:12px;">
                    <div style="width:44px;height:44px;border-radius:12px;background:<?= $bg ?>;color:<?= $fg ?>;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;">
                        <i class="fa-solid <?= htmlspecialchars($b['icon']) ?>"></i>
                    </div>
                    <div style="flex:1;min-width:0;">
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;">
                            <div style="font-weight:700;font-size:13.5px;color:var(--text);"><?= htmlspecialchars($b['service_name']) ?></div>
                            <span class="badge <?= $sCls ?>"><?= $sLbl ?></span>
                        </div>
                        <div style="font-size:12px;color:var(--muted);margin-top:4px;">
                            #<?= htmlspecialchars($b['booking_no']) ?>
                            <?php if ($b['tech_name'] !== '—'): ?> · <?= htmlspecialchars($b['tech_name']) ?><?php endif; ?>
                        </div>
                        <div style="display:flex;align-items:center;justify-content:space-between;margin-top:10px;padding-top:8px;border-top:1px solid #f1f5f9;">
                            <div style="font-size:12px;color:var(--muted);">
                                <i class="fa-regular fa-calendar" style="margin-right:4px;"></i>
                                <?= $b['scheduled_at'] ? date('d M Y, h:i A', strtotime($b['scheduled_at'])) : date('d M Y', strtotime($b['created_at'])) ?>
                            </div>
                            <div style="font-size:14px;font-weight:800;color:var(--text);">₹<?= number_format($b['amount']) ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

</div>

<!-- Bottom Nav -->
<nav class="bottom-nav">
    <a href="/kwiker/seeker/dashboard.php"            class="bottom-nav-item"><i class="fa-solid fa-house"></i>Home</a>
    <a href="/kwiker/seeker/book/step1-appliance.php" class="bottom-nav-item"><i class="fa-solid fa-plus-circle"></i>Book</a>
    <a href="/kwiker/seeker/bookings.php"             class="bottom-nav-item active"><i class="fa-solid fa-calendar-check"></i>Bookings</a>
    <a href="/kwiker/seeker/profile.php"              class="bottom-nav-item"><i class="fa-regular fa-user"></i>Profile</a>
</nav>

</body>
</html>
