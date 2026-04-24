<?php
require_once '../config/auth.php';
requireSeeker();
require_once '../config/db.php';

/* ── Seeker profile ─────────────────────────────────────────── */
$skStmt = $pdo->prepare('SELECT sk.id, sk.city FROM seeks sk WHERE sk.user_id = ?');
$skStmt->execute([$_SESSION['auth_id']]);
$seeker    = $skStmt->fetch();
$seekerId  = $seeker['id']   ?? 0;
$city      = $seeker['city'] ?? '';
$firstName = explode(' ', trim($_SESSION['auth_name'] ?? 'User'))[0];

/* ── Categories ─────────────────────────────────────────────── */
$categories = $pdo->query("SELECT * FROM service_categories WHERE status='active' ORDER BY id")->fetchAll();

/* ── Recent bookings (last 3) ────────────────────────────────── */
$recent = $pdo->prepare("
    SELECT b.id, b.booking_no, b.status, b.amount, b.created_at,
           s.name AS service_name, sc.name AS cat_name,
           sc.icon, sc.color_hex
    FROM   bookings b
    JOIN   services s  ON b.service_id = s.id
    JOIN   service_categories sc ON s.category_id = sc.id
    WHERE  b.seeker_id = ?
    ORDER  BY b.created_at DESC LIMIT 3
");
$recent->execute([$seekerId]);
$recentBookings = $recent->fetchAll();

/* ── Unread notifications ────────────────────────────────────── */
$notifCount = (int)$pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0')
    ->execute([$_SESSION['auth_id']]) ? 0 : 0;
$nStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');
$nStmt->execute([$_SESSION['auth_id']]);
$notifCount = (int)$nStmt->fetchColumn();

/* ── Pending bookings count ──────────────────────────────────── */
$pendingCount = (int)$pdo->prepare("SELECT COUNT(*) FROM bookings WHERE seeker_id=? AND status IN ('pending','in_progress')")->execute([$seekerId]) ? 0 : 0;
$pS = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE seeker_id=? AND status IN ('pending','in_progress')");
$pS->execute([$seekerId]);
$pendingCount = (int)$pS->fetchColumn();

// Clear any stale booking session
unset($_SESSION['booking']);

$iconColors = ['#2563eb','#22c55e','#f97316','#8b5cf6','#06b6d4','#ef4444','#eab308','#ec4899'];
$bgColors   = ['#dbeafe','#dcfce7','#ffedd5','#ede9fe','#cffafe','#fee2e2','#fef9c3','#fce7f3'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>Home – Kwiker</title>
    <link rel="stylesheet" href="/kwiker/assets/css/seeker.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

<!-- App Bar -->
<div class="app-bar">
    <div class="app-bar-row">
        <div>
            <div style="font-size:12px;color:rgba(255,255,255,0.7);font-weight:500;">Hello, <?= htmlspecialchars($firstName) ?> 👋</div>
            <div class="app-bar-name"><?= $city ? htmlspecialchars($city) : 'Find a service' ?></div>
        </div>
        <div class="app-bar-actions">
            <a href="/kwiker/seeker/notifications.php" class="icon-btn" title="Notifications">
                <i class="fa-regular fa-bell"></i>
                <?php if ($notifCount > 0): ?><span class="notif-dot"></span><?php endif; ?>
            </a>
            <a href="/kwiker/seeker/profile.php" class="icon-btn" title="Profile">
                <i class="fa-regular fa-user"></i>
            </a>
        </div>
    </div>
</div>

<!-- Search Bar -->
<form action="/kwiker/seeker/book/step1-appliance.php" method="GET">
    <div class="search-bar">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="text" name="q" placeholder="Find a service or appliance…" autocomplete="off">
    </div>
</form>

<!-- Page Content -->
<div class="page-content">

    <?php if ($pendingCount > 0): ?>
    <!-- Active booking strip -->
    <a href="/kwiker/seeker/bookings.php?status=active" style="display:flex;align-items:center;gap:10px;background:linear-gradient(135deg,#1e40af,#2563eb);border-radius:12px;padding:12px 16px;margin-bottom:16px;text-decoration:none;">
        <div style="width:36px;height:36px;background:rgba(255,255,255,0.2);border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
            <i class="fa-solid fa-bolt" style="color:white;font-size:16px;"></i>
        </div>
        <div style="flex:1;">
            <div style="font-weight:700;font-size:13px;color:white;"><?= $pendingCount ?> Active Booking<?= $pendingCount>1?'s':'' ?></div>
            <div style="font-size:11.5px;color:rgba(255,255,255,0.75);margin-top:2px;">Track your service progress</div>
        </div>
        <i class="fa-solid fa-chevron-right" style="color:rgba(255,255,255,0.7);font-size:13px;"></i>
    </a>
    <?php endif; ?>

    <!-- Popular Services -->
    <div class="section-header" style="margin-top:4px;">
        <span class="section-title">Popular Services</span>
        <a href="/kwiker/seeker/book/step1-appliance.php" class="see-all">See All</a>
    </div>

    <div class="service-grid">
        <?php foreach (array_slice($categories, 0, 8) as $i => $cat): ?>
        <a href="/kwiker/seeker/book/step1-appliance.php?cat=<?= $cat['id'] ?>" class="service-card">
            <div class="service-icon" style="background:<?= $bgColors[$i % 8] ?>;color:<?= $iconColors[$i % 8] ?>;">
                <i class="fa-solid <?= htmlspecialchars($cat['icon']) ?>"></i>
            </div>
            <div class="service-label"><?= htmlspecialchars($cat['name']) ?></div>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Promo Banner -->
    <div class="promo-banner">
        <div class="promo-text">
            <h3>Need it Fixed Quickly?</h3>
            <p>Get a technician at your door in under 2 hours.</p>
        </div>
        <div class="promo-badge"><i class="fa-solid fa-bolt"></i></div>
    </div>

    <!-- Why Choose Kwiker -->
    <div class="section-header">
        <span class="section-title">Why Choose Kwiker?</span>
    </div>

    <div class="trust-grid">
        <div class="trust-item">
            <span class="trust-icon" style="color:#2563eb;"><i class="fa-solid fa-shield-halved"></i></span>
            <div class="trust-label">Verified Experts</div>
        </div>
        <div class="trust-item">
            <span class="trust-icon" style="color:#22c55e;"><i class="fa-solid fa-tag"></i></span>
            <div class="trust-label">Transparent Pricing</div>
        </div>
        <div class="trust-item">
            <span class="trust-icon" style="color:#f97316;"><i class="fa-solid fa-clock"></i></span>
            <div class="trust-label">On-Time Service</div>
        </div>
        <div class="trust-item">
            <span class="trust-icon" style="color:#8b5cf6;"><i class="fa-solid fa-medal"></i></span>
            <div class="trust-label">Warranty Assured</div>
        </div>
    </div>

    <!-- Recent Bookings -->
    <?php if (!empty($recentBookings)): ?>
    <div class="section-header">
        <span class="section-title">Recent Bookings</span>
        <a href="/kwiker/seeker/bookings.php" class="see-all">View All</a>
    </div>

    <div class="booking-strip">
        <?php foreach ($recentBookings as $b):
            $statusClasses = ['completed'=>'badge-completed','pending'=>'badge-pending','in_progress'=>'badge-in_progress','cancelled'=>'badge-cancelled'];
            $statusLabels  = ['completed'=>'Completed','pending'=>'Pending','in_progress'=>'In Progress','cancelled'=>'Cancelled'];
            $sCls  = $statusClasses[$b['status']] ?? 'badge-pending';
            $sLbl  = $statusLabels[$b['status']]  ?? ucfirst($b['status']);
            $idx   = 0;
            foreach ($categories as $ci => $cat) { if ($cat['name'] === $b['cat_name']) { $idx = $ci; break; } }
        ?>
        <a href="/kwiker/seeker/track.php?booking_no=<?= urlencode($b['booking_no']) ?>" class="booking-item">
            <div class="booking-item-icon" style="background:<?= $bgColors[$idx % 8] ?>;color:<?= $iconColors[$idx % 8] ?>;">
                <i class="fa-solid <?= htmlspecialchars($b['icon']) ?>"></i>
            </div>
            <div class="booking-item-info">
                <div class="booking-item-title"><?= htmlspecialchars($b['service_name']) ?></div>
                <div class="booking-item-sub">#<?= htmlspecialchars($b['booking_no']) ?> · ₹<?= number_format($b['amount']) ?></div>
            </div>
            <span class="badge <?= $sCls ?>"><?= $sLbl ?></span>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

</div><!-- /page-content -->

<!-- Bottom Nav -->
<nav class="bottom-nav">
    <a href="/kwiker/seeker/dashboard.php" class="bottom-nav-item active">
        <i class="fa-solid fa-house"></i>Home
    </a>
    <a href="/kwiker/seeker/book/step1-appliance.php" class="bottom-nav-item">
        <i class="fa-solid fa-plus-circle"></i>Book
    </a>
    <a href="/kwiker/seeker/bookings.php" class="bottom-nav-item">
        <i class="fa-solid fa-calendar-check"></i>Bookings
    </a>
    <a href="/kwiker/seeker/profile.php" class="bottom-nav-item">
        <i class="fa-regular fa-user"></i>Profile
    </a>
</nav>

</body>
</html>
