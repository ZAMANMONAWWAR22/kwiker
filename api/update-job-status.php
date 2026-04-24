<?php
/**
 * POST /api/update-job-status.php
 * Body (JSON or form): booking_id, status
 * Allowed transitions depend on caller role:
 *   technician → in_progress, completed
 *   admin      → any status
 * Returns: { success, new_status }
 */
require_once '../config/auth.php';
require_once '../config/db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorised']);
    exit;
}

$role = currentRole();
if (!in_array($role, ['admin', 'technician'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Forbidden']);
    exit;
}

$raw   = file_get_contents('php://input');
$input = ($raw && ($d = json_decode($raw, true))) ? $d : $_POST;

$bookingId = (int)($input['booking_id'] ?? 0);
$newStatus = trim($input['status']      ?? '');

$allowed = ['pending', 'in_progress', 'completed', 'cancelled'];
if (!$bookingId || !in_array($newStatus, $allowed)) {
    http_response_code(400);
    echo json_encode(['error' => 'booking_id and a valid status are required']);
    exit;
}

// Load booking
$bStmt = $pdo->prepare('SELECT * FROM bookings WHERE id = ?');
$bStmt->execute([$bookingId]);
$booking = $bStmt->fetch();

if (!$booking) {
    http_response_code(404);
    echo json_encode(['error' => 'Booking not found']);
    exit;
}

// Technicians may only update their own bookings
if ($role === 'technician') {
    $techId = (int)($_SESSION['profile_id'] ?? 0);
    if ((int)$booking['technician_id'] !== $techId) {
        http_response_code(403);
        echo json_encode(['error' => 'You do not own this booking']);
        exit;
    }
    // Restrict allowed transitions for technicians
    $techAllowed = ['in_progress', 'completed'];
    if (!in_array($newStatus, $techAllowed)) {
        http_response_code(403);
        echo json_encode(['error' => 'Technicians can only set in_progress or completed']);
        exit;
    }
}

$pdo->beginTransaction();
try {
    // Update booking
    $pdo->prepare("UPDATE bookings SET status=?, updated_at=NOW() WHERE id=?")
        ->execute([$newStatus, $bookingId]);

    // Timeline row
    $pdo->prepare("INSERT INTO booking_timeline (booking_id, status, changed_by_user_id) VALUES (?,?,?)")
        ->execute([$bookingId, $newStatus, $_SESSION['auth_id']]);

    // Status-specific side effects
    if ($newStatus === 'completed') {
        // Create earnings if not already present
        $fee    = round($booking['amount'] * 0.15, 2);
        $payout = round($booking['amount'] * 0.85, 2);
        $pdo->prepare("
            INSERT IGNORE INTO earnings
                (booking_id, total_amount, platform_fee, technician_payout, payment_mode)
            VALUES (?,?,?,?,?)
        ")->execute([$bookingId, $booking['amount'], $fee, $payout, $booking['payment_mode']]);

        if ($booking['technician_id']) {
            $pdo->prepare("UPDATE technicians SET total_jobs=total_jobs+1, total_earnings=total_earnings+? WHERE id=?")
                ->execute([$payout, $booking['technician_id']]);
        }

        // Notify seeker
        $pdo->prepare("
            INSERT INTO notifications (user_id, title, body, type, reference_id)
            SELECT sk.user_id,
                   'Job Completed',
                   CONCAT('Your booking #', b.booking_no, ' has been completed. Please leave a review!'),
                   'booking', b.id
            FROM bookings b JOIN seeks sk ON b.seeker_id=sk.id WHERE b.id=?
        ")->execute([$bookingId]);
    }

    if ($newStatus === 'in_progress') {
        // Notify seeker
        $pdo->prepare("
            INSERT INTO notifications (user_id, title, body, type, reference_id)
            SELECT sk.user_id,
                   'Technician On the Way',
                   CONCAT('Your technician is on the way for booking #', b.booking_no),
                   'booking', b.id
            FROM bookings b JOIN seeks sk ON b.seeker_id=sk.id WHERE b.id=?
        ")->execute([$bookingId]);
    }

    if ($newStatus === 'cancelled') {
        // Notify seeker
        $pdo->prepare("
            INSERT INTO notifications (user_id, title, body, type, reference_id)
            SELECT sk.user_id,
                   'Booking Cancelled',
                   CONCAT('Your booking #', b.booking_no, ' has been cancelled.'),
                   'booking', b.id
            FROM bookings b JOIN seeks sk ON b.seeker_id=sk.id WHERE b.id=?
        ")->execute([$bookingId]);
    }

    $pdo->commit();

    echo json_encode(['success' => true, 'new_status' => $newStatus, 'booking_id' => $bookingId]);

} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(['error' => 'Failed to update status. Please try again.']);
}
