<?php
require_once '../config/auth.php';
requireAdmin();
require_once '../config/db.php';

/* ── POST actions ──────────────────────────────────────────── */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'assign_tech') {
        $bid = (int)($_POST['booking_id'] ?? 0);
        $tid = (int)($_POST['technician_id'] ?? 0);
        if ($bid && $tid) {
            $pdo->prepare('UPDATE bookings SET technician_id=?, status="in_progress", updated_at=NOW() WHERE id=?')
                ->execute([$tid, $bid]);
            $pdo->prepare('INSERT INTO booking_timeline (booking_id, status, changed_by_user_id) VALUES (?,?,?)')
                ->execute([$bid, 'in_progress', $_SESSION['auth_id']]);
        }
    }

    if ($action === 'update_status') {
        $bid    = (int)($_POST['booking_id']  ?? 0);
        $status = $_POST['new_status'] ?? '';
        $allowed = ['pending','in_progress','completed','cancelled'];
        if ($bid && in_array($status, $allowed)) {
            $completed = $status === 'completed' ? 'NOW()' : 'NULL';
            $pdo->prepare("UPDATE bookings SET status=?, completed_at=$completed, updated_at=NOW() WHERE id=?")
                ->execute([$status, $bid]);
            $pdo->prepare('INSERT INTO booking_timeline (booking_id, status, changed_by_user_id) VALUES (?,?,?)')
                ->execute([$bid, $status, $_SESSION['auth_id']]);
            // Create earnings row when completing
            if ($status === 'completed') {
                $b = $pdo->prepare('SELECT amount, payment_mode FROM bookings WHERE id=?');
                $b->execute([$bid]);
                $row = $b->fetch();
                if ($row) {
                    $fee    = round($row['amount'] * 0.15, 2);
                    $payout = round($row['amount'] * 0.85, 2);
                    $pdo->prepare('INSERT IGNORE INTO earnings (booking_id,total_amount,platform_fee,technician_payout,payment_mode) VALUES (?,?,?,?,?)')
                        ->execute([$bid, $row['amount'], $fee, $payout, $row['payment_mode']]);
                }
            }
        }
    }

    header('Location: bookings.php?' . http_build_query(array_filter([
        'status'       => $_GET['status']       ?? '',
        'category_id'  => $_GET['category_id']  ?? '',
        'payment_mode' => $_GET['payment_mode']  ?? '',
        'date_from'    => $_GET['date_from']     ?? '',
        'date_to'      => $_GET['date_to']       ?? '',
        'q'            => $_GET['q']             ?? '',
        'page'         => $_GET['page']          ?? '',
    ])));
    exit;
}

/* ── Filters ───────────────────────────────────────────────── */
$fStatus   = $_GET['status']       ?? '';
$fCat      = (int)($_GET['category_id']  ?? 0);
$fPay      = $_GET['payment_mode']  ?? '';
$fFrom     = $_GET['date_from']     ?? '';
$fTo       = $_GET['date_to']       ?? '';
$fQ        = trim($_GET['q']        ?? '');
$pageNum   = max(1, (int)($_GET['page'] ?? 1));
$perPage   = 15;
$offset    = ($pageNum - 1) * $perPage;

$where  = ['1=1'];
$params = [];

if ($fStatus)  { $where[] = 'b.status = ?';        $params[] = $fStatus; }
if ($fCat)     { $where[] = 'sc.id = ?';            $params[] = $fCat; }
if ($fPay)     { $where[] = 'b.payment_mode = ?';   $params[] = $fPay; }
if ($fFrom)    { $where[] = 'DATE(b.created_at) >= ?'; $params[] = $fFrom; }
if ($fTo)      { $where[] = 'DATE(b.created_at) <= ?'; $params[] = $fTo; }
if ($fQ)       { $where[] = '(b.booking_no LIKE ? OR su.name LIKE ? OR tu.name LIKE ?)';
                 $like = "%$fQ%"; $params[] = $like; $params[] = $like; $params[] = $like; }

$whereStr = implode(' AND ', $where);

