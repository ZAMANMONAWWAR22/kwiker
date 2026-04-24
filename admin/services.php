<?php
require_once '../config/auth.php';
requireAdmin();
require_once '../config/db.php';

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    /* ── Categories ── */
    if ($action === 'add_category') {
        $name  = trim($_POST['cat_name'] ?? '');
        $icon  = trim($_POST['cat_icon'] ?? 'fa-tools');
        $color = trim($_POST['cat_color'] ?? '#3b82f6');
        if ($name) {
            $pdo->prepare('INSERT INTO service_categories (name,icon,color_hex) VALUES (?,?,?)')->execute([$name,$icon,$color]);
            $msg = 'Category added successfully.';
        }
    }

    if ($action === 'edit_category') {
        $id    = (int)$_POST['cat_id'];
        $name  = trim($_POST['cat_name']  ?? '');
        $icon  = trim($_POST['cat_icon']  ?? '');
        $color = trim($_POST['cat_color'] ?? '');
        if ($id && $name) {
            $pdo->prepare('UPDATE service_categories SET name=?,icon=?,color_hex=? WHERE id=?')->execute([$name,$icon,$color,$id]);
            $msg = 'Category updated.';
        }
    }

    if ($action === 'delete_category') {
        $id = (int)$_POST['cat_id'];
        $used = (int)$pdo->prepare('SELECT COUNT(*) FROM services WHERE category_id=?')->execute([$id]) ? 0 : 0;
        $s = $pdo->prepare('SELECT COUNT(*) FROM services WHERE category_id=?'); $s->execute([$id]); $used=(int)$s->fetchColumn();
        if ($used) { $err = 'Cannot delete: category has services.'; }
        else { $pdo->prepare('DELETE FROM service_categories WHERE id=?')->execute([$id]); $msg = 'Category deleted.'; }
    }

    if ($action === 'toggle_category') {
        $id = (int)$_POST['cat_id'];
        $pdo->prepare('UPDATE service_categories SET status = IF(status="active","inactive","active") WHERE id=?')->execute([$id]);
    }

    /* ── Services ── */
    if ($action === 'add_service') {
        $catId    = (int)$_POST['svc_cat'];
        $name     = trim($_POST['svc_name'] ?? '');
        $price    = (float)($_POST['svc_price'] ?? 0);
        $duration = (int)($_POST['svc_duration'] ?? 60);
        $desc     = trim($_POST['svc_desc'] ?? '');
        if ($catId && $name && $price > 0) {
            $pdo->prepare('INSERT INTO services (category_id,name,description,base_price,duration_minutes) VALUES (?,?,?,?,?)')->execute([$catId,$name,$desc,$price,$duration]);
            $msg = 'Service added.';
        }
    }

    if ($action === 'edit_service') {
        $id       = (int)$_POST['svc_id'];
        $name     = trim($_POST['svc_name']     ?? '');
        $price    = (float)($_POST['svc_price'] ?? 0);
        $duration = (int)($_POST['svc_duration']?? 60);
        $desc     = trim($_POST['svc_desc']     ?? '');
        if ($id && $name) {
            $pdo->prepare('UPDATE services SET name=?,description=?,base_price=?,duration_minutes=? WHERE id=?')->execute([$name,$desc,$price,$duration,$id]);
            $msg = 'Service updated.';
        }
    }

    if ($action === 'delete_service') {
        $id   = (int)$_POST['svc_id'];
        $s    = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE service_id=?'); $s->execute([$id]);
        $used = (int)$s->fetchColumn();
        if ($used) { $err = 'Cannot delete: service has bookings.'; }
        else { $pdo->prepare('DELETE FROM services WHERE id=?')->execute([$id]); $msg = 'Service deleted.'; }
    }

    if ($action === 'toggle_service') {
        $id = (int)$_POST['svc_id'];
        $pdo->prepare('UPDATE services SET status = IF(status="active","inactive","active") WHERE id=?')->execute([$id]);
    }

    if (!$err) { header('Location: services.php'); exit; }
}

$categories = $pdo->query('SELECT * FROM service_categories ORDER BY name')->fetchAll();
$services   = $pdo->query('SELECT s.*, sc.name AS cat_name FROM services s JOIN service_categories sc ON s.category_id=sc.id ORDER BY sc.name, s.name')->fetchAll();

