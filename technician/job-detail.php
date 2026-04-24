<?php
require_once '../config/auth.php';
requireTechnician();
require_once '../config/db.php';

$techId = (int)($_SESSION['profile_id'] ?? 0);
$userId = (int)($_SESSION['auth_id']    ?? 0);

$bookingNo = trim($_GET['booking_no'] ?? '');
if (!$bookingNo) { header('Location: /kwiker/technician/jobs.php'); exit; }

/* ── Load booking (must belong to this technician) ────────────── */
$bStmt = $pdo->prepare("
    SELECT b.*, su.name AS seeker_name, su.phone AS seeker_phone,
           sk.city AS seeker_city, sk.address AS seeker_address,
           s.name AS service_name, s.description AS service_desc,
           sc.name AS cat_name, sc.icon, sc.color_hex
    FROM   bookings b
    JOIN   seeks sk  ON b.seeker_id   = sk.id
    JOIN   users su  ON sk.user_id    = su.id
    JOIN   services s ON b.service_id = s.id
    JOIN   service_categories sc ON s.category_id = sc.id
    WHERE  b.booking_no = ? AND b.technician_id = ?
");
$bStmt->execute([$bookingNo, $techId]);
$booking = $bStmt->fetch();
if (!$booking) { header('Location: /kwiker/technician/jobs.php'); exit; }

$flash = '';

/* ── POST: start job ─────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'start_job' && $booking['status'] === 'pending') {
        $pdo->prepare("UPDATE bookings SET status='in_progress', updated_at=NOW() WHERE id=?")
            ->execute([$booking['id']]);
        $pdo->prepare("INSERT INTO booking_timeline (booking_id, status, changed_by_user_id) VALUES (?,?,?)")
            ->execute([$booking['id'], 'in_progress', $userId]);

        // Notify seeker
        $pdo->prepare("INSERT INTO notifications (user_id, title, body, type, reference_id)
                        SELECT sk.user_id, 'Technician On the Way',
                               CONCAT('Your technician is on the way for booking #', b.booking_no),
                               'booking', b.id
                        FROM bookings b JOIN seeks sk ON b.seeker_id=sk.id WHERE b.id=?")
            ->execute([$booking['id']]);

        header("Location: /kwiker/technician/job-inprogress.php?booking_no=" . urlencode($bookingNo));
        exit;
    }

    if ($action === 'reschedule') {
        // Placeholder – redirect back with flash
        $flash = 'Reschedule request noted. Customer will be notified.';
    }

    // Reload booking after action
    $bStmt->execute([$bookingNo, $techId]);
    $booking = $bStmt->fetch();
}

$statusLabels  = ['pending'=>'New','in_progress'=>'In Progress','completed'=>'Completed','cancelled'=>'Cancelled'];
$statusClasses = ['pending'=>'badge-pending','in_progress'=>'badge-in_progress','completed'=>'badge-completed','cancelled'=>'badge-cancelled'];

function initials(string $n): string {
    $p = explode(' ', trim($n));
    $i = strtoupper(substr($p[0],0,1));
    if (isset($p[1])) $i .= strtoupper(substr($p[1],0,1));
    return $i;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>Job Detail – Kwiker</title>
    <link rel="stylesheet" href="/kwiker/assets/css/technician.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        #signaturePad { touch-action: none; cursor: crosshair; background: #fafafa; display: block; width: 100%; }
    </style>
</head>
<body>

<!-- App Bar -->
<div class="app-bar">
    <div class="app-bar-row">
        <a href="/kwiker/technician/jobs.php" class="icon-btn" style="background:rgba(255,255,255,0.15);">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div style="flex:1;text-align:center;">
            <div class="app-bar-name" style="font-size:15px;">Job Details</div>
            <div style="font-size:11px;color:rgba(255,255,255,0.7);margin-top:1px;">#<?= htmlspecialchars($booking['booking_no']) ?></div>
        </div>
        <span class="badge <?= $statusClasses[$booking['status']] ?>" style="font-size:11px;"><?= $statusLabels[$booking['status']] ?></span>
    </div>
</div>

<div class="page-content" style="padding-bottom:<?= $booking['status']==='pending'?'120':'20' ?>px;">

    <?php if ($flash): ?>
    <div style="background:#dcfce7;border-left:4px solid var(--green);border-radius:10px;padding:12px 14px;font-size:13px;font-weight:600;color:#15803d;margin-bottom:14px;display:flex;gap:8px;align-items:center;">
        <i class="fa-solid fa-check-circle"></i><?= htmlspecialchars($flash) ?>
    </div>
    <?php endif; ?>

    <!-- Customer -->
    <div class="detail-section">
        <div class="detail-section-title">Customer</div>
        <div class="customer-card">
            <div class="customer-avatar"><?= initials($booking['seeker_name']) ?></div>
            <div>
                <div class="customer-name"><?= htmlspecialchars($booking['seeker_name']) ?></div>
                <div class="customer-phone"><?= htmlspecialchars($booking['seeker_phone']) ?></div>
            </div>
            <a href="tel:<?= preg_replace('/\D/','',$booking['seeker_phone']) ?>" class="call-btn" title="Call Customer">
                <i class="fa-solid fa-phone"></i>
            </a>
        </div>
    </div>

    <!-- Service Details -->
    <div class="detail-section">
        <div class="detail-section-title">Service Details</div>
        <div class="detail-row">
            <span class="detail-label">Category</span>
            <span class="detail-value"><?= htmlspecialchars($booking['cat_name']) ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Service</span>
            <span class="detail-value"><?= htmlspecialchars($booking['service_name']) ?></span>
        </div>
        <?php if ($booking['notes']): ?>
        <div class="detail-row">
            <span class="detail-label">Description</span>
            <span class="detail-value" style="font-weight:400;color:var(--muted);"><?= htmlspecialchars($booking['notes']) ?></span>
        </div>
        <?php endif; ?>
        <div class="detail-row">
            <span class="detail-label">Date &amp; Time</span>
            <span class="detail-value">
                <?= $booking['scheduled_at'] ? date('d M Y', strtotime($booking['scheduled_at'])) : '—' ?><br>
                <span style="font-weight:400;color:var(--muted);"><?= $booking['scheduled_at'] ? date('h:i A', strtotime($booking['scheduled_at'])) : '' ?></span>
            </span>
        </div>
    </div>

    <!-- Address + Payment -->
    <div class="detail-section">
        <div class="detail-section-title">Location &amp; Payment</div>
        <div class="detail-row">
            <span class="detail-label">Address</span>
            <span class="detail-value"><?= htmlspecialchars($booking['seeker_address'] ?: ($booking['seeker_city'] ?: '—')) ?></span>
        </div>
        <div class="detail-row">
            <span class="detail-label">Order Amount</span>
            <span class="detail-value" style="font-size:16px;font-weight:800;color:var(--text);">₹<?= number_format($booking['amount']) ?></span>
        </div>
        <div class="detail-row" style="border-bottom:none;">
            <span class="detail-label">Payment Mode</span>
            <span class="detail-value" style="text-transform:uppercase;"><?= $booking['payment_mode'] ?></span>
        </div>
    </div>

    <!-- Signature Pad (only for pending jobs) -->
    <?php if ($booking['status'] === 'pending'): ?>
    <div class="detail-section">
        <div class="detail-section-title">Customer Signature</div>
        <p style="font-size:12px;color:var(--muted);margin-bottom:10px;">Ask the customer to sign before starting the job.</p>
        <div class="signature-pad-wrapper" id="sigWrapper">
            <canvas id="signaturePad" height="120"></canvas>
            <div class="signature-placeholder" id="sigPlaceholder">Sign here</div>
        </div>
        <div class="signature-actions">
            <button type="button" class="btn-clear-sig" onclick="clearSig()">
                <i class="fa-solid fa-eraser"></i> Clear
            </button>
        </div>
    </div>
    <?php endif; ?>

    <!-- Completed / Cancelled state -->
    <?php if ($booking['status'] === 'completed'): ?>
    <div style="text-align:center;padding:16px 0;color:var(--green);">
        <i class="fa-solid fa-circle-check" style="font-size:48px;display:block;margin-bottom:8px;"></i>
        <div style="font-weight:700;font-size:15px;">Job Completed</div>
        <div style="font-size:12.5px;color:var(--muted);margin-top:4px;"><?= $booking['completed_at'] ? date('d M Y, h:i A', strtotime($booking['completed_at'])) : '' ?></div>
    </div>
    <?php endif; ?>

    <?php if ($booking['status'] === 'in_progress'): ?>
    <a href="/kwiker/technician/job-inprogress.php?booking_no=<?= urlencode($bookingNo) ?>" class="btn-primary" style="display:flex;margin-top:4px;">
        <i class="fa-solid fa-bolt"></i> Continue Job (In Progress)
    </a>
    <?php endif; ?>

</div>

<!-- Action Buttons (only for pending) -->
<?php if ($booking['status'] === 'pending'): ?>
<div style="position:fixed;bottom:0;left:50%;transform:translateX(-50%);width:100%;max-width:480px;padding:16px 20px;background:white;border-top:1px solid var(--border);z-index:100;">
    <div class="btn-group">
        <form method="POST">
            <input type="hidden" name="action" value="start_job">
            <button type="submit" class="btn-primary">
                <i class="fa-solid fa-play"></i> Start Job
            </button>
        </form>
        <form method="POST">
            <input type="hidden" name="action" value="reschedule">
            <button type="submit" class="btn-outline">
                <i class="fa-solid fa-calendar-plus"></i> Reschedule
            </button>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
(function () {
    const canvas = document.getElementById('signaturePad');
    if (!canvas) return;

    const ctx       = canvas.getContext('2d');
    const wrapper   = document.getElementById('sigWrapper');
    const placeholder = document.getElementById('sigPlaceholder');
    let   drawing   = false;
    let   hasSig    = false;

    function resize() {
        const w = wrapper.clientWidth;
        canvas.width  = w;
        canvas.height = 120;
    }
    resize();
    window.addEventListener('resize', resize);

    function pos(e) {
        const r = canvas.getBoundingClientRect();
        if (e.touches) return { x: e.touches[0].clientX - r.left, y: e.touches[0].clientY - r.top };
        return { x: e.clientX - r.left, y: e.clientY - r.top };
    }

    function start(e) {
        e.preventDefault();
        drawing = true;
        hasSig  = true;
        placeholder.style.display = 'none';
        const p = pos(e);
        ctx.beginPath();
        ctx.moveTo(p.x, p.y);
    }

    function draw(e) {
        if (!drawing) return;
        e.preventDefault();
        const p = pos(e);
        ctx.lineTo(p.x, p.y);
        ctx.strokeStyle = '#1e40af';
        ctx.lineWidth   = 2.5;
        ctx.lineCap     = 'round';
        ctx.lineJoin    = 'round';
        ctx.stroke();
    }

    function stop() { drawing = false; }

    canvas.addEventListener('mousedown',  start, { passive: false });
    canvas.addEventListener('mousemove',  draw,  { passive: false });
    canvas.addEventListener('mouseup',    stop);
    canvas.addEventListener('touchstart', start, { passive: false });
    canvas.addEventListener('touchmove',  draw,  { passive: false });
    canvas.addEventListener('touchend',   stop);

    window.clearSig = function () {
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        hasSig = false;
        placeholder.style.display = '';
    };
})();
</script>
</body>
</html>
