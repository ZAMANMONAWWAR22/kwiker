<?php
require_once '../config/auth.php';
requireAdmin();
require_once '../config/db.php';

$msg = ''; $err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_coupon') {
        $code   = strtoupper(trim($_POST['code']    ?? ''));
        $type   = $_POST['discount_type']           ?? 'percentage';
        $val    = (float)($_POST['discount_value']  ?? 0);
        $min    = (float)($_POST['min_order']       ?? 0);
        $maxUse = (int)($_POST['max_uses']          ?? 100);
        $expiry = $_POST['expiry_date']             ?? null;
        if ($code && $val > 0) {
            try {
                $pdo->prepare('INSERT INTO coupons (code,discount_type,discount_value,min_order_value,max_uses,expiry_date) VALUES (?,?,?,?,?,?)')
                    ->execute([$code,$type,$val,$min,$maxUse,$expiry?:null]);
                $msg = "Coupon $code created.";
            } catch (PDOException $e) { $err = 'Coupon code already exists.'; }
        } else { $err = 'Code and discount value are required.'; }
    }

    if ($action === 'edit_coupon') {
        $id     = (int)$_POST['coupon_id'];
        $val    = (float)($_POST['discount_value']  ?? 0);
        $min    = (float)($_POST['min_order']       ?? 0);
        $maxUse = (int)($_POST['max_uses']          ?? 100);
        $expiry = $_POST['expiry_date']             ?? null;
        $type   = $_POST['discount_type']           ?? 'percentage';
        $pdo->prepare('UPDATE coupons SET discount_type=?,discount_value=?,min_order_value=?,max_uses=?,expiry_date=? WHERE id=?')
            ->execute([$type,$val,$min,$maxUse,$expiry?:null,$id]);
        $msg = 'Coupon updated.';
    }

    if ($action === 'expire_coupon') {
        $id = (int)$_POST['coupon_id'];
        $pdo->prepare('UPDATE coupons SET status="expired" WHERE id=?')->execute([$id]);
        $msg = 'Coupon expired.';
    }

    if ($action === 'delete_coupon') {
        $id = (int)$_POST['coupon_id'];
        $pdo->prepare('DELETE FROM coupons WHERE id=?')->execute([$id]);
        $msg = 'Coupon deleted.';
    }

    if ($action === 'toggle_status') {
        $id = (int)$_POST['coupon_id'];
        $pdo->prepare('UPDATE coupons SET status=IF(status="active","inactive","active") WHERE id=?')->execute([$id]);
    }

    if (!$err) { header('Location: coupons.php'); exit; }
}

$coupons = $pdo->query('SELECT * FROM coupons ORDER BY created_at DESC')->fetchAll();

$stats = [
    'total'   => count($coupons),
    'active'  => count(array_filter($coupons, fn($c) => $c['status']==='active')),
    'expired' => count(array_filter($coupons, fn($c) => $c['status']==='expired')),
    'used'    => array_sum(array_column($coupons, 'used_count')),
];