$activeCat = (int)($_GET['cat'] ?? 0);

$currentPage  = 'services';
$pageTitle    = 'Services';
$pageSubtitle = 'Manage service categories and services';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Services – Kwiker Admin</title>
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
        <div class="page-header-left"><h1>Services</h1><p><?= count($categories) ?> categories · <?= count($services) ?> services</p></div>
        <div style="display:flex;gap:8px;">
            <button class="btn-outline-sm" onclick="openModal('addCatModal')"><i class="fa-solid fa-plus"></i> Add Category</button>
            <button class="btn-primary-sm" onclick="openModal('addSvcModal')"><i class="fa-solid fa-plus"></i> Add Service</button>
        </div>
    </div>

    <?php if ($msg): ?><div class="alert-flash success"><i class="fa-solid fa-check-circle"></i> <?= htmlspecialchars($msg) ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert-flash error"><i class="fa-solid fa-exclamation-circle"></i> <?= htmlspecialchars($err) ?></div><?php endif; ?>

    <div class="section-row col-2" style="margin-bottom:0;">

        <!-- Categories -->
        <div class="card">
            <div class="card-header"><div class="card-title">Categories <span class="card-badge"><?= count($categories) ?></span></div></div>
            <div style="display:flex;flex-direction:column;gap:10px;">
            <?php foreach ($categories as $cat): ?>
            <div style="display:flex;align-items:center;gap:12px;padding:10px 12px;border-radius:10px;background:<?= $activeCat===$cat['id']?'var(--primary-light)':'#f8fafc' ?>;cursor:pointer;" onclick="filterByCat(<?= $cat['id'] ?>)">
                <div style="width:36px;height:36px;border-radius:10px;background:<?= htmlspecialchars($cat['color_hex']) ?>22;display:flex;align-items:center;justify-content:center;font-size:16px;color:<?= htmlspecialchars($cat['color_hex']) ?>;">
                    <i class="fa-solid <?= htmlspecialchars($cat['icon']) ?>"></i>
                </div>
                <div style="flex:1;min-width:0;">
                    <div style="font-weight:600;font-size:13px;"><?= htmlspecialchars($cat['name']) ?></div>
                    <div style="font-size:11.5px;color:var(--muted);"><?= count(array_filter($services, fn($s)=>$s['category_id']==$cat['id'])) ?> services</div>
                </div>
                <span class="badge badge-<?= $cat['status']==='active'?'completed':'cancelled' ?>"><?= ucfirst($cat['status']) ?></span>
                <div style="display:flex;gap:4px;">
                    <button class="btn-icon" onclick="event.stopPropagation();openEditCat(<?= htmlspecialchars(json_encode($cat)) ?>)" title="Edit"><i class="fa-solid fa-pen"></i></button>
                    <form method="POST" style="display:inline;" onsubmit="return confirm('Toggle status?')">
                        <input type="hidden" name="action" value="toggle_category">
                        <input type="hidden" name="cat_id" value="<?= $cat['id'] ?>">
                        <button type="submit" class="btn-icon" onclick="event.stopPropagation()" title="Toggle"><i class="fa-solid fa-power-off"></i></button>
                    </form>
                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete category?')">
                        <input type="hidden" name="action" value="delete_category">
                        <input type="hidden" name="cat_id" value="<?= $cat['id'] ?>">
                        <button type="submit" class="btn-icon danger" onclick="event.stopPropagation()" title="Delete"><i class="fa-solid fa-trash"></i></button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
            </div>
        </div>

        <!-- Services -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">Services <span class="card-badge" id="svcCount"><?= count($services) ?></span></div>
            </div>
            <div style="display:flex;flex-direction:column;gap:8px;" id="svcList">
            <?php foreach ($services as $svc): ?>
            <div class="svc-item" data-cat="<?= $svc['category_id'] ?>" style="display:flex;align-items:center;gap:12px;padding:10px 12px;border-radius:10px;background:#f8fafc;border:1px solid var(--border);">
                <div style="flex:1;min-width:0;">
                    <div style="font-weight:600;font-size:13px;"><?= htmlspecialchars($svc['name']) ?></div>
                    <div style="font-size:11.5px;color:var(--muted);margin-top:2px;"><?= htmlspecialchars($svc['cat_name']) ?> · <?= $svc['duration_minutes'] ?>min</div>
                </div>
                <div style="font-weight:700;font-size:13px;white-space:nowrap;">₹<?= number_format($svc['base_price']) ?></div>
                <span class="badge badge-<?= $svc['status']==='active'?'completed':'cancelled' ?>"><?= ucfirst($svc['status']) ?></span>
                <div style="display:flex;gap:4px;">
                    <button class="btn-icon" onclick="openEditSvc(<?= htmlspecialchars(json_encode($svc)) ?>)" title="Edit"><i class="fa-solid fa-pen"></i></button>
                    <form method="POST" style="display:inline;">
                        <input type="hidden" name="action" value="toggle_service">
                        <input type="hidden" name="svc_id" value="<?= $svc['id'] ?>">
                        <button type="submit" class="btn-icon" title="Toggle"><i class="fa-solid fa-power-off"></i></button>
                    </form>
                    <form method="POST" style="display:inline;" onsubmit="return confirm('Delete service?')">
                        <input type="hidden" name="action" value="delete_service">
                        <input type="hidden" name="svc_id" value="<?= $svc['id'] ?>">
                        <button type="submit" class="btn-icon danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
            </div>
        </div>

    </div>

