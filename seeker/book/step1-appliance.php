<?php
require_once '../../config/auth.php';
requireSeeker();
require_once '../../config/db.php';

// If a category was pre-selected (clicked from dashboard), skip straight to step2
$preCat = (int)($_GET['cat'] ?? 0);
if ($preCat) {
    unset($_SESSION['booking']);
    $_SESSION['booking']['category_id'] = $preCat;
    header('Location: /kwiker/seeker/book/step2-issue.php');
    exit;
}

// Fresh booking
unset($_SESSION['booking']);

$categories = $pdo->query("SELECT * FROM service_categories WHERE status='active' ORDER BY id")->fetchAll();

$iconColors = ['#2563eb','#22c55e','#f97316','#8b5cf6','#06b6d4','#ef4444','#eab308','#ec4899'];
$bgColors   = ['#dbeafe','#dcfce7','#ffedd5','#ede9fe','#cffafe','#fee2e2','#fef9c3','#fce7f3'];
$q = htmlspecialchars($_GET['q'] ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>Select Appliance – Kwiker</title>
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
            <div class="app-bar-name" style="font-size:16px;">Select Appliance</div>
        </div>
        <div style="width:36px;"></div>
    </div>
</div>

<!-- Search -->
<form method="GET">
    <div class="search-bar">
        <i class="fa-solid fa-magnifying-glass"></i>
        <input type="text" name="q" value="<?= $q ?>" placeholder="Search appliance or service…" autocomplete="off">
    </div>
</form>

<div class="page-content">
    <p style="font-size:13px;color:var(--muted);margin-bottom:16px;">What appliance needs service?</p>

    <div class="service-grid" style="grid-template-columns:repeat(3,1fr);gap:14px;">
        <?php
        $filtered = $q
            ? array_filter($categories, fn($c) => stripos($c['name'], $q) !== false)
            : $categories;

        foreach ($filtered as $i => $cat):
        ?>
        <a href="?cat=<?= $cat['id'] ?>" class="service-card" style="padding:18px 8px 14px;">
            <div class="service-icon" style="width:56px;height:56px;border-radius:16px;font-size:24px;background:<?= $bgColors[$i % 8] ?>;color:<?= $iconColors[$i % 8] ?>;">
                <i class="fa-solid <?= htmlspecialchars($cat['icon']) ?>"></i>
            </div>
            <div class="service-label" style="font-size:12px;margin-top:10px;"><?= htmlspecialchars($cat['name']) ?></div>
        </a>
        <?php endforeach; ?>

        <?php if (empty($filtered)): ?>
        <div style="grid-column:1/-1;text-align:center;padding:32px 0;color:var(--muted);">
            <i class="fa-solid fa-search" style="font-size:32px;opacity:0.3;display:block;margin-bottom:10px;"></i>
            <p style="font-size:13px;">No appliance found for "<?= $q ?>"</p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Bottom Nav -->
<nav class="bottom-nav">
    <a href="/kwiker/seeker/dashboard.php" class="bottom-nav-item"><i class="fa-solid fa-house"></i>Home</a>
    <a href="/kwiker/seeker/book/step1-appliance.php" class="bottom-nav-item active"><i class="fa-solid fa-plus-circle"></i>Book</a>
    <a href="/kwiker/seeker/bookings.php" class="bottom-nav-item"><i class="fa-solid fa-calendar-check"></i>Bookings</a>
    <a href="/kwiker/seeker/profile.php" class="bottom-nav-item"><i class="fa-regular fa-user"></i>Profile</a>
</nav>

</body>
</html>
