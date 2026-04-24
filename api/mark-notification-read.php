<?php
/**
 * POST /api/mark-notification-read.php
 * Body (JSON or form): notification_id  (int) — mark single notification read
 *                      OR all=1          — mark all notifications read for this user
 * Returns: { success, marked }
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

$userId = (int)$_SESSION['auth_id'];

$raw   = file_get_contents('php://input');
$input = ($raw && ($d = json_decode($raw, true))) ? $d : $_POST;

$notifId = (int)($input['notification_id'] ?? 0);
$all     = !empty($input['all']);

if (!$notifId && !$all) {
    http_response_code(400);
    echo json_encode(['error' => 'Provide notification_id or all=1']);
    exit;
}

if ($all) {
    $stmt = $pdo->prepare('UPDATE notifications SET is_read=1 WHERE user_id=? AND is_read=0');
    $stmt->execute([$userId]);
    echo json_encode(['success' => true, 'marked' => $stmt->rowCount(), 'scope' => 'all']);
    exit;
}

// Single notification — must belong to current user
$stmt = $pdo->prepare('UPDATE notifications SET is_read=1 WHERE id=? AND user_id=? AND is_read=0');
$stmt->execute([$notifId, $userId]);

if ($stmt->rowCount() === 0) {
    // Either not found, not owned, or already read — treat as success
    echo json_encode(['success' => true, 'marked' => 0]);
    exit;
}

echo json_encode(['success' => true, 'marked' => 1, 'notification_id' => $notifId]);
