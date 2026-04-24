<?php
/**
 * Admin Sidebar Include
 *
 * Variables expected from the calling page:
 *   $currentPage  (string) — one of: dashboard, bookings, technicians, users,
 *                            services, earnings, coupons, reviews, reports, settings
 *
 * Requires $pdo (from config/db.php) and $_SESSION (from config/auth.php)
 * to already be available in scope.
 */

$_adminName  = htmlspecialchars($_SESSION['auth_name']  ?? 'Admin');
$_adminEmail = htmlspecialchars($_SESSION['auth_email'] ?? 'admin@kwiker.com');
$_adminInit  = (function(string $n): string {
    $p = explode(' ', trim($n));
    $i = strtoupper(substr($p[0], 0, 1));
    if (isset($p[1])) $i .= strtoupper(substr($p[1], 0, 1));
    return $i;
})($_SESSION['auth_name'] ?? 'A');

// Pending bookings count for badge
$_pendingCount = 0;
if (isset($pdo)) {
    $_pendingCount = (int)$pdo->query('SELECT COUNT(*) FROM bookings WHERE status = "pending"')->fetchColumn();
}

// Unread notifications count
$_notifCount = 0;
if (isset($pdo) && isset($_SESSION['auth_id'])) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$_SESSION['auth_id']]);
    $_notifCount = (int)$stmt->fetchColumn();
}

$_cp = $currentPage ?? 'dashboard';

function _navItem(string $href, string $icon, string $label, string $page, string $current, int $badge = 0): string {
    $active = ($page === $current) ? ' active' : '';
    $bdg = $badge > 0 ? '<span class="nav-badge">' . $badge . '</span>' : '';
    return "<a href=\"{$href}\" class=\"nav-item{$active}\"><i class=\"{$icon}\"></i> {$label}{$bdg}</a>";
}
?>
<aside class="sidebar" id="sidebar">

    <!-- Brand -->
    <div class="sidebar-brand">
        <div class="brand-icon">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M5 5 L12 12 L5 19" stroke="white" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M12 5 L19 12 L12 19" stroke="#93c5fd" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>
        <div class="brand-info">
            <span class="brand-name">Kwiker</span>
            <span class="brand-sub">Admin Panel</span>
        </div>
    </div>

    <!-- Admin profile -->
    <div class="sidebar-profile">
        <div class="profile-avatar"><?= $_adminInit ?></div>
        <div class="profile-info">
            <div class="profile-name"><?= $_adminName ?></div>
            <div class="profile-email"><?= $_adminEmail ?></div>
        </div>
        <i class="fa-solid fa-chevron-right profile-chevron"></i>
    </div>

    <!-- Navigation -->
    <nav class="sidebar-nav">
        <div class="nav-section-label">Main</div>

        <?= _navItem('/kwiker/admin/dashboard.php',    'fa-solid fa-house',              'Dashboard',   'dashboard',   $_cp) ?>
        <?= _navItem('/kwiker/admin/bookings.php',     'fa-solid fa-calendar-check',     'Bookings',    'bookings',    $_cp, $_pendingCount) ?>
        <?= _navItem('/kwiker/admin/technicians.php',  'fa-solid fa-screwdriver-wrench', 'Technicians', 'technicians', $_cp) ?>
        <?= _navItem('/kwiker/admin/users.php',        'fa-solid fa-users',              'Users',       'users',       $_cp) ?>
        <?= _navItem('/kwiker/admin/services.php',     'fa-solid fa-toolbox',            'Services',    'services',    $_cp) ?>

        <div class="nav-section-label">Finance</div>

        <?= _navItem('/kwiker/admin/earnings.php',     'fa-solid fa-indian-rupee-sign',  'Earnings',    'earnings',    $_cp) ?>
        <?= _navItem('/kwiker/admin/coupons.php',      'fa-solid fa-tag',                'Coupons',     'coupons',     $_cp) ?>

        <div class="nav-section-label">Reports</div>

        <?= _navItem('/kwiker/admin/reviews.php',      'fa-regular fa-star',             'Reviews',     'reviews',     $_cp) ?>
        <?= _navItem('/kwiker/admin/reports.php',      'fa-solid fa-chart-bar',          'Reports',     'reports',     $_cp) ?>

        <div class="nav-section-label">Account</div>

        <?= _navItem('/kwiker/admin/settings.php',     'fa-solid fa-gear',               'Settings',    'settings',    $_cp) ?>
        <a href="/kwiker/admin/logout.php" class="nav-item logout">
            <i class="fa-solid fa-right-from-bracket"></i> Logout
        </a>
    </nav>

    <div class="sidebar-footer">Kwiker v1.0 &copy; <?= date('Y') ?></div>
</aside>

<!-- Mobile overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>
