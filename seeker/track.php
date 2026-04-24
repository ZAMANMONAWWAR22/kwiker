<?php
require_once '../config/auth.php';
requireSeeker();
require_once '../config/db.php';

$bookingNo = trim($_GET['booking_no'] ?? '');

if (!$bookingNo) {
    header('Location: /kwiker/seeker/bookings.php');
    exit;
}

// Get seeker id
$skStmt = $pdo->prepare('SELECT id FROM seeks WHERE user_id=?');
$skStmt->execute([$_SESSION['auth_id']]);
$seekerId = (int)$skStmt->fetchColumn();

// Load booking
$bStmt = $pdo->prepare("
    SELECT b.*, s.name AS service_name, sc.name AS cat_name, sc.icon, sc.color_hex,
           tu.name AS tech_name, tu.phone AS tech_phone,
           t.rating AS tech_rating, t.total_jobs AS tech_jobs, t.id AS tech_profile_id
    FROM   bookings b
    JOIN   services s  ON b.service_id=s.id
    JOIN   service_categories sc ON s.category_id=sc.id
    LEFT JOIN technicians t  ON b.technician_id=t.id
    LEFT JOIN users tu ON t.user_id=tu.id
    WHERE  b.booking_no=? AND b.seeker_id=?
");
$bStmt->execute([$bookingNo, $seekerId]);
$booking = $bStmt->fetch();

if (!$booking) {
    header('Location: /kwiker/seeker/bookings.php');
    exit;
}

// Load timeline
$tlStmt = $pdo->prepare('SELECT * FROM booking_timeline WHERE booking_id=? ORDER BY created_at ASC');
$tlStmt->execute([$booking['id']]);
$timeline = $tlStmt->fetchAll();

// Build timeline map: status → first timestamp
$tlMap = [];
foreach ($timeline as $tl) {
    if (!isset($tlMap[$tl['status']])) {
        $tlMap[$tl['status']] = $tl['created_at'];
    }
}

// 5-step stepper definition
$steps = [
    ['key' => 'confirmed',    'label' => 'Booking Confirmed',        'icon' => 'fa-calendar-check',    'status_trigger' => 'pending'],
    ['key' => 'assigned',     'label' => 'Technician Assigned',       'icon' => 'fa-user-gear',          'status_trigger' => 'pending'],
    ['key' => 'on_the_way',   'label' => 'Technician On the Way',     'icon' => 'fa-route',              'status_trigger' => 'in_progress'],
    ['key' => 'in_progress',  'label' => 'Work In Progress',          'icon' => 'fa-screwdriver-wrench', 'status_trigger' => 'in_progress'],
    ['key' => 'completed',    'label' => 'Booking Completed',         'icon' => 'fa-circle-check',       'status_trigger' => 'completed'],
];

// Determine which steps are done/active based on booking status + technician assignment
$bStatus = $booking['status'];
$hasTech = !empty($booking['technician_id']);

$stepDone = [
    'confirmed'   => true, // always done once booking exists
    'assigned'    => $hasTech,
    'on_the_way'  => $bStatus === 'in_progress' || $bStatus === 'completed',
    'in_progress' => $bStatus === 'in_progress' || $bStatus === 'completed',
    'completed'   => $bStatus === 'completed',
];

// Find the current active step (first not-done step)
$activeStep = '';
foreach ($steps as $step) {
    if (!$stepDone[$step['key']]) {
        $activeStep = $step['key'];
        break;
    }
}

// Get timestamps from timeline
$stepTimes = [
    'confirmed'  => $tlMap['pending']     ?? $booking['created_at'],
    'assigned'   => $hasTech ? ($tlMap['in_progress'] ?? null) : null,
    'on_the_way' => ($bStatus==='in_progress'||$bStatus==='completed') ? ($tlMap['in_progress'] ?? null) : null,
    'in_progress'=> ($bStatus==='in_progress'||$bStatus==='completed') ? ($tlMap['in_progress'] ?? null) : null,
    'completed'  => $tlMap['completed'] ?? null,
];

function initials(string $n): string {
    $p = explode(' ', trim($n));
    $i = strtoupper(substr($p[0],0,1));
    if (isset($p[1])) $i .= strtoupper(substr($p[1],0,1));
    return $i;
}

$statusLabels  = ['pending'=>'Pending','in_progress'=>'In Progress','completed'=>'Completed','cancelled'=>'Cancelled'];
$statusClasses = ['pending'=>'badge-pending','in_progress'=>'badge-in_progress','completed'=>'badge-completed','cancelled'=>'badge-cancelled'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>Track Booking – Kwiker</title>
    <link rel="stylesheet" href="/kwiker/assets/css/seeker.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

<!-- App Bar -->
<div class="app-bar">
    <div class="app-bar-row">
        <a href="/kwiker/seeker/bookings.php" class="icon-btn" style="background:rgba(255,255,255,0.15);">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div style="flex:1;text-align:center;">
            <div class="app-bar-name" style="font-size:15px;">Track Booking</div>
            <div style="font-size:11px;color:rgba(255,255,255,0.7);margin-top:1px;">#<?= htmlspecialchars($booking['booking_no']) ?></div>
        </div>
        <span class="badge <?= $statusClasses[$bStatus] ?? 'badge-pending' ?>" style="font-size:11px;"><?= $statusLabels[$bStatus] ?? ucfirst($bStatus) ?></span>
    </div>
</div>

<div class="page-content" style="padding-bottom:90px;">

    <!-- Booking Summary Card -->
    <div class="card" style="margin-bottom:16px;">
        <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;padding-bottom:12px;border-bottom:1px solid #f1f5f9;">
            <div style="width:44px;height:44px;border-radius:12px;background:<?= htmlspecialchars($booking['color_hex']) ?>22;color:<?= htmlspecialchars($booking['color_hex']) ?>;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;">
                <i class="fa-solid <?= htmlspecialchars($booking['icon']) ?>"></i>
            </div>
            <div style="flex:1;">
                <div style="font-weight:700;font-size:14px;"><?= htmlspecialchars($booking['service_name']) ?></div>
                <div style="font-size:12px;color:var(--muted);margin-top:2px;"><?= htmlspecialchars($booking['cat_name']) ?></div>
            </div>
            <div style="font-weight:800;font-size:15px;">₹<?= number_format($booking['amount']) ?></div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
            <div>
                <div style="font-size:11px;color:var(--muted);font-weight:600;margin-bottom:3px;">SCHEDULED</div>
                <div style="font-size:12.5px;font-weight:600;">
                    <?= $booking['scheduled_at'] ? date('d M Y', strtotime($booking['scheduled_at'])) : '—' ?><br>
                    <span style="color:var(--muted);font-weight:400;"><?= $booking['scheduled_at'] ? date('h:i A', strtotime($booking['scheduled_at'])) : '' ?></span>
                </div>
            </div>
            <div>
                <div style="font-size:11px;color:var(--muted);font-weight:600;margin-bottom:3px;">PAYMENT</div>
                <div style="font-size:12.5px;font-weight:600;text-transform:uppercase;"><?= $booking['payment_mode'] ?></div>
            </div>
        </div>
    </div>

    <!-- Technician Card -->
    <?php if ($booking['tech_name']): ?>
    <div class="card" style="margin-bottom:16px;">
        <div style="font-size:11px;color:var(--muted);font-weight:700;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:12px;">Your Technician</div>
        <div style="display:flex;align-items:center;gap:12px;">
            <div style="width:46px;height:46px;border-radius:50%;background:linear-gradient(135deg,#1e40af,#2563eb);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;color:white;flex-shrink:0;">
                <?= initials($booking['tech_name']) ?>
            </div>
            <div style="flex:1;">
                <div style="font-weight:700;font-size:14px;"><?= htmlspecialchars($booking['tech_name']) ?></div>
                <div style="display:flex;gap:2px;margin-top:3px;">
                    <?php for($s=1;$s<=5;$s++): ?>
                        <i class="fa-solid fa-star" style="font-size:11px;color:<?= $s<=$booking['tech_rating']?'var(--yellow)':'#e2e8f0' ?>;"></i>
                    <?php endfor; ?>
                    <span style="font-size:11.5px;color:var(--muted);margin-left:3px;"><?= number_format($booking['tech_rating'],1) ?> · <?= number_format($booking['tech_jobs']) ?> jobs</span>
                </div>
            </div>
            <?php if ($booking['tech_phone']): ?>
            <a href="tel:<?= preg_replace('/\D/','',$booking['tech_phone']) ?>" style="width:40px;height:40px;border-radius:12px;background:var(--green);display:flex;align-items:center;justify-content:center;color:white;font-size:16px;text-decoration:none;flex-shrink:0;">
                <i class="fa-solid fa-phone"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Track Stepper -->
    <div class="card">
        <div style="font-size:11px;color:var(--muted);font-weight:700;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:16px;">Booking Progress</div>

        <?php if ($bStatus === 'cancelled'): ?>
        <div style="text-align:center;padding:20px 0;color:var(--red);">
            <i class="fa-solid fa-circle-xmark" style="font-size:40px;margin-bottom:10px;display:block;"></i>
            <div style="font-weight:700;font-size:15px;">Booking Cancelled</div>
            <div style="font-size:12.5px;color:var(--muted);margin-top:4px;"><?= date('d M Y, h:i A', strtotime($tlMap['cancelled'] ?? $booking['updated_at'])) ?></div>
        </div>
        <?php else: ?>

        <div class="track-stepper">
            <?php foreach ($steps as $step):
                $isDone   = $stepDone[$step['key']];
                $isActive = ($step['key'] === $activeStep) && !$isDone;
                $ts       = $stepTimes[$step['key']] ?? null;
                $stateClass = $isDone ? 'done' : ($isActive ? 'active' : '');
            ?>
            <div class="track-step <?= $stateClass ?>">
                <div class="track-dot">
                    <?php if ($isDone): ?>
                        <i class="fa-solid fa-check" style="font-size:12px;"></i>
                    <?php elseif ($isActive): ?>
                        <i class="fa-solid <?= $step['icon'] ?>" style="font-size:12px;"></i>
                    <?php else: ?>
                        <i class="fa-solid <?= $step['icon'] ?>" style="font-size:12px;"></i>
                    <?php endif; ?>
                </div>
                <div class="track-info">
                    <div class="track-title"><?= $step['label'] ?></div>
                    <?php if ($ts): ?>
                    <div class="track-time"><?= date('d M Y, h:i A', strtotime($ts)) ?></div>
                    <?php elseif ($isActive): ?>
                    <div class="track-time" style="color:var(--accent);">In progress…</div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <?php endif; ?>
    </div>

    <!-- Rate Service (if completed, no review yet) -->
    <?php
    $hasReview = false;
    if ($bStatus === 'completed') {
        $rv = $pdo->prepare('SELECT 1 FROM reviews WHERE booking_id=?');
        $rv->execute([$booking['id']]);
        $hasReview = (bool)$rv->fetchColumn();
    }
    ?>
    <?php if ($bStatus === 'completed' && !$hasReview): ?>
    <div style="margin-top:16px;">
        <a href="/kwiker/seeker/rate.php?booking_no=<?= urlencode($bookingNo) ?>" class="btn-outline">
            <i class="fa-regular fa-star"></i> Rate the Service
        </a>
    </div>
    <?php endif; ?>

    <?php if ($bStatus === 'pending'): ?>
    <div style="margin-top:16px;">
        <a href="/kwiker/seeker/bookings.php" class="btn-outline">
            <i class="fa-solid fa-list"></i> View All Bookings
        </a>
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
