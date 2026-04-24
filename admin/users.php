<?php
require_once '../config/auth.php';
requireAdmin();
require_once '../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($_POST['action'] === 'toggle_status') {
        $uid  = (int)$_POST['user_id'];
        $next = $_POST['current_status'] === 'active' ? 'inactive' : 'active';
        $pdo->prepare('UPDATE users SET status=? WHERE id=? AND role="seeker"')->execute([$next, $uid]);
    }
    if ($_POST['action'] === 'block') {
        $uid = (int)$_POST['user_id'];
        $pdo->prepare('UPDATE users SET status="blocked" WHERE id=? AND role="seeker"')->execute([$uid]);
    }
    header('Location: users.php?' . ($_SERVER['QUERY_STRING'] ?? '')); exit;
}

$fQ      = trim($_GET['q']      ?? '');
$fStatus = $_GET['status']      ?? '';
$fCity   = trim($_GET['city']   ?? '');
$pageNum = max(1,(int)($_GET['page'] ?? 1));
$perPage = 20;
$offset  = ($pageNum-1)*$perPage;

$where  = ["u.role = 'seeker'"];
$params = [];

if ($fQ)      { $where[] = '(u.name LIKE ? OR u.phone LIKE ? OR u.email LIKE ?)'; $l="%$fQ%"; $params[]=$l; $params[]=$l; $params[]=$l; }
if ($fStatus) { $where[] = 'u.status = ?'; $params[] = $fStatus; }
if ($fCity)   { $where[] = 'sk.city LIKE ?'; $params[] = "%$fCity%"; }

$whereStr = implode(' AND ', $where);

$total = (int)$pdo->prepare("SELECT COUNT(*) FROM users u JOIN seeks sk ON sk.user_id=u.id WHERE $whereStr")->execute($params) ? $pdo->prepare("SELECT COUNT(*) FROM users u JOIN seeks sk ON sk.user_id=u.id WHERE $whereStr")->execute($params) : 0;
$cStmt = $pdo->prepare("SELECT COUNT(*) FROM users u JOIN seeks sk ON sk.user_id=u.id WHERE $whereStr");
$cStmt->execute($params);
$total = (int)$cStmt->fetchColumn();
$totalPages = max(1,ceil($total/$perPage));

