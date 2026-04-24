<?php
/**
 * POST /api/create-booking.php
 * Body (JSON or form): category_id, service_id, technician_id,
 *                      scheduled_at (Y-m-d H:i:s), amount,
 *                      payment_mode, notes (optional), coupon_code (optional)
 * Returns: { booking_no, booking_id }
 */
require_once '../config/auth.php';
require_once '../config/db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

if (!isLoggedIn() || currentRole() !== 'seeker') {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorised — seeker login required']);
    exit;
}

// Accept JSON body or form POST
$input = [];
$raw = file_get_contents('php://input');
if ($raw && ($decoded = json_decode($raw, true))) {
    $input = $decoded;
} else {
    $input = $_POST;
}

$serviceId    = (int)($input['service_id']    ?? 0);
$technicianId = (int)($input['technician_id'] ?? 0);
$scheduledAt  = trim($input['scheduled_at']   ?? '');
$amount       = (float)($input['amount']       ?? 0);
$paymentMode  = trim($input['payment_mode']    ?? 'cash');
$notes        = trim($input['notes']           ?? '');
$couponCode   = trim($input['coupon_code']     ?? '');

// Validate required fields
$errs = [];
if (!$serviceId)    $errs[] = 'service_id is required';
if (!$technicianId) $errs[] = 'technician_id is required';
if (!$scheduledAt)  $errs[] = 'scheduled_at is required';
if ($amount <= 0)   $errs[] = 'amount must be greater than 0';
if (!in_array($paymentMode, ['cash','online','upi','card'])) {
    $errs[] = 'Invalid payment_mode';
}

if ($errs) {
    http_response_code(422);
    echo json_encode(['errors' => $errs]);
    exit;
}

// Get seeker id for this session user
$seekerStmt = $pdo->prepare('SELECT id FROM seeks WHERE user_id = ?');
$seekerStmt->execute([$_SESSION['auth_id']]);
$seekerId = (int)$seekerStmt->fetchColumn();

if (!$seekerId) {
    http_response_code(400);
    echo json_encode(['error' => 'Seeker profile not found']);
    exit;
}

// Apply coupon if provided
$discount = 0;
if ($couponCode !== '') {
    $cpStmt = $pdo->prepare("
        SELECT id, discount_type, discount_value, min_order_value
        FROM   coupons
        WHERE  code = ? AND status = 'active'
        AND    (expires_at IS NULL OR expires_at >= NOW())
        AND    (usage_limit IS NULL OR used_count < usage_limit)
    ");
    $cpStmt->execute([$couponCode]);
    $coupon = $cpStmt->fetch();
    if ($coupon && $amount >= (float)$coupon['min_order_value']) {
        $discount = $coupon['discount_type'] === 'percent'
            ? round($amount * $coupon['discount_value'] / 100, 2)
            : (float)$coupon['discount_value'];
        $discount = min($discount, $amount);
    }
}

$finalAmount = $amount - $discount;

// Generate unique booking number
do {
    $bookingNo = 'KWK' . strtoupper(substr(md5(uniqid('', true)), 0, 8));
    $exists = (int)$pdo->prepare('SELECT COUNT(*) FROM bookings WHERE booking_no=?')
                       ->execute([$bookingNo]);
} while ($exists > 0);

$pdo->beginTransaction();
try {
    // Insert booking
    $ins = $pdo->prepare("
        INSERT INTO bookings
            (booking_no, seeker_id, technician_id, service_id,
             scheduled_at, amount, payment_mode, notes, status)
        VALUES (?,?,?,?,?,?,?,?,'pending')
    ");
    $ins->execute([
        $bookingNo, $seekerId, $technicianId, $serviceId,
        $scheduledAt, $finalAmount, $paymentMode, $notes ?: null,
    ]);
    $bookingId = (int)$pdo->lastInsertId();

    // Timeline: pending
    $pdo->prepare("INSERT INTO booking_timeline (booking_id, status, changed_by_user_id) VALUES (?,?,?)")
        ->execute([$bookingId, 'pending', $_SESSION['auth_id']]);

    // Notify technician
    $pdo->prepare("
        INSERT INTO notifications (user_id, title, body, type, reference_id)
        SELECT t.user_id,
               'New Booking Assigned',
               CONCAT('You have a new booking #', ?, '. Please check your jobs.'),
               'booking', ?
        FROM   technicians t WHERE t.id = ?
    ")->execute([$bookingNo, $bookingId, $technicianId]);

    // Increment coupon usage
    if (!empty($coupon)) {
        $pdo->prepare("UPDATE coupons SET used_count = used_count + 1 WHERE id = ?")
            ->execute([$coupon['id']]);
    }

    $pdo->commit();

    echo json_encode([
        'success'    => true,
        'booking_no' => $bookingNo,
        'booking_id' => $bookingId,
        'amount'     => $finalAmount,
        'discount'   => $discount,
    ]);

} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => 'Failed to create booking. Please try again.']);
}
