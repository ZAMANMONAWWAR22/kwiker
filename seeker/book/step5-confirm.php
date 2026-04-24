<?php
require_once '../../config/auth.php';
requireSeeker();
require_once '../../config/db.php';

if (empty($_SESSION['booking']['technician_id'])) {
    header('Location: /kwiker/seeker/book/step4-technicians.php');
    exit;
}

$b = $_SESSION['booking'];

/* ── POST: create the booking ──────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm') {

    // Get seeker profile id
    $skStmt = $pdo->prepare('SELECT id FROM seeks WHERE user_id=?');
    $skStmt->execute([$_SESSION['auth_id']]);
    $seekerId = (int)$skStmt->fetchColumn();

    if (!$seekerId) { header('Location: /kwiker/seeker/dashboard.php'); exit; }

    // Generate unique booking number
    do {
        $bookingNo = 'KWK' . strtoupper(substr(md5(uniqid('',true)), 0, 7));
        $exists = $pdo->prepare('SELECT 1 FROM bookings WHERE booking_no=?');
        $exists->execute([$bookingNo]);
    } while ($exists->fetchColumn());

    // Scheduled datetime: date + slot start time
    $slotStartMap = ['09:00–11:00'=>'09:00','11:00–13:00'=>'11:00','13:00–15:00'=>'13:00','15:00–17:00'=>'15:00','17:00–19:00'=>'17:00'];
    $slotKey      = $b['time_slot'] ?? '09:00–11:00';
    $startTime    = $slotStartMap[$slotKey] ?? '09:00';
    $scheduledAt  = $b['date'] . ' ' . $startTime . ':00';

    // Get seeker city for booking
    $cityStmt = $pdo->prepare('SELECT city FROM seeks WHERE id=?');
    $cityStmt->execute([$seekerId]);
    $city = $cityStmt->fetchColumn() ?? '';

    // Insert booking
    $pdo->prepare("
        INSERT INTO bookings
            (booking_no, seeker_id, technician_id, service_id, status, amount, payment_mode, city, scheduled_at, notes)
        VALUES (?,?,?,?,?,?,?,?,?,?)
    ")->execute([
        $bookingNo,
        $seekerId,
        $b['technician_id'],
        $b['service_id'],
        'pending',
        $b['amount'],
        'cash',        // default; seeker can pay later
        $city,
        $scheduledAt,
        $b['issue_notes'] ?? null,
    ]);

    $newBookingId = (int)$pdo->lastInsertId();

    // booking_timeline: pending
    $pdo->prepare('INSERT INTO booking_timeline (booking_id, status, changed_by_user_id) VALUES (?,?,?)')
        ->execute([$newBookingId, 'pending', $_SESSION['auth_id']]);

    // Notification → technician
    $techUserStmt = $pdo->prepare('SELECT user_id FROM technicians WHERE id=?');
    $techUserStmt->execute([$b['technician_id']]);
    $techUserId = (int)$techUserStmt->fetchColumn();
    if ($techUserId) {
        $pdo->prepare("INSERT INTO notifications (user_id, title, body, type, reference_id) VALUES (?,?,?,?,?)")
            ->execute([$techUserId, 'New Booking Assigned', "Booking #$bookingNo – {$b['service_name']}", 'booking', $newBookingId]);
    }

    // Clear booking session
    unset($_SESSION['booking']);

    // Redirect to success
    header("Location: /kwiker/seeker/book/step5-confirm.php?booking_no=$bookingNo&success=1");
    exit;
}

/* ── GET: show success if just created ────────────────────────── */
$isSuccess   = isset($_GET['success']) && $_GET['success'] == '1';
$bookingNoGet = $_GET['booking_no'] ?? '';