$currentPage='coupons'; $pageTitle='Coupons'; $pageSubtitle='Manage discount coupons';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Coupons – Kwiker Admin</title>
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
        <div class="page-header-left"><h1>Coupons</h1><p>Manage discount codes</p></div>
        <button class="btn-primary-sm" onclick="openModal('addCouponModal')"><i class="fa-solid fa-plus"></i> Add Coupon</button>
    </div>

    <?php if ($msg): ?><div class="alert-flash success"><i class="fa-solid fa-check-circle"></i> <?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert-flash error"><i class="fa-solid fa-exclamation-circle"></i> <?= htmlspecialchars($err) ?></div><?php endif; ?>

    <div class="mini-stats">
        <div class="mini-stat"><div class="mini-stat-value"><?= $stats['total'] ?></div><div class="mini-stat-label">Total</div></div>
        <div class="mini-stat green"><div class="mini-stat-value"><?= $stats['active'] ?></div><div class="mini-stat-label">Active</div></div>
        <div class="mini-stat red"><div class="mini-stat-value"><?= $stats['expired'] ?></div><div class="mini-stat-label">Expired</div></div>
        <div class="mini-stat blue"><div class="mini-stat-value"><?= $stats['used'] ?></div><div class="mini-stat-label">Times Used</div></div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table>
                <thead><tr><th>Code</th><th>Type</th><th>Discount</th><th>Min Order</th><th>Usage</th><th>Expiry</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($coupons as $c):
                    $usagePct = $c['max_uses'] > 0 ? round($c['used_count']/$c['max_uses']*100) : 0;
                ?>
                <tr>
                    <td>
                        <span style="font-family:monospace;font-weight:800;font-size:14px;background:var(--primary-light);color:var(--primary);padding:3px 10px;border-radius:6px;letter-spacing:1px;"><?= htmlspecialchars($c['code']) ?></span>
                    </td>
                    <td style="font-size:12.5px;text-transform:capitalize;"><?= $c['discount_type'] ?></td>
                    <td style="font-weight:700;font-size:14px;">
                        <?= $c['discount_type']==='percentage' ? $c['discount_value'].'%' : '₹'.number_format($c['discount_value']) ?>
                    </td>
                    <td style="font-size:12.5px;">₹<?= number_format($c['min_order_value']) ?></td>
                    <td style="min-width:130px;">
                        <div style="display:flex;align-items:center;gap:8px;">
                            <div style="flex:1;height:6px;background:#f1f5f9;border-radius:3px;overflow:hidden;">
                                <div style="width:<?= $usagePct ?>%;height:100%;background:var(--accent);border-radius:3px;"></div>
                            </div>
                            <span style="font-size:11.5px;font-weight:600;color:var(--muted);white-space:nowrap;"><?= $c['used_count'] ?>/<?= $c['max_uses'] ?></span>
                        </div>
                    </td>
                    <td style="font-size:12px;color:<?= $c['expiry_date'] && $c['expiry_date'] < date('Y-m-d') ? 'var(--red)' : 'var(--muted)' ?>;">
                        <?= $c['expiry_date'] ? date('d M Y', strtotime($c['expiry_date'])) : '—' ?>
                    </td>
                    <td>
                        <form method="POST" style="display:inline;">
                            <input type="hidden" name="action" value="toggle_status">
                            <input type="hidden" name="coupon_id" value="<?= $c['id'] ?>">
                            <label class="toggle-switch">
                                <input type="checkbox" <?= $c['status']==='active'?'checked':'' ?> onchange="this.form.submit()" <?= $c['status']==='expired'?'disabled':'' ?>>
                                <span class="toggle-slider"></span>
                            </label>
                        </form>
                    </td>
                    <td>
                        <div style="display:flex;gap:4px;">
                            <button class="btn-icon" onclick="openEditCoupon(<?= htmlspecialchars(json_encode($c)) ?>)" title="Edit"><i class="fa-solid fa-pen"></i></button>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Expire this coupon?')">
                                <input type="hidden" name="action" value="expire_coupon">
                                <input type="hidden" name="coupon_id" value="<?= $c['id'] ?>">
                                <button type="submit" class="btn-icon" title="Expire" <?= $c['status']==='expired'?'disabled':'' ?>><i class="fa-solid fa-clock"></i></button>
                            </form>
                            <form method="POST" style="display:inline;" onsubmit="return confirm('Delete coupon?')">
                                <input type="hidden" name="action" value="delete_coupon">
                                <input type="hidden" name="coupon_id" value="<?= $c['id'] ?>">
                                <button type="submit" class="btn-icon danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($coupons)): ?><tr><td colspan="8"><div class="empty-state"><i class="fa-solid fa-tag"></i><p>No coupons yet.</p></div></td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</main></div></div>

