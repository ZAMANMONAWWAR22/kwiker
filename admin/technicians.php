<?php
require_once '../config/auth.php';
requireAdmin();
require_once '../config/db.php';

/* ── POST actions ──────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'toggle_status') {
        $uid    = (int)$_POST['user_id'];
        $status = $_POST['current_status'] === 'active' ? 'inactive' : 'active';
        $pdo->prepare('UPDATE users SET status=? WHERE id=? AND role="technician"')->execute([$status, $uid]);
    }

    if ($action === 'toggle_availability') {
        $tid  = (int)$_POST['tech_id'];
        $avail = $_POST['current_avail'];
        $next  = $avail === 'available' ? 'offline' : 'available';
        $pdo->prepare('UPDATE technicians SET availability=? WHERE id=?')->execute([$next, $tid]);
    }

    header('Location: technicians.php?' . ($_SERVER['QUERY_STRING'] ?? ''));
    exit;
}

/* ── Filters ───────────────────────────────────────────────── */
$fQ      = trim($_GET['q']      ?? '');
$fCat    = (int)($_GET['cat']   ?? 0);
$fStatus = $_GET['status']      ?? '';
$fCity   = trim($_GET['city']   ?? '');

$where  = ["u.role = 'technician'"];
$params = [];

if ($fQ)      { $where[] = '(u.name LIKE ? OR u.phone LIKE ?)'; $like="%$fQ%"; $params[]=  $like; $params[] = $like; }
if ($fCat)    { $where[] = 't.category_id = ?'; $params[] = $fCat; }
if ($fStatus) { $where[] = 'u.status = ?';      $params[] = $fStatus; }
if ($fCity)   { $where[] = 't.city LIKE ?';     $params[] = "%$fCity%"; }

$whereStr = implode(' AND ', $where);