</main></div></div>

<!-- Add Category Modal -->
<div class="modal-overlay" id="addCatModal">
    <div class="modal">
        <div class="modal-header"><span class="modal-title">Add Category</span><button class="modal-close" onclick="closeModal('addCatModal')"><i class="fa-solid fa-xmark"></i></button></div>
        <form method="POST">
            <input type="hidden" name="action" value="add_category">
            <div class="modal-body">
                <div class="form-group-admin"><label class="form-label-admin">Category Name *</label><input type="text" name="cat_name" class="form-control-admin" required placeholder="e.g. AC Repair"></div>
                <div class="two-col-form">
                    <div class="form-group-admin"><label class="form-label-admin">Icon (FA class)</label><input type="text" name="cat_icon" class="form-control-admin" value="fa-tools" placeholder="fa-wind"></div>
                    <div class="form-group-admin"><label class="form-label-admin">Color</label><input type="color" name="cat_color" class="form-control-admin" value="#3b82f6"></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn-outline-sm" onclick="closeModal('addCatModal')">Cancel</button><button type="submit" class="btn-primary-sm"><i class="fa-solid fa-check"></i> Add</button></div>
        </form>
    </div>
</div>

<!-- Edit Category Modal -->
<div class="modal-overlay" id="editCatModal">
    <div class="modal">
        <div class="modal-header"><span class="modal-title">Edit Category</span><button class="modal-close" onclick="closeModal('editCatModal')"><i class="fa-solid fa-xmark"></i></button></div>
        <form method="POST">
            <input type="hidden" name="action" value="edit_category">
            <input type="hidden" name="cat_id" id="editCatId">
            <div class="modal-body">
                <div class="form-group-admin"><label class="form-label-admin">Category Name *</label><input type="text" name="cat_name" id="editCatName" class="form-control-admin" required></div>
                <div class="two-col-form">
                    <div class="form-group-admin"><label class="form-label-admin">Icon (FA class)</label><input type="text" name="cat_icon" id="editCatIcon" class="form-control-admin"></div>
                    <div class="form-group-admin"><label class="form-label-admin">Color</label><input type="color" name="cat_color" id="editCatColor" class="form-control-admin"></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn-outline-sm" onclick="closeModal('editCatModal')">Cancel</button><button type="submit" class="btn-primary-sm"><i class="fa-solid fa-check"></i> Save</button></div>
        </form>
    </div>
</div>

