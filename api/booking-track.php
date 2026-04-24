<?php
/**
 * GET /api/booking-track.php?booking_no=KWK...
 * Returns: booking details + 5-step timeline + technician info
 */
require_once '../config/auth.php';
require_once '../config/db.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorised']);
    exit;
}

$bookingNo = trim($_GET['booking_no'] ?? '');
if (!$bookingNo) {
    http_response_code(400);
    echo json_encode(['error' => 'booking_no is required']);
    exit;
}

// Load booking — seekers may only see their own
$role = currentRole();
$userId = (int)$_SESSION['auth_id'];

$sql = "
    SELECT b.*,
           s.name AS service_name, sc.name AS category_name,
           tu.name AS tech_name, t.phone AS tech_phone_raw,
           tu.phone AS tech_phone, t.rating AS tech_rating,
           t.total_jobs AS tech_jobs, t.city AS tech_city
    FROM   bookings b
    JOIN   services s  ON b.service_id  = s.id
    JOIN   service_categories sc ON s.category_id = sc.id
    LEFT   JOIN technicians t ON b.technician_id = t.id
    LEFT   JOIN users tu      ON t.user_id       = tu.id
";

if ($role === 'seeker') {
    // Only own bookings
    $seekerStmt = $pdo->prepare('SELECT id FROM seeks WHERE user_id=?');
    $seekerStmt->execute([$userId]);
    $seekerId = (int)$seekerStmt->fetchColumn();
    $sql .= " WHERE b.booking_no = ? AND b.seeker_id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$bookingNo, $seekerId]);
} elseif ($role === 'technician') {
    $techId = (int)($_SESSION['profile_id'] ?? 0);
    $sql .= " WHERE b.booking_no = ? AND b.technician_id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$bookingNo, $techId]);
} else {
    // Admin can see all
    $sql .= " WHERE b.booking_no = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$bookingNo]);
}

$booking = $stmt->fetch();
if (!$booking) {
    http_response_code(404);
    echo json_encode(['error' => 'Booking not found']);
    exit;
}

// Load timeline
$tlStmt = $pdo->prepare("SELECT status, created_at FROM booking_timeline WHERE booking_id=? ORDER BY created_at ASC");
$tlStmt->execute([$booking['id']]);
$tlRows = $tlStmt->fetchAll();

// Build timeline map: status → earliest timestamp
$tlMap = [];
foreach ($tlRows as $row) {
    if (!isset($tlMap[$row['status']])) {
        $tlMap[$row['status']] = $row['created_at'];
    }
}

// 5-step progression
$hasTech = !empty($booking['technician_id']);
$steps = [
    [
        'key'   => 'confirmed',
        'label' => 'Booking Confirmed',
        'done'  => true,
        'time'  => $tlMap['pending'] ?? null,
    ],
    [
        'key'   => 'assigned',
        'label' => 'Technician Assigned',
        'done'  => $hasTech,
        'time'  => $hasTech ? ($tlMap['pending'] ?? null) : null,
    ],
    [
        'key'   => 'on_the_way',
        'label' => 'On the Way',
        'done'  => in_array($booking['status'], ['in_progress', 'completed']),
        'time'  => $tlMap['in_progress'] ?? null,
    ],
    [
        'key'   => 'in_progress',
        'label' => 'Work in Progress',
        'done'  => in_array($booking['status'], ['in_progress', 'completed']),
        'time'  => $tlMap['in_progress'] ?? null,
    ],
    [
        'key'   => 'completed',
        'label' => 'Completed',
        'done'  => $booking['status'] === 'completed',
        'time'  => $tlMap['completed'] ?? null,
    ],
];

// Determine active step (first not-done)
$activeStep = null;
foreach ($steps as $i => $step) {
    if (!$step['done']) {
        $activeStep = $i;
        break;
    }
}
if ($activeStep === null) $activeStep = count($steps) - 1; // all done

$tech = null;
if ($hasTech) {
    $tech = [
        'id'         => (int)$booking['technician_id'],
        'name'       => $booking['tech_name'],
        'phone'      => $booking['tech_phone'],
        'rating'     => (float)$booking['tech_rating'],
        'total_jobs' => (int)$booking['tech_jobs'],
        'city'       => $booking['tech_city'],
    ];
}

echo json_encode([
    'booking' => [
        'id'           => (int)$booking['id'],
        'booking_no'   => $booking['booking_no'],
        'status'       => $booking['status'],
        'service_name' => $booking['service_name'],
        'category'     => $booking['category_name'],
        'scheduled_at' => $booking['scheduled_at'],
        'amount'       => (float)$booking['amount'],
        'payment_mode' => $booking['payment_mode'],
        'notes'        => $booking['notes'],
        'completed_at' => $booking['completed_at'] ?? null,
    ],
    'technician'  => $tech,
    'steps'       => $steps,
    'active_step' => $activeStep,
]);
