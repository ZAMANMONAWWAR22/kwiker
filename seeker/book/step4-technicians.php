<?php
require_once '../../config/auth.php';
requireSeeker();
require_once '../../config/db.php';

if (empty($_SESSION['booking']['date'])) {
    header('Location: /kwiker/seeker/book/step3-datetime.php');
    exit;
}

// POST: save technician → step5
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $techId   = (int)($_POST['technician_id'] ?? 0);
    $techName = trim($_POST['tech_name'] ?? '');
    if ($techId && $techName) {
        $_SESSION['booking']['technician_id'] = $techId;
        $_SESSION['booking']['tech_name']     = $techName;
        header('Location: /kwiker/seeker/book/step5-confirm.php');
        exit;
    }
    $error = 'Please select a technician.';
}

// Get seeker's city
$skStmt = $pdo->prepare('SELECT sk.city FROM seeks sk WHERE sk.user_id=?');
$skStmt->execute([$_SESSION['auth_id']]);
$seekerCity = $skStmt->fetchColumn() ?? '';

$catId = (int)$_SESSION['booking']['category_id'];

// Available technicians: same category + same city + active + not already booked at selected slot
$scheduledDate = $_SESSION['booking']['date'];
$slot          = $_SESSION['booking']['time_slot'] ?? '';

