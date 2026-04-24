<?php
require_once '../config/auth.php';
requireTechnician();
require_once '../config/db.php';

$techId = (int)($_SESSION['profile_id'] ?? 0);
$userId = (int)($_SESSION['auth_id']    ?? 0);

$bookingNo = trim($_GET['booking_no'] ?? '');
if (!$bookingNo) { header('Location: /kwiker/technician/jobs.php'); exit; }

/* ── Load booking ──────────────────────────────────────────────── */
$bStmt = $pdo->prepare("
    SELECT b.*, su.name AS seeker_name, su.phone AS seeker_phone,
           sk.address AS seeker_address, sk.city AS seeker_city,
           s.name AS service_name, sc.name AS cat_name
    FROM   bookings b
    JOIN   seeks sk  ON b.seeker_id   = sk.id
    JOIN   users su  ON sk.user_id    = su.id
    JOIN   services s ON b.service_id = s.id
    JOIN   service_categories sc ON s.category_id = sc.id
    WHERE  b.booking_no=? AND b.technician_id=? AND b.status='in_progress'
");
$bStmt->execute([$bookingNo, $techId]);
$booking = $bStmt->fetch();

if (!$booking) {
    // Maybe already completed or not started
    header("Location: /kwiker/technician/job-detail.php?booking_no=" . urlencode($bookingNo));
    exit;
}

/* ── POST: complete job ──────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'complete_job') {

    $pdo->beginTransaction();
    try {
        // Mark completed
        $pdo->prepare("UPDATE bookings SET status='completed', completed_at=NOW(), updated_at=NOW() WHERE id=?")
            ->execute([$booking['id']]);

        // Timeline
        $pdo->prepare("INSERT INTO booking_timeline (booking_id, status, changed_by_user_id) VALUES (?,?,?)")
            ->execute([$booking['id'], 'completed', $userId]);

        // Earnings (15% platform, 85% payout)
        $fee    = round($booking['amount'] * 0.15, 2);
        $payout = round($booking['amount'] * 0.85, 2);
        $pdo->prepare("INSERT IGNORE INTO earnings (booking_id, total_amount, platform_fee, technician_payout, payment_mode) VALUES (?,?,?,?,?)")
            ->execute([$booking['id'], $booking['amount'], $fee, $payout, $booking['payment_mode']]);

        // Update technician stats
        $pdo->prepare("UPDATE technicians SET total_jobs = total_jobs + 1, total_earnings = total_earnings + ? WHERE id=?")
            ->execute([$payout, $techId]);

        // Notify seeker
        $pdo->prepare("INSERT INTO notifications (user_id, title, body, type, reference_id)
                        SELECT sk.user_id, 'Job Completed!',
                               CONCAT('Your service for booking #', b.booking_no, ' has been completed. Please rate the service.'),
                               'booking', b.id
                        FROM bookings b JOIN seeks sk ON b.seeker_id=sk.id WHERE b.id=?")
            ->execute([$booking['id']]);

        $pdo->commit();

        header("Location: /kwiker/technician/job-detail.php?booking_no=" . urlencode($bookingNo) . "&completed=1");
        exit;

    } catch (Exception $e) {
        $pdo->rollBack();
        $error = 'Failed to complete job. Please try again.';
    }
}

/* ── Timer start time from booking_timeline ──────────────────────── */
$tlStmt = $pdo->prepare("SELECT created_at FROM booking_timeline WHERE booking_id=? AND status='in_progress' ORDER BY created_at ASC LIMIT 1");
$tlStmt->execute([$booking['id']]);
$startedAt = $tlStmt->fetchColumn() ?: $booking['updated_at'];
$startTs   = strtotime($startedAt);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>Job In Progress – Kwiker</title>
    <link rel="stylesheet" href="/kwiker/assets/css/technician.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

<!-- App Bar -->
<div class="app-bar">
    <div class="app-bar-row">
        <a href="/kwiker/technician/job-detail.php?booking_no=<?= urlencode($bookingNo) ?>" class="icon-btn" style="background:rgba(255,255,255,0.15);">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div style="flex:1;text-align:center;">
            <div class="app-bar-name" style="font-size:15px;">Job In Progress</div>
            <div style="font-size:11px;color:rgba(255,255,255,0.7);margin-top:1px;">#<?= htmlspecialchars($booking['booking_no']) ?></div>
        </div>
        <span class="badge badge-in_progress" style="font-size:11px;">Live</span>
    </div>
</div>

<div class="page-content" style="padding-bottom:120px;">

    <?php if (!empty($error)): ?>
    <div style="background:#fee2e2;color:var(--red);border-radius:10px;padding:12px 14px;font-size:13px;font-weight:600;margin-bottom:14px;display:flex;gap:8px;">
        <i class="fa-solid fa-circle-exclamation"></i><?= htmlspecialchars($error) ?>
    </div>
    <?php endif; ?>

    <!-- Live Timer -->
    <div class="timer-card">
        <div class="timer-label">Time Elapsed</div>
        <div class="timer-display" id="timerDisplay">00:00:00</div>
        <div class="timer-sub">Job started at <?= date('h:i A', $startTs) ?></div>
    </div>

    <!-- Customer -->
    <div class="detail-section" style="margin-bottom:14px;">
        <div class="detail-section-title">Customer</div>
        <div class="customer-card">
            <div class="customer-avatar">
                <?php
                $p = explode(' ', trim($booking['seeker_name']));
                echo strtoupper(substr($p[0],0,1)) . (isset($p[1])?strtoupper(substr($p[1],0,1)):'');
                ?>
            </div>
            <div>
                <div class="customer-name"><?= htmlspecialchars($booking['seeker_name']) ?></div>
                <div class="customer-phone"><?= htmlspecialchars($booking['seeker_phone']) ?></div>
            </div>
            <a href="tel:<?= preg_replace('/\D/','',$booking['seeker_phone']) ?>" class="call-btn">
                <i class="fa-solid fa-phone"></i>
            </a>
        </div>
    </div>

    <!-- Job Summary -->
    <div class="detail-section" style="margin-bottom:14px;">
        <div class="detail-section-title">Job Summary</div>
        <div class="detail-row">
            <span class="detail-label">Service</span>
            <span class="detail-value"><?= htmlspecialchars($booking['service_name']) ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Address</span>
            <span class="detail-value"><?= htmlspecialchars($booking['seeker_address'] ?: $booking['seeker_city'] ?: '—') ?></span>
        </div>
        <div class="detail-row" style="border-bottom:none;">
            <span class="detail-label">Payment</span>
            <span class="detail-value" style="font-size:17px;font-weight:800;color:var(--text);">₹<?= number_format($booking['amount']) ?></span>
        </div>
    </div>

    <!-- Payout info -->
    <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:12px 14px;margin-bottom:4px;font-size:12.5px;color:#15803d;display:flex;gap:8px;align-items:center;">
        <i class="fa-solid fa-circle-info" style="flex-shrink:0;"></i>
        Your payout for this job: <strong>₹<?= number_format(round($booking['amount'] * 0.85)) ?></strong> (85% of total)
    </div>

</div>

<!-- Complete Job Button -->
<div style="position:fixed;bottom:0;left:50%;transform:translateX(-50%);width:100%;max-width:480px;padding:16px 20px;background:white;border-top:1px solid var(--border);z-index:100;">
    <form method="POST" onsubmit="return confirm('Mark this job as completed?')">
        <input type="hidden" name="action" value="complete_job">
        <button type="submit" class="btn-success">
            <i class="fa-solid fa-circle-check"></i> Complete Job
        </button>
    </form>
</div>

<script>
const startTs  = <?= $startTs ?>;

function pad(n) { return String(n).padStart(2, '0'); }

function updateTimer() {
    const elapsed = Math.floor(Date.now() / 1000) - startTs;
    const h = Math.floor(elapsed / 3600);
    const m = Math.floor((elapsed % 3600) / 60);
    const s = elapsed % 60;
    document.getElementById('timerDisplay').textContent = pad(h) + ':' + pad(m) + ':' + pad(s);
}

updateTimer();
setInterval(updateTimer, 1000);
</script>
</body>
</html>