$stmt = $pdo->prepare("
    SELECT u.id, u.name, u.phone, u.email, u.status, u.created_at,
           sk.city, sk.id AS seeker_id,
           COUNT(b.id) AS booking_count,
           COALESCE(SUM(CASE WHEN b.status='completed' THEN 1 ELSE 0 END),0) AS completed_count
    FROM users u
    JOIN seeks sk ON sk.user_id=u.id
    LEFT JOIN bookings b ON b.seeker_id=sk.id
    WHERE $whereStr
    GROUP BY u.id, sk.id
    ORDER BY u.created_at DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$users = $stmt->fetchAll();

$stats = [
    'total'   => (int)$pdo->query('SELECT COUNT(*) FROM users WHERE role="seeker"')->fetchColumn(),
    'active'  => (int)$pdo->query('SELECT COUNT(*) FROM users WHERE role="seeker" AND status="active"')->fetchColumn(),
    'blocked' => (int)$pdo->query('SELECT COUNT(*) FROM users WHERE role="seeker" AND status="blocked"')->fetchColumn(),
    'new_month' => (int)$pdo->query('SELECT COUNT(*) FROM users WHERE role="seeker" AND MONTH(created_at)=MONTH(CURDATE()) AND YEAR(created_at)=YEAR(CURDATE())')->fetchColumn(),
];

$currentPage  = 'users';
$pageTitle    = 'Users';
$pageSubtitle = 'Manage service seekers';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Users – Kwiker Admin</title>
    <link rel="stylesheet" href="/kwiker/assets/css/admin.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
<div class="app-wrapper">
<?php require_once '../includes/admin-sidebar.php'; ?>
<div class="main-wrapper">
<?php require_once '../includes/admin-header.php'; ?>
<main class="page-content">

    <div class="page-header">
        <div class="page-header-left"><h1>Users</h1><p>Showing <?= number_format($total) ?> seekers</p></div>
    </div>

    <div class="mini-stats">
        <div class="mini-stat"><div class="mini-stat-value"><?= number_format($stats['total']) ?></div><div class="mini-stat-label">Total</div></div>
        <div class="mini-stat green"><div class="mini-stat-value"><?= number_format($stats['active']) ?></div><div class="mini-stat-label">Active</div></div>
        <div class="mini-stat red"><div class="mini-stat-value"><?= number_format($stats['blocked']) ?></div><div class="mini-stat-label">Blocked</div></div>
        <div class="mini-stat blue"><div class="mini-stat-value"><?= number_format($stats['new_month']) ?></div><div class="mini-stat-label">New This Month</div></div>
    </div>

    <div class="card">
        <div class="table-toolbar">
            <div class="search-input-wrap">
                <i class="fa-solid fa-magnifying-glass"></i>
                <form method="GET"><input class="search-input" name="q" value="<?= htmlspecialchars($fQ) ?>" placeholder="Search name, phone, email…"></form>
            </div>
            <form method="GET" style="display:flex;gap:8px;">
                <input type="hidden" name="q" value="<?= htmlspecialchars($fQ) ?>">
                <select name="status" class="filter-select" style="width:auto;" onchange="this.form.submit()">
                    <option value="">All Status</option>
                    <option value="active"   <?= $fStatus==='active'  ?'selected':'' ?>>Active</option>
                    <option value="inactive" <?= $fStatus==='inactive'?'selected':'' ?>>Inactive</option>
                    <option value="blocked"  <?= $fStatus==='blocked' ?'selected':'' ?>>Blocked</option>
                </select>
                <a href="users.php" class="btn-icon" title="Clear"><i class="fa-solid fa-xmark"></i></a>
            </form>
        </div>

        <div class="table-responsive">
            <table>
                <thead><tr><th>User</th><th>Phone</th><th>City</th><th>Bookings</th><th>Completed</th><th>Joined</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($users as $u):
                    $init = strtoupper(substr($u['name'],0,1));
                ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <div style="width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,#7c3aed,#8b5cf6);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;color:white;flex-shrink:0;"><?= $init ?></div>
                            <div>
                                <div style="font-weight:600;font-size:13px;"><?= htmlspecialchars($u['name']) ?></div>
                                <div style="font-size:11.5px;color:var(--muted);"><?= htmlspecialchars($u['email'] ?? '—') ?></div>
                            </div>
                        </div>
                    </td>
                    <td style="font-size:12.5px;"><?= htmlspecialchars($u['phone']) ?></td>
                    <td style="font-size:12.5px;"><?= htmlspecialchars($u['city'] ?? '—') ?></td>
                    <td><strong><?= $u['booking_count'] ?></strong></td>
                    <td style="color:var(--green);font-weight:600;"><?= $u['completed_count'] ?></td>
                    <td style="font-size:12px;color:var(--muted);"><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                    <td>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="action" value="toggle_status">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <input type="hidden" name="current_status" value="<?= $u['status'] ?>">
                            <label class="toggle-switch">
                                <input type="checkbox" <?= $u['status']==='active'?'checked':'' ?> onchange="this.form.submit()">
                                <span class="toggle-slider"></span>
                            </label>
                        </form>
                    </td>
                    <td>
                        <div style="display:flex;gap:4px;">
                            <a href="bookings.php?seeker_id=<?= $u['seeker_id'] ?>" class="btn-icon" title="Bookings"><i class="fa-solid fa-calendar-check"></i></a>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Block this user?')">
                                <input type="hidden" name="action" value="block">
                                <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                <button type="submit" class="btn-icon danger" title="Block" <?= $u['status']==='blocked'?'disabled':'' ?>><i class="fa-solid fa-ban"></i></button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($users)): ?><tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-users"></i><p>No users found.</p></div></td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="pagination">
            <div class="pagination-info">Showing <?= min(($pageNum-1)*$perPage+1,$total) ?>–<?= min($pageNum*$perPage,$total) ?> of <?= number_format($total) ?></div>
            <div class="pagination-btns">
                <?php if ($pageNum>1): ?><a href="?<?= http_build_query(array_filter(['q'=>$fQ,'status'=>$fStatus,'page'=>$pageNum-1])) ?>" class="page-btn"><i class="fa-solid fa-chevron-left"></i></a><?php endif; ?>
                <?php for($i=max(1,$pageNum-2);$i<=min($totalPages,$pageNum+2);$i++): ?><a href="?<?= http_build_query(array_filter(['q'=>$fQ,'status'=>$fStatus,'page'=>$i])) ?>" class="page-btn <?= $i===$pageNum?'active':'' ?>"><?= $i ?></a><?php endfor; ?>
                <?php if ($pageNum<$totalPages): ?><a href="?<?= http_build_query(array_filter(['q'=>$fQ,'status'=>$fStatus,'page'=>$pageNum+1])) ?>" class="page-btn"><i class="fa-solid fa-chevron-right"></i></a><?php endif; ?>
            </div>
        </div>
    </div>

</main></div></div>
<script>
document.getElementById('hamburger')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.add('open');document.getElementById('sidebarOverlay').classList.add('active');document.body.style.overflow='hidden';});
document.getElementById('sidebarOverlay')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.remove('open');document.getElementById('sidebarOverlay').classList.remove('active');document.body.style.overflow='';});
</script>
</body></html>