$techs = $pdo->prepare("
    SELECT t.id AS tech_id, u.name, u.phone,
           t.city, t.rating, t.total_jobs, t.total_earnings, t.availability,
           sc.name AS category,
           (SELECT COUNT(*) FROM bookings b2
            WHERE b2.technician_id=t.id
              AND DATE(b2.scheduled_at)=?
              AND b2.status NOT IN ('cancelled')
           ) AS day_bookings
    FROM   technicians t
    JOIN   users u  ON t.user_id = u.id
    LEFT JOIN service_categories sc ON t.category_id = sc.id
    WHERE  t.category_id = ?
      AND  t.availability != 'offline'
      AND  u.status = 'active'
    ORDER  BY t.rating DESC, t.total_jobs DESC
");
$techs->execute([$scheduledDate, $catId]);
$techs = $techs->fetchAll();

// If no techs in same city, show all
if ($seekerCity) {
    $cityTechs = array_filter($techs, fn($t) => strtolower($t['city']) === strtolower($seekerCity));
    if (!empty($cityTechs)) $techs = array_values($cityTechs);
}

function initials(string $name): string {
    $p = explode(' ', trim($name));
    $i = strtoupper(substr($p[0],0,1));
    if (isset($p[1])) $i .= strtoupper(substr($p[1],0,1));
    return $i;
}

$slotLabels = [
    '09:00–11:00' => '9:00 AM – 11:00 AM',
    '11:00–13:00' => '11:00 AM – 1:00 PM',
    '13:00–15:00' => '1:00 PM – 3:00 PM',
    '15:00–17:00' => '3:00 PM – 5:00 PM',
    '17:00–19:00' => '5:00 PM – 7:00 PM',
];
$slotDisplay = $slotLabels[$slot] ?? $slot;
$dateDisplay = date('D, d M Y', strtotime($scheduledDate));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>Available Technicians – Kwiker</title>
    <link rel="stylesheet" href="/kwiker/assets/css/seeker.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

<!-- App Bar -->
<div class="app-bar">
    <div class="app-bar-row">
        <a href="/kwiker/seeker/book/step3-datetime.php" class="icon-btn" style="background:rgba(255,255,255,0.15);">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div style="flex:1;text-align:center;">
            <div class="app-bar-name" style="font-size:15px;">Available Technicians</div>
            <div style="font-size:11px;color:rgba(255,255,255,0.7);margin-top:1px;"><?= $dateDisplay ?> · <?= $slotDisplay ?></div>
        </div>
        <div style="width:36px;"></div>
    </div>
</div>

<!-- Step Indicator -->
<div class="step-indicator">
    <div class="step done"><div class="step-circle"><i class="fa-solid fa-check"></i></div><div class="step-label">Service</div></div>
    <div class="step done"><div class="step-circle"><i class="fa-solid fa-check"></i></div><div class="step-label">Date &amp; Time</div></div>
    <div class="step active"><div class="step-circle">3</div><div class="step-label">Technician</div></div>
    <div class="step"><div class="step-circle">4</div><div class="step-label">Confirm</div></div>
</div>

<div class="page-content" style="padding-bottom:20px;">

    <?php if (!empty($error)): ?>
    <div style="background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px 14px;font-size:13px;font-weight:600;margin-bottom:16px;display:flex;gap:8px;align-items:center;">
        <i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?>
    </div>
    <?php endif; ?>

    <p style="font-size:13px;color:var(--muted);margin-bottom:16px;">
        <?= count($techs) ?> technician<?= count($techs)!==1?'s':'' ?> available
        <?= $seekerCity ? 'in <strong>'.htmlspecialchars($seekerCity).'</strong>' : '' ?>
    </p>

    <?php if (empty($techs)): ?>
    <div style="text-align:center;padding:40px 20px;color:var(--muted);">
        <i class="fa-solid fa-screwdriver-wrench" style="font-size:40px;opacity:0.3;display:block;margin-bottom:12px;"></i>
        <p style="font-size:14px;font-weight:600;">No technicians available</p>
        <p style="font-size:12.5px;margin-top:4px;">Please try a different date or time slot.</p>
        <a href="/kwiker/seeker/book/step3-datetime.php" class="btn-outline" style="margin-top:16px;display:inline-flex;width:auto;padding:10px 20px;font-size:13px;">Change Date / Time</a>
    </div>
    <?php else: ?>

    <?php foreach ($techs as $t):
        $init = initials($t['name']);
        $isBusy = $t['day_bookings'] >= 3; // more than 3 jobs same day = busy
    ?>
    <div class="tech-card <?= $isBusy ? '' : '' ?>">
        <div class="tech-avatar"><?= $init ?></div>
        <div class="tech-info">
            <div class="tech-name"><?= htmlspecialchars($t['name']) ?></div>
            <div class="tech-cat"><?= htmlspecialchars($t['category'] ?? '') ?> · <?= htmlspecialchars($t['city'] ?? '') ?></div>
            <div class="tech-rating">
                <?php for($s=1;$s<=5;$s++): ?>
                    <i class="fa-solid fa-star" style="color:<?= $s<=$t['rating']?'var(--yellow)':'#e2e8f0' ?>;font-size:11px;"></i>
                <?php endfor; ?>
                <span><?= number_format($t['rating'],1) ?></span>
                <small>(<?= number_format($t['total_jobs']) ?> jobs)</small>
            </div>
        </div>
        <div class="tech-right">
            <div class="tech-rate">₹<?= number_format($_SESSION['booking']['amount'] ?? 0) ?></div>
            <div class="tech-jobs" style="color:<?= $t['availability']==='available'?'var(--green)':'var(--orange)' ?>;">
                <?= ucfirst($t['availability']) ?>
            </div>
            <?php if (!$isBusy): ?>
            <form method="POST" style="margin-top:8px;">
                <input type="hidden" name="technician_id" value="<?= $t['tech_id'] ?>">
                <input type="hidden" name="tech_name"     value="<?= htmlspecialchars($t['name']) ?>">
                <button type="submit" class="btn-book">Book</button>
            </form>
            <?php else: ?>
            <div style="margin-top:8px;font-size:11px;color:var(--red);font-weight:600;">Fully Booked</div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <?php endif; ?>

</div>

<!-- Bottom Nav -->
<nav class="bottom-nav">
    <a href="/kwiker/seeker/dashboard.php"        class="bottom-nav-item"><i class="fa-solid fa-house"></i>Home</a>
    <a href="/kwiker/seeker/book/step1-appliance.php" class="bottom-nav-item active"><i class="fa-solid fa-plus-circle"></i>Book</a>
    <a href="/kwiker/seeker/bookings.php"          class="bottom-nav-item"><i class="fa-solid fa-calendar-check"></i>Bookings</a>
    <a href="/kwiker/seeker/profile.php"           class="bottom-nav-item"><i class="fa-regular fa-user"></i>Profile</a>
</nav>

</body>
</html>
