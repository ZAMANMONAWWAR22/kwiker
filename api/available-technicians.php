<?php
/**
 * GET /api/available-technicians.php
 * Params: category_id, city, date (Y-m-d)
 * Returns: JSON array of available technicians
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

$categoryId = (int)($_GET['category_id'] ?? 0);
$city       = trim($_GET['city'] ?? '');
$date       = trim($_GET['date'] ?? '');

if (!$categoryId) {
    http_response_code(400);
    echo json_encode(['error' => 'category_id is required']);
    exit;
}

// Validate date
if ($date && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid date format. Use Y-m-d']);
    exit;
}

$sql = "
    SELECT t.id, u.name, t.city, t.rating, t.total_jobs,
           t.availability, t.hourly_rate,
           sc.name AS category_name
    FROM   technicians t
    JOIN   users u  ON t.user_id   = u.id
    JOIN   service_categories sc ON t.category_id = sc.id
    WHERE  u.status = 'active'
    AND    t.availability = 'available'
    AND    t.category_id  = ?
";
$params = [$categoryId];

if ($city !== '') {
    $sql    .= " AND t.city = ?";
    $params[] = $city;
}

// Exclude technicians already booked on requested date
if ($date !== '') {
    $sql .= "
    AND t.id NOT IN (
        SELECT b.technician_id
        FROM   bookings b
        WHERE  b.technician_id IS NOT NULL
        AND    DATE(b.scheduled_at) = ?
        AND    b.status IN ('pending','in_progress')
    )";
    $params[] = $date;
}

$sql .= " ORDER BY t.rating DESC, t.total_jobs DESC LIMIT 20";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$techs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Map to clean response
$result = array_map(fn($t) => [
    'id'            => (int)$t['id'],
    'name'          => $t['name'],
    'city'          => $t['city'],
    'rating'        => (float)$t['rating'],
    'total_jobs'    => (int)$t['total_jobs'],
    'availability'  => $t['availability'],
    'hourly_rate'   => $t['hourly_rate'] !== null ? (float)$t['hourly_rate'] : null,
    'category_name' => $t['category_name'],
], $techs);

echo json_encode(['technicians' => $result, 'count' => count($result)]);