<!-- Add Coupon Modal -->
<div class="modal-overlay" id="addCouponModal">
    <div class="modal">
        <div class="modal-header"><span class="modal-title">Add Coupon</span><button class="modal-close" onclick="closeModal('addCouponModal')"><i class="fa-solid fa-xmark"></i></button></div>
        <form method="POST">
            <input type="hidden" name="action" value="add_coupon">
            <div class="modal-body">
                <div class="form-group-admin"><label class="form-label-admin">Coupon Code *</label><input type="text" name="code" class="form-control-admin" required placeholder="e.g. SAVE20" style="text-transform:uppercase;"></div>
                <div class="two-col-form">
                    <div class="form-group-admin"><label class="form-label-admin">Discount Type</label>
                        <select name="discount_type" class="form-control-admin">
                            <option value="percentage">Percentage (%)</option>
                            <option value="fixed">Fixed (₹)</option>
                        </select>
                    </div>
                    <div class="form-group-admin"><label class="form-label-admin">Discount Value *</label><input type="number" name="discount_value" class="form-control-admin" required min="1" step="0.01" placeholder="10"></div>
                </div>
                <div class="two-col-form">
                    <div class="form-group-admin"><label class="form-label-admin">Min Order (₹)</label><input type="number" name="min_order" class="form-control-admin" value="0" min="0"></div>
                    <div class="form-group-admin"><label class="form-label-admin">Max Uses</label><input type="number" name="max_uses" class="form-control-admin" value="100" min="1"></div>
                </div>
                <div class="form-group-admin"><label class="form-label-admin">Expiry Date</label><input type="date" name="expiry_date" class="form-control-admin" min="<?= date('Y-m-d') ?>"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn-outline-sm" onclick="closeModal('addCouponModal')">Cancel</button><button type="submit" class="btn-primary-sm"><i class="fa-solid fa-check"></i> Create</button></div>
        </form>
    </div>
</div>

<!-- Edit Coupon Modal -->
<div class="modal-overlay" id="editCouponModal">
    <div class="modal">
        <div class="modal-header"><span class="modal-title">Edit Coupon</span><button class="modal-close" onclick="closeModal('editCouponModal')"><i class="fa-solid fa-xmark"></i></button></div>
        <form method="POST">
            <input type="hidden" name="action" value="edit_coupon">
            <input type="hidden" name="coupon_id" id="editCouponId">
            <div class="modal-body">
                <div class="form-group-admin"><label class="form-label-admin">Code</label><input type="text" id="editCouponCode" class="form-control-admin" disabled style="background:#f8fafc;color:var(--muted);"></div>
                <div class="two-col-form">
                    <div class="form-group-admin"><label class="form-label-admin">Discount Type</label>
                        <select name="discount_type" id="editCouponType" class="form-control-admin">
                            <option value="percentage">Percentage</option>
                            <option value="fixed">Fixed</option>
                        </select>
                    </div>
                    <div class="form-group-admin"><label class="form-label-admin">Discount Value</label><input type="number" name="discount_value" id="editCouponVal" class="form-control-admin" min="1" step="0.01"></div>
                </div>
                <div class="two-col-form">
                    <div class="form-group-admin"><label class="form-label-admin">Min Order (₹)</label><input type="number" name="min_order" id="editCouponMin" class="form-control-admin"></div>
                    <div class="form-group-admin"><label class="form-label-admin">Max Uses</label><input type="number" name="max_uses" id="editCouponMax" class="form-control-admin"></div>
                </div>
                <div class="form-group-admin"><label class="form-label-admin">Expiry Date</label><input type="date" name="expiry_date" id="editCouponExpiry" class="form-control-admin"></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn-outline-sm" onclick="closeModal('editCouponModal')">Cancel</button><button type="submit" class="btn-primary-sm"><i class="fa-solid fa-check"></i> Save</button></div>
        </form>
    </div>
</div>

<script>
function openModal(id)  { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function openEditCoupon(c) {
    document.getElementById('editCouponId').value     = c.id;
    document.getElementById('editCouponCode').value   = c.code;
    document.getElementById('editCouponType').value   = c.discount_type;
    document.getElementById('editCouponVal').value    = c.discount_value;
    document.getElementById('editCouponMin').value    = c.min_order_value;
    document.getElementById('editCouponMax').value    = c.max_uses;
    document.getElementById('editCouponExpiry').value = c.expiry_date || '';
    openModal('editCouponModal');
}
document.addEventListener('keydown',e=>{ if(e.key==='Escape') document.querySelectorAll('.modal-overlay.open').forEach(m=>m.classList.remove('open')); });
document.getElementById('hamburger')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.add('open');document.getElementById('sidebarOverlay').classList.add('active');document.body.style.overflow='hidden';});
document.getElementById('sidebarOverlay')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.remove('open');document.getElementById('sidebarOverlay').classList.remove('active');document.body.style.overflow='';});
</script>
</body></html>