if ($isSuccess && $bookingNoGet) {
    // Load the just-created booking
    $skStmt = $pdo->prepare('SELECT sk.id FROM seeks sk WHERE sk.user_id=?');
    $skStmt->execute([$_SESSION['auth_id']]);
    $seekerId = (int)$skStmt->fetchColumn();

    $bkStmt = $pdo->prepare("
        SELECT b.*, s.name AS service_name, sc.name AS cat_name,
               tu.name AS tech_name, t.rating AS tech_rating
        FROM   bookings b
        JOIN   services s ON b.service_id=s.id
        JOIN   service_categories sc ON s.category_id=sc.id
        LEFT JOIN technicians t ON b.technician_id=t.id
        LEFT JOIN users tu ON t.user_id=tu.id
        WHERE  b.booking_no=? AND b.seeker_id=?
    ");
    $bkStmt->execute([$bookingNoGet, $seekerId]);
    $createdBooking = $bkStmt->fetch();

    if (!$createdBooking) { header('Location: /kwiker/seeker/dashboard.php'); exit; }
}

/* ── GET: show confirmation summary ────────────────────────────── */
$slotLabels = [
    '09:00–11:00' => '9:00 AM – 11:00 AM',
    '11:00–13:00' => '11:00 AM – 1:00 PM',
    '13:00–15:00' => '1:00 PM – 3:00 PM',
    '15:00–17:00' => '3:00 PM – 5:00 PM',
    '17:00–19:00' => '5:00 PM – 7:00 PM',
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title><?= $isSuccess ? 'Booking Confirmed' : 'Confirm Booking' ?> – Kwiker</title>
    <link rel="stylesheet" href="/kwiker/assets/css/seeker.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

<?php if ($isSuccess && !empty($createdBooking)): ?>
<!-- ── SUCCESS SCREEN ────────────────────────────────────────── -->
<div class="app-bar">
    <div class="app-bar-row">
        <div style="flex:1;text-align:center;">
            <div class="app-bar-name" style="font-size:16px;">Booking Confirmed</div>
        </div>
    </div>
</div>

<div class="page-content">
    <div class="confirm-hero">
        <div class="confirm-icon"><i class="fa-solid fa-check"></i></div>
        <div class="confirm-title">Booking Confirmed!</div>
        <div class="confirm-sub">Your service request has been placed successfully.</div>
    </div>

    <div class="booking-detail-card">
        <div class="detail-row">
            <span class="detail-label">Booking #</span>
            <span class="detail-value" style="font-family:monospace;font-weight:800;color:var(--primary);">#<?= htmlspecialchars($createdBooking['booking_no']) ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Service</span>
            <span class="detail-value"><?= htmlspecialchars($createdBooking['service_name']) ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Technician</span>
            <span class="detail-value"><?= htmlspecialchars($createdBooking['tech_name'] ?? '—') ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Scheduled</span>
            <span class="detail-value"><?= date('D, d M Y', strtotime($createdBooking['scheduled_at'])) ?><br><?= date('h:i A', strtotime($createdBooking['scheduled_at'])) ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Amount</span>
            <span class="detail-value" style="color:var(--text);font-size:15px;font-weight:800;">₹<?= number_format($createdBooking['amount']) ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Payment</span>
            <span class="detail-value">Cash on Service</span>
        </div>
    </div>

    <div class="btn-group">
        <a href="/kwiker/seeker/track.php?booking_no=<?= urlencode($createdBooking['booking_no']) ?>" class="btn-primary">
            <i class="fa-solid fa-location-dot"></i> Track Booking
        </a>
        <a href="/kwiker/seeker/dashboard.php" class="btn-outline">
            <i class="fa-solid fa-house"></i> Back to Home
        </a>
    </div>
</div>

<?php else: ?>
<!-- ── CONFIRM SUMMARY SCREEN ─────────────────────────────────── -->
<div class="app-bar">
    <div class="app-bar-row">
        <a href="/kwiker/seeker/book/step4-technicians.php" class="icon-btn" style="background:rgba(255,255,255,0.15);">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div style="flex:1;text-align:center;">
            <div class="app-bar-name" style="font-size:15px;">Confirm Booking</div>
        </div>
        <div style="width:36px;"></div>
    </div>
</div>

<div class="step-indicator">
    <div class="step done"><div class="step-circle"><i class="fa-solid fa-check"></i></div><div class="step-label">Service</div></div>
    <div class="step done"><div class="step-circle"><i class="fa-solid fa-check"></i></div><div class="step-label">Date &amp; Time</div></div>
    <div class="step done"><div class="step-circle"><i class="fa-solid fa-check"></i></div><div class="step-label">Technician</div></div>
    <div class="step active"><div class="step-circle">4</div><div class="step-label">Confirm</div></div>
</div>

<div class="page-content" style="padding-bottom:120px;">
    <p style="font-size:13px;color:var(--muted);margin-bottom:16px;">Review your booking details before confirming.</p>

    <div class="booking-detail-card">
        <div class="detail-row">
            <span class="detail-label">Service</span>
            <span class="detail-value"><?= htmlspecialchars($b['service_name'] ?? '—') ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Description</span>
            <span class="detail-value"><?= $b['issue_notes'] ? htmlspecialchars(mb_strimwidth($b['issue_notes'],0,60,'…')) : 'No details' ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Date</span>
            <span class="detail-value"><?= date('D, d M Y', strtotime($b['date'] ?? 'now')) ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Time Slot</span>
            <span class="detail-value"><?= htmlspecialchars($slotLabels[$b['time_slot'] ?? ''] ?? $b['time_slot'] ?? '—') ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Technician</span>
            <span class="detail-value"><?= htmlspecialchars($b['tech_name'] ?? '—') ?></span>
        </div>
        <div class="detail-row" style="border-bottom:none;">
            <span class="detail-label" style="font-weight:700;">Total Amount</span>
            <span class="detail-value" style="font-size:17px;font-weight:800;color:var(--text);">₹<?= number_format($b['amount'] ?? 0) ?></span>
        </div>
    </div>

    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:12px 14px;margin-top:16px;font-size:12.5px;color:#15803d;display:flex;gap:8px;align-items:flex-start;">
        <i class="fa-solid fa-circle-info" style="margin-top:1px;flex-shrink:0;"></i>
        <span>Payment is collected by the technician after the service is completed.</span>
    </div>
</div>

<div style="position:fixed;bottom:0;left:50%;transform:translateX(-50%);width:100%;max-width:480px;padding:16px 20px;background:white;border-top:1px solid var(--border);z-index:100;">
    <form method="POST">
        <input type="hidden" name="action" value="confirm">
        <button type="submit" class="btn-primary">
            <i class="fa-solid fa-check"></i> Confirm Booking
        </button>
    </form>
</div>
<?php endif; ?>

</body>
</html>