<!-- Add Service Modal -->
<div class="modal-overlay" id="addSvcModal">
    <div class="modal">
        <div class="modal-header"><span class="modal-title">Add Service</span><button class="modal-close" onclick="closeModal('addSvcModal')"><i class="fa-solid fa-xmark"></i></button></div>
        <form method="POST">
            <input type="hidden" name="action" value="add_service">
            <div class="modal-body">
                <div class="form-group-admin"><label class="form-label-admin">Category *</label>
                    <select name="svc_cat" class="form-control-admin" required>
                        <option value="">— Select Category —</option>
                        <?php foreach ($categories as $c): ?><option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group-admin"><label class="form-label-admin">Service Name *</label><input type="text" name="svc_name" class="form-control-admin" required placeholder="e.g. AC Gas Refilling"></div>
                <div class="two-col-form">
                    <div class="form-group-admin"><label class="form-label-admin">Base Price (₹) *</label><input type="number" name="svc_price" class="form-control-admin" min="1" required></div>
                    <div class="form-group-admin"><label class="form-label-admin">Duration (min)</label><input type="number" name="svc_duration" class="form-control-admin" value="60" min="15"></div>
                </div>
                <div class="form-group-admin"><label class="form-label-admin">Description</label><textarea name="svc_desc" class="form-control-admin" rows="2" placeholder="Optional description"></textarea></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn-outline-sm" onclick="closeModal('addSvcModal')">Cancel</button><button type="submit" class="btn-primary-sm"><i class="fa-solid fa-check"></i> Add</button></div>
        </form>
    </div>
</div>

<!-- Edit Service Modal -->
<div class="modal-overlay" id="editSvcModal">
    <div class="modal">
        <div class="modal-header"><span class="modal-title">Edit Service</span><button class="modal-close" onclick="closeModal('editSvcModal')"><i class="fa-solid fa-xmark"></i></button></div>
        <form method="POST">
            <input type="hidden" name="action" value="edit_service">
            <input type="hidden" name="svc_id" id="editSvcId">
            <div class="modal-body">
                <div class="form-group-admin"><label class="form-label-admin">Service Name *</label><input type="text" name="svc_name" id="editSvcName" class="form-control-admin" required></div>
                <div class="two-col-form">
                    <div class="form-group-admin"><label class="form-label-admin">Base Price (₹)</label><input type="number" name="svc_price" id="editSvcPrice" class="form-control-admin" min="1"></div>
                    <div class="form-group-admin"><label class="form-label-admin">Duration (min)</label><input type="number" name="svc_duration" id="editSvcDuration" class="form-control-admin" min="15"></div>
                </div>
                <div class="form-group-admin"><label class="form-label-admin">Description</label><textarea name="svc_desc" id="editSvcDesc" class="form-control-admin" rows="2"></textarea></div>
            </div>
            <div class="modal-footer"><button type="button" class="btn-outline-sm" onclick="closeModal('editSvcModal')">Cancel</button><button type="submit" class="btn-primary-sm"><i class="fa-solid fa-check"></i> Save</button></div>
        </form>
    </div>
</div>

<script>
function openModal(id)  { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }

function openEditCat(cat) {
    document.getElementById('editCatId').value    = cat.id;
    document.getElementById('editCatName').value  = cat.name;
    document.getElementById('editCatIcon').value  = cat.icon;
    document.getElementById('editCatColor').value = cat.color_hex;
    openModal('editCatModal');
}

function openEditSvc(svc) {
    document.getElementById('editSvcId').value       = svc.id;
    document.getElementById('editSvcName').value     = svc.name;
    document.getElementById('editSvcPrice').value    = svc.base_price;
    document.getElementById('editSvcDuration').value = svc.duration_minutes;
    document.getElementById('editSvcDesc').value     = svc.description || '';
    openModal('editSvcModal');
}

function filterByCat(catId) {
    const items = document.querySelectorAll('.svc-item');
    let shown = 0;
    items.forEach(el => {
        const show = !catId || el.dataset.cat == catId;
        el.style.display = show ? 'flex' : 'none';
        if (show) shown++;
    });
    document.getElementById('svcCount').textContent = shown;
}

document.addEventListener('keydown', e => { if (e.key==='Escape') document.querySelectorAll('.modal-overlay.open').forEach(m=>m.classList.remove('open')); });

document.getElementById('hamburger')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.add('open');document.getElementById('sidebarOverlay').classList.add('active');document.body.style.overflow='hidden';});
document.getElementById('sidebarOverlay')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.remove('open');document.getElementById('sidebarOverlay').classList.remove('active');document.body.style.overflow='';});
</script>
</body></html>