$countQ = $pdo->prepare("
    SELECT COUNT(*) FROM bookings b
    JOIN seeks sk ON b.seeker_id=sk.id JOIN users su ON sk.user_id=su.id
    JOIN services s ON b.service_id=s.id
    JOIN service_categories sc ON s.category_id=sc.id
    LEFT JOIN technicians t ON b.technician_id=t.id
    LEFT JOIN users tu ON t.user_id=tu.id
    WHERE $whereStr
");
$countQ->execute($params);
$totalRows = (int)$countQ->fetchColumn();
$totalPages = max(1, ceil($totalRows / $perPage));

$stmt = $pdo->prepare("
    SELECT b.id, b.booking_no, b.status, b.amount, b.payment_mode, b.city, b.created_at,
           su.name AS seeker_name,
           COALESCE(tu.name,'—') AS tech_name,
           s.name AS service_name,
           sc.name AS category_name
    FROM bookings b
    JOIN seeks sk ON b.seeker_id=sk.id JOIN users su ON sk.user_id=su.id
    JOIN services s ON b.service_id=s.id
    JOIN service_categories sc ON s.category_id=sc.id
    LEFT JOIN technicians t ON b.technician_id=t.id
    LEFT JOIN users tu ON t.user_id=tu.id
    WHERE $whereStr
    ORDER BY b.created_at DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params);
$bookings = $stmt->fetchAll();

$categories  = $pdo->query('SELECT id, name FROM service_categories ORDER BY name')->fetchAll();
$technicians = $pdo->query("SELECT t.id, u.name FROM technicians t JOIN users u ON t.user_id=u.id WHERE u.status='active' ORDER BY u.name")->fetchAll();

/* stats */
$stats = [
    'total'       => (int)$pdo->query('SELECT COUNT(*) FROM bookings')->fetchColumn(),
    'pending'     => (int)$pdo->query('SELECT COUNT(*) FROM bookings WHERE status="pending"')->fetchColumn(),
    'in_progress' => (int)$pdo->query('SELECT COUNT(*) FROM bookings WHERE status="in_progress"')->fetchColumn(),
    'completed'   => (int)$pdo->query('SELECT COUNT(*) FROM bookings WHERE status="completed"')->fetchColumn(),
    'cancelled'   => (int)$pdo->query('SELECT COUNT(*) FROM bookings WHERE status="cancelled"')->fetchColumn(),
];

$activeFilters = array_filter([$fStatus, $fCat, $fPay, $fFrom, $fTo, $fQ]);
$currentPage   = 'bookings';
$pageTitle     = 'Bookings';
$pageSubtitle  = 'Manage all service bookings';

function buildQuery(array $extra = []): string {
    $base = array_filter([
        'status'       => $_GET['status']       ?? '',
        'category_id'  => $_GET['category_id']  ?? '',
        'payment_mode' => $_GET['payment_mode']  ?? '',
        'date_from'    => $_GET['date_from']     ?? '',
        'date_to'      => $_GET['date_to']       ?? '',
        'q'            => $_GET['q']             ?? '',
    ]);
    return http_build_query(array_filter(array_merge($base, $extra)));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bookings – Kwiker Admin</title>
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

    <!-- Page Header -->
    <div class="page-header">
        <div class="page-header-left">
            <h1>Bookings</h1>
            <p>Total <?= number_format($totalRows) ?> records found</p>
        </div>
        <button class="btn-filter <?= count($activeFilters) ? 'active' : '' ?>" onclick="openFilter()">
            <i class="fa-solid fa-filter"></i> Filters
            <?php if (count($activeFilters)): ?><span class="filter-count"><?= count($activeFilters) ?></span><?php endif; ?>
        </button>
    </div>

    <!-- Mini Stats -->
    <div class="mini-stats">
        <div class="mini-stat"><div class="mini-stat-value"><?= number_format($stats['total']) ?></div><div class="mini-stat-label">Total</div></div>
        <div class="mini-stat orange"><div class="mini-stat-value"><?= number_format($stats['pending']) ?></div><div class="mini-stat-label">Pending</div></div>
        <div class="mini-stat blue"><div class="mini-stat-value"><?= number_format($stats['in_progress']) ?></div><div class="mini-stat-label">In Progress</div></div>
        <div class="mini-stat green"><div class="mini-stat-value"><?= number_format($stats['completed']) ?></div><div class="mini-stat-label">Completed</div></div>
        <div class="mini-stat red"><div class="mini-stat-value"><?= number_format($stats['cancelled']) ?></div><div class="mini-stat-label">Cancelled</div></div>
    </div>

    <!-- Table -->
    <div class="card">
        <div class="table-toolbar">
            <div class="search-input-wrap">
                <i class="fa-solid fa-magnifying-glass"></i>
                <form method="GET" style="width:100%">
                    <?php foreach (array_filter(['status'=>$fStatus,'category_id'=>$fCat,'payment_mode'=>$fPay,'date_from'=>$fFrom,'date_to'=>$fTo]) as $k=>$v): ?>
                        <input type="hidden" name="<?= $k ?>" value="<?= htmlspecialchars($v) ?>">
                    <?php endforeach; ?>
                    <input class="search-input" name="q" value="<?= htmlspecialchars($fQ) ?>" placeholder="Search booking #, customer, technician…">
                </form>
            </div>
            <?php if ($fStatus): ?>
                <span class="badge badge-<?= $fStatus ?>"><?= ucfirst(str_replace('_',' ',$fStatus)) ?></span>
            <?php endif; ?>
            <a href="bookings.php" class="btn-icon" title="Clear all"><i class="fa-solid fa-xmark"></i></a>
        </div>

        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Booking #</th>
                        <th>Customer</th>
                        <th>Service</th>
                        <th>Technician</th>
                        <th>Amount</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($bookings as $b): ?>
                <tr>
                    <td><span class="booking-no">#<?= htmlspecialchars($b['booking_no']) ?></span></td>
                    <td><div class="booking-user"><?= htmlspecialchars($b['seeker_name']) ?></div></td>
                    <td>
                        <div><?= htmlspecialchars($b['service_name']) ?></div>
                        <div class="booking-service"><?= htmlspecialchars($b['category_name']) ?></div>
                    </td>
                    <td style="font-size:12.5px;">
                        <?php if ($b['tech_name'] === '—' && $b['status'] === 'pending'): ?>
                            <button class="btn-primary-sm" style="padding:5px 10px;font-size:11.5px;" onclick="openAssign(<?= $b['id'] ?>, '<?= htmlspecialchars($b['booking_no']) ?>')">
                                <i class="fa-solid fa-plus"></i> Assign
                            </button>
                        <?php else: ?>
                            <?= htmlspecialchars($b['tech_name']) ?>
                        <?php endif; ?>
                    </td>
                    <td class="booking-amount">₹<?= number_format($b['amount']) ?></td>
                    <td style="font-size:12px;font-weight:600;text-transform:uppercase;color:#475569;"><?= $b['payment_mode'] ?></td>
                    <td>
                        <select class="status-select" onchange="updateStatus(<?= $b['id'] ?>, this.value)" style="border:1.5px solid var(--border);border-radius:8px;padding:4px 8px;font-size:12px;font-family:inherit;color:var(--text);background:var(--bg);cursor:pointer;outline:none;">
                            <?php foreach (['pending','in_progress','completed','cancelled'] as $s): ?>
                                <option value="<?= $s ?>" <?= $b['status']===$s?'selected':'' ?>><?= ucfirst(str_replace('_',' ',$s)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td class="booking-time"><?= date('d M, H:i', strtotime($b['created_at'])) ?></td>
                    <td>
                        <div style="display:flex;gap:4px;">
                            <a href="#" class="btn-icon" title="View"><i class="fa-solid fa-eye"></i></a>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($bookings)): ?>
                <tr><td colspan="9"><div class="empty-state"><i class="fa-solid fa-calendar-xmark"></i><p>No bookings found.</p></div></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="pagination">
            <div class="pagination-info">Showing <?= min($offset+1,$totalRows) ?>–<?= min($offset+$perPage,$totalRows) ?> of <?= number_format($totalRows) ?></div>
            <div class="pagination-btns">
                <?php if ($pageNum > 1): ?>
                    <a href="?<?= buildQuery(['page'=>$pageNum-1]) ?>" class="page-btn"><i class="fa-solid fa-chevron-left"></i></a>
                <?php endif; ?>
                <?php for($i=max(1,$pageNum-2); $i<=min($totalPages,$pageNum+2); $i++): ?>
                    <a href="?<?= buildQuery(['page'=>$i]) ?>" class="page-btn <?= $i===$pageNum?'active':'' ?>"><?= $i ?></a>
                <?php endfor; ?>
                <?php if ($pageNum < $totalPages): ?>
                    <a href="?<?= buildQuery(['page'=>$pageNum+1]) ?>" class="page-btn"><i class="fa-solid fa-chevron-right"></i></a>
                <?php endif; ?>
            </div>
        </div>
    </div>

</main>
</div>
</div>

<!-- Filter Panel -->
<div class="filter-panel-overlay" id="filterOverlay" onclick="closeFilter()"></div>
<div class="filter-panel" id="filterPanel">
    <div class="filter-panel-head">
        <span class="filter-panel-title"><i class="fa-solid fa-filter" style="margin-right:8px;color:var(--accent)"></i>Filters</span>
        <button class="filter-close" onclick="closeFilter()"><i class="fa-solid fa-xmark"></i></button>
    </div>
    <form method="GET" action="bookings.php">
        <div class="filter-panel-body">
            <div class="filter-group">
                <label class="filter-label">Date Range</label>
                <div class="filter-date-row">
                    <input type="date" name="date_from" class="filter-input" value="<?= htmlspecialchars($fFrom) ?>" placeholder="From">
                    <input type="date" name="date_to"   class="filter-input" value="<?= htmlspecialchars($fTo) ?>"   placeholder="To">
                </div>
            </div>
            <div class="filter-group">
                <label class="filter-label">Service Category</label>
                <select name="category_id" class="filter-select">
                    <option value="">All Categories</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= $c['id'] ?>" <?= $fCat==$c['id']?'selected':'' ?>><?= htmlspecialchars($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label class="filter-label">Technician</label>
                <select name="tech_id" class="filter-select">
                    <option value="">All Technicians</option>
                    <?php foreach ($technicians as $t): ?>
                        <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label class="filter-label">Booking Status</label>
                <select name="status" class="filter-select">
                    <option value="">All Status</option>
                    <?php foreach (['pending','in_progress','completed','cancelled'] as $s): ?>
                        <option value="<?= $s ?>" <?= $fStatus===$s?'selected':'' ?>><?= ucfirst(str_replace('_',' ',$s)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label class="filter-label">Payment Mode</label>
                <select name="payment_mode" class="filter-select">
                    <option value="">All Modes</option>
                    <?php foreach (['upi'=>'UPI','cash'=>'Cash','card'=>'Card'] as $v=>$l): ?>
                        <option value="<?= $v ?>" <?= $fPay===$v?'selected':'' ?>><?= $l ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="filter-panel-foot">
            <button type="submit" class="btn-apply-filter"><i class="fa-solid fa-check"></i> Apply Filters</button>
            <a href="bookings.php" class="btn-clear-filter">Clear Filters</a>
        </div>
    </form>
</div>

<!-- Assign Technician Modal -->
<div class="modal-overlay" id="assignModal">
    <div class="modal">
        <div class="modal-header">
            <span class="modal-title">Assign Technician</span>
            <button class="modal-close" onclick="closeAssign()"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form method="POST" action="bookings.php">
            <input type="hidden" name="action" value="assign_tech">
            <input type="hidden" name="booking_id" id="assignBookingId">
            <div class="modal-body">
                <p style="font-size:13px;color:var(--muted);margin-bottom:16px;">Booking: <strong id="assignBookingNo"></strong></p>
                <div class="form-group-admin">
                    <label class="form-label-admin">Select Technician</label>
                    <select name="technician_id" class="form-control-admin" required>
                        <option value="">— Choose technician —</option>
                        <?php foreach ($technicians as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= htmlspecialchars($t['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-outline-sm" onclick="closeAssign()">Cancel</button>
                <button type="submit" class="btn-primary-sm"><i class="fa-solid fa-check"></i> Assign</button>
            </div>
        </form>
    </div>
</div>

<!-- Update Status (hidden form) -->
<form method="POST" id="statusForm" style="display:none">
    <input type="hidden" name="action" value="update_status">
    <input type="hidden" name="booking_id"  id="statusBookingId">
    <input type="hidden" name="new_status"  id="statusNewValue">
</form>

<script>
function openFilter()  { document.getElementById('filterPanel').classList.add('open'); document.getElementById('filterOverlay').classList.add('open'); }
function closeFilter() { document.getElementById('filterPanel').classList.remove('open'); document.getElementById('filterOverlay').classList.remove('open'); }
function openAssign(id, no) { document.getElementById('assignBookingId').value=id; document.getElementById('assignBookingNo').textContent='#'+no; document.getElementById('assignModal').classList.add('open'); }
function closeAssign() { document.getElementById('assignModal').classList.remove('open'); }
function updateStatus(id, val) {
    if (!confirm('Change booking status to "'+val.replace('_',' ')+'"?')) { location.reload(); return; }
    document.getElementById('statusBookingId').value = id;
    document.getElementById('statusNewValue').value  = val;
    document.getElementById('statusForm').submit();
}
// Sidebar toggle
document.getElementById('hamburger')?.addEventListener('click', () => { document.getElementById('sidebar').classList.add('open'); document.getElementById('sidebarOverlay').classList.add('active'); document.body.style.overflow='hidden'; });
document.getElementById('sidebarOverlay')?.addEventListener('click', () => { document.getElementById('sidebar').classList.remove('open'); document.getElementById('sidebarOverlay').classList.remove('active'); document.body.style.overflow=''; });
</script>
</body>
</html>
