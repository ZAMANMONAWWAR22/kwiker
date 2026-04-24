<?php
require_once '../config/auth.php';
requireTechnician();
require_once '../config/db.php';

$techId = (int)($_SESSION['profile_id'] ?? 0);
$userId = (int)($_SESSION['auth_id']    ?? 0);

/* ── Mark all read ──────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_all_read') {
    $pdo->prepare('UPDATE notifications SET is_read=1 WHERE user_id=?')->execute([$userId]);
    header('Location: /kwiker/technician/notifications.php');
    exit;
}

/* ── Mark single read ───────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'mark_read') {
    $nid = (int)($_POST['notif_id'] ?? 0);
    if ($nid) {
        $pdo->prepare('UPDATE notifications SET is_read=1 WHERE id=? AND user_id=?')->execute([$nid, $userId]);
    }
    header('Location: /kwiker/technician/notifications.php');
    exit;
}

/* ── Load notifications ─────────────────────────────────────── */
$notifs = $pdo->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 50");
$notifs->execute([$userId]);
$notifs = $notifs->fetchAll();

$unread = array_filter($notifs, fn($n) => !$n['is_read']);

$iconMap = [
    'booking' => ['fa-calendar-check',    'booking'],
    'payment' => ['fa-indian-rupee-sign',  'payment'],
    'review'  => ['fa-star',              'review'],
    'system'  => ['fa-circle-info',       'system'],
];

function timeAgo(string $dt): string {
    $diff = time() - strtotime($dt);
    if ($diff <   60) return 'Just now';
    if ($diff < 3600) return round($diff/60)  . 'm ago';
    if ($diff < 86400)return round($diff/3600) . 'h ago';
    return date('d M', strtotime($dt));
}

$activePage = 'notifications';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>Notifications – Kwiker</title>
    <link rel="stylesheet" href="/kwiker/assets/css/technician.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

<!-- App Bar -->
<div class="app-bar">
    <div class="app-bar-row">
        <a href="/kwiker/technician/dashboard.php" class="icon-btn" style="background:rgba(255,255,255,0.15);">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div style="flex:1;text-align:center;">
            <div class="app-bar-name" style="font-size:16px;">Notifications</div>
            <?php if (count($unread) > 0): ?>
            <div style="font-size:11px;color:rgba(255,255,255,0.7);"><?= count($unread) ?> unread</div>
            <?php endif; ?>
        </div>
        <?php if (count($unread) > 0): ?>
        <form method="POST" style="display:inline;">
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" style="background:rgba(255,255,255,0.15);border:none;color:white;border-radius:8px;padding:6px 10px;font-size:11.5px;font-weight:600;cursor:pointer;font-family:inherit;">
                Mark all read
            </button>
        </form>
        <?php else: ?>
        <div style="width:36px;"></div>
        <?php endif; ?>
    </div>
</div>

<div class="page-content" style="padding-bottom:90px;padding-top:14px;">

    <?php if (empty($notifs)): ?>
    <div style="text-align:center;padding:48px 20px;color:var(--muted);">
        <i class="fa-regular fa-bell-slash" style="font-size:40px;opacity:0.3;display:block;margin-bottom:12px;"></i>
        <p style="font-size:14px;font-weight:600;">No notifications yet</p>
        <p style="font-size:12.5px;margin-top:4px;">Booking alerts and updates will appear here.</p>
    </div>
    <?php else: ?>

    <div class="notif-list">
        <?php foreach ($notifs as $n):
            [$icon, $typeClass] = $iconMap[$n['type']] ?? ['fa-circle-info', 'system'];
        ?>
        <div class="notif-item <?= !$n['is_read'] ? 'unread' : '' ?>">
            <div class="notif-icon-wrap <?= $typeClass ?>">
                <i class="fa-solid <?= $icon ?>"></i>
            </div>
            <div class="notif-body">
                <div class="notif-title"><?= htmlspecialchars($n['title']) ?></div>
                <?php if ($n['body']): ?>
                <div class="notif-text"><?= htmlspecialchars($n['body']) ?></div>
                <?php endif; ?>
                <div class="notif-time"><?= timeAgo($n['created_at']) ?></div>
            </div>
            <?php if (!$n['is_read']): ?>
            <form method="POST" style="display:flex;align-items:center;">
                <input type="hidden" name="action"   value="mark_read">
                <input type="hidden" name="notif_id" value="<?= $n['id'] ?>">
                <button type="submit" style="background:none;border:none;cursor:pointer;color:var(--muted);padding:4px;" title="Mark read">
                    <i class="fa-solid fa-circle" style="font-size:8px;color:var(--accent);"></i>
                </button>
            </form>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <?php endif; ?>

</div>

<!-- Bottom Nav -->
<nav class="bottom-nav">
    <a href="/kwiker/technician/dashboard.php"    class="bottom-nav-item"><i class="fa-solid fa-house"></i>Home</a>
    <a href="/kwiker/technician/jobs.php"          class="bottom-nav-item"><i class="fa-solid fa-briefcase"></i>My Jobs</a>
    <a href="/kwiker/technician/earnings.php"      class="bottom-nav-item"><i class="fa-solid fa-indian-rupee-sign"></i>Earnings</a>
    <a href="/kwiker/technician/notifications.php" class="bottom-nav-item active"><i class="fa-regular fa-bell"></i>Alerts</a>
    <a href="/kwiker/technician/profile.php"       class="bottom-nav-item"><i class="fa-regular fa-user"></i>Profile</a>
</nav>

</body>
</html>
