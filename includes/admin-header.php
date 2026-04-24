<?php
/**
 * Admin Top Header Include
 *
 * Variables expected from the calling page:
 *   $pageTitle   (string) — shown in the header bar, e.g. "Dashboard"
 *   $pageSubtitle (string, optional) — breadcrumb text below the title
 *
 * Requires $_SESSION to already be available in scope.
 */

$_hName  = htmlspecialchars($_SESSION['auth_name'] ?? 'Admin');
$_hInit  = (function(string $n): string {
    $p = explode(' ', trim($n));
    $i = strtoupper(substr($p[0], 0, 1));
    if (isset($p[1])) $i .= strtoupper(substr($p[1], 0, 1));
    return $i;
})($_SESSION['auth_name'] ?? 'A');

$_title    = htmlspecialchars($pageTitle    ?? 'Dashboard');
$_subtitle = htmlspecialchars($pageSubtitle ?? '');

// Unread notifications
$_hNotif = 0;
if (isset($pdo) && isset($_SESSION['auth_id'])) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$_SESSION['auth_id']]);
    $_hNotif = (int)$stmt->fetchColumn();
}
?>
<header class="top-header">
    <button class="hamburger" id="hamburger" aria-label="Toggle menu">
        <i class="fa-solid fa-bars"></i>
    </button>

    <div style="flex:1; min-width:0;">
        <div class="header-title"><?= $_title ?></div>
        <?php if ($_subtitle): ?>
            <div class="header-breadcrumb"><?= $_subtitle ?></div>
        <?php endif; ?>
    </div>

    <div class="header-actions">
        <button class="header-btn" title="Notifications" onclick="window.location='/kwiker/admin/notifications.php'" style="position:relative;">
            <i class="fa-regular fa-bell"></i>
            <?php if ($_hNotif > 0): ?>
                <span class="notif-dot"></span>
            <?php endif; ?>
        </button>
        <div class="header-avatar" title="<?= $_hName ?>"><?= $_hInit ?></div>
    </div>
</header>