$techs = $pdo->prepare("
    SELECT u.id AS user_id, u.name, u.phone, u.email, u.status, u.created_at,
           t.id AS tech_id, t.city, t.rating, t.total_jobs, t.total_earnings, t.availability,
           sc.name AS category
    FROM technicians t
    JOIN users u ON t.user_id = u.id
    LEFT JOIN service_categories sc ON t.category_id = sc.id
    WHERE $whereStr
    ORDER BY t.total_earnings DESC
");
$techs->execute($params);
$techs = $techs->fetchAll();

$categories = $pdo->query('SELECT id, name FROM service_categories ORDER BY name')->fetchAll();

$stats = [
    'total'     => (int)$pdo->query('SELECT COUNT(*) FROM technicians t JOIN users u ON t.user_id=u.id WHERE u.role="technician"')->fetchColumn(),
    'active'    => (int)$pdo->query('SELECT COUNT(*) FROM technicians t JOIN users u ON t.user_id=u.id WHERE u.status="active"')->fetchColumn(),
    'available' => (int)$pdo->query('SELECT COUNT(*) FROM technicians WHERE availability="available"')->fetchColumn(),
    'busy'      => (int)$pdo->query('SELECT COUNT(*) FROM technicians WHERE availability="busy"')->fetchColumn(),
];

$currentPage  = 'technicians';
$pageTitle    = 'Technicians';
$pageSubtitle = 'Manage service technicians';

function starsHtml(float $r): string {
    $h = '<div class="stars">';
    for ($i=1; $i<=5; $i++) $h .= '<i class="fa-solid fa-star'.($i<=$r?' lit':'').'"></i>';
    return $h.'</div>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Technicians – Kwiker Admin</title>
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
        <div class="page-header-left"><h1>Technicians</h1><p><?= count($techs) ?> technicians found</p></div>
    </div>

    <div class="mini-stats">
        <div class="mini-stat"><div class="mini-stat-value"><?= $stats['total'] ?></div><div class="mini-stat-label">Total</div></div>
        <div class="mini-stat green"><div class="mini-stat-value"><?= $stats['active'] ?></div><div class="mini-stat-label">Active</div></div>
        <div class="mini-stat blue"><div class="mini-stat-value"><?= $stats['available'] ?></div><div class="mini-stat-label">Available</div></div>
        <div class="mini-stat orange"><div class="mini-stat-value"><?= $stats['busy'] ?></div><div class="mini-stat-label">Busy</div></div>
    </div>

    <div class="card">
        <div class="table-toolbar">
            <div class="search-input-wrap">
                <i class="fa-solid fa-magnifying-glass"></i>
                <form method="GET"><input class="search-input" name="q" value="<?= htmlspecialchars($fQ) ?>" placeholder="Search name, phone…"></form>
            </div>
            <form method="GET" style="display:flex;gap:8px;flex-wrap:wrap;">
                <input type="hidden" name="q" value="<?= htmlspecialchars($fQ) ?>">
                <select name="cat" class="filter-select" style="width:auto;" onchange="this.form.submit()">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $c): ?><option value="<?= $c['id'] ?>" <?= $fCat==$c['id']?'selected':'' ?>><?= htmlspecialchars($c['name']) ?></option><?php endforeach; ?>
                </select>
                <select name="status" class="filter-select" style="width:auto;" onchange="this.form.submit()">
                    <option value="">All Status</option>
                    <option value="active"   <?= $fStatus==='active'  ?'selected':'' ?>>Active</option>
                    <option value="inactive" <?= $fStatus==='inactive'?'selected':'' ?>>Inactive</option>
                    <option value="blocked"  <?= $fStatus==='blocked' ?'selected':'' ?>>Blocked</option>
                </select>
                <a href="technicians.php" class="btn-icon" title="Clear"><i class="fa-solid fa-xmark"></i></a>
            </form>
        </div>

        <div class="table-responsive">
            <table>
                <thead>
                    <tr><th>Technician</th><th>Category</th><th>City</th><th>Rating</th><th>Jobs</th><th>Earnings</th><th>Availability</th><th>Status</th><th>Actions</th></tr>
                </thead>
                <tbody>
                <?php foreach ($techs as $t):
                    $init = strtoupper(substr($t['name'],0,1)) . (strpos($t['name'],' ')!==false ? strtoupper(substr(strrchr($t['name'],' '),1,1)) : '');
                ?>
                <tr>
                    <td>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <div style="width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,#1e40af,#2563eb);display:flex;align-items:center;justify-content:center;font-weight:700;font-size:12px;color:white;flex-shrink:0;"><?= $init ?></div>
                            <div>
                                <div style="font-weight:600;font-size:13px;"><?= htmlspecialchars($t['name']) ?></div>
                                <div style="font-size:11.5px;color:var(--muted);"><?= htmlspecialchars($t['phone']) ?></div>
                            </div>
                        </div>
                    </td>
                    <td style="font-size:12.5px;"><?= htmlspecialchars($t['category'] ?? '—') ?></td>
                    <td style="font-size:12.5px;"><?= htmlspecialchars($t['city'] ?? '—') ?></td>
                    <td>
                        <?= starsHtml((float)$t['rating']) ?>
                        <div style="font-size:11px;color:var(--muted);margin-top:2px;"><?= number_format($t['rating'],1) ?></div>
                    </td>
                    <td style="font-weight:700;"><?= number_format($t['total_jobs']) ?></td>
                    <td style="font-weight:700;">₹<?= number_format($t['total_earnings']) ?></td>
                    <td>
                        <?php $avC = ['available'=>'green','busy'=>'orange','offline'=>'red'][$t['availability']]??'red'; ?>
                        <span class="badge badge-<?= $t['availability']==='available'?'completed':($t['availability']==='busy'?'in_progress':'cancelled') ?>">
                            <?= ucfirst($t['availability']) ?>
                        </span>
                    </td>
                    <td>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="action" value="toggle_status">
                            <input type="hidden" name="user_id" value="<?= $t['user_id'] ?>">
                            <input type="hidden" name="current_status" value="<?= $t['status'] ?>">
                            <label class="toggle-switch" title="<?= $t['status'] === 'active' ? 'Active — click to deactivate' : 'Inactive — click to activate' ?>">
                                <input type="checkbox" <?= $t['status']==='active'?'checked':'' ?> onchange="this.form.submit()">
                                <span class="toggle-slider"></span>
                            </label>
                        </form>
                    </td>
                    <td>
                        <div style="display:flex;gap:4px;">
                            <a href="#" class="btn-icon" title="View Profile"><i class="fa-solid fa-eye"></i></a>
                            <a href="bookings.php?tech_id=<?= $t['tech_id'] ?>" class="btn-icon" title="View Bookings"><i class="fa-solid fa-calendar-check"></i></a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($techs)): ?><tr><td colspan="9"><div class="empty-state"><i class="fa-solid fa-screwdriver-wrench"></i><p>No technicians found.</p></div></td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</main></div></div>
<script>
document.getElementById('hamburger')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.add('open');document.getElementById('sidebarOverlay').classList.add('active');document.body.style.overflow='hidden';});
document.getElementById('sidebarOverlay')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.remove('open');document.getElementById('sidebarOverlay').classList.remove('active');document.body.style.overflow='';});
</script>
</body></html>
