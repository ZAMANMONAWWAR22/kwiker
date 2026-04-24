<?php
require_once '../config/auth.php';
requireAdmin();
require_once '../config/db.php';

$fRating = (int)($_GET['rating'] ?? 0);
$fQ      = trim($_GET['q'] ?? '');
$pageNum = max(1,(int)($_GET['page'] ?? 1));
$perPage = 15;
$offset  = ($pageNum-1)*$perPage;

$where  = ['1=1'];
$params = [];
if ($fRating) { $where[] = 'r.rating = ?'; $params[] = $fRating; }
if ($fQ) { $where[] = '(su.name LIKE ? OR tu.name LIKE ? OR r.comment LIKE ?)'; $l="%$fQ%"; $params[]=$l;$params[]=$l;$params[]=$l; }
$whereStr = implode(' AND ', $where);

$cS=$pdo->prepare("SELECT COUNT(*) FROM reviews r JOIN seeks sk ON r.seeker_id=sk.id JOIN users su ON sk.user_id=su.id JOIN technicians t ON r.technician_id=t.id JOIN users tu ON t.user_id=tu.id WHERE $whereStr");
$cS->execute($params); $total=(int)$cS->fetchColumn();
$totalPages=max(1,ceil($total/$perPage));

$stmt = $pdo->prepare("
    SELECT r.*, su.name AS seeker_name, tu.name AS tech_name,
           b.booking_no, s.name AS service_name
    FROM reviews r
    JOIN seeks sk ON r.seeker_id=sk.id JOIN users su ON sk.user_id=su.id
    JOIN technicians t ON r.technician_id=t.id JOIN users tu ON t.user_id=tu.id
    JOIN bookings b ON r.booking_id=b.id
    JOIN services s ON b.service_id=s.id
    WHERE $whereStr
    ORDER BY r.created_at DESC
    LIMIT $perPage OFFSET $offset
");
$stmt->execute($params); $reviews = $stmt->fetchAll();

$avgRating = (float)$pdo->query('SELECT COALESCE(AVG(rating),0) FROM reviews')->fetchColumn();
$stats = [];
for ($i=5;$i>=1;$i--) {
    $c=(int)$pdo->prepare('SELECT COUNT(*) FROM reviews WHERE rating=?')->execute([$i]) ? 0 : 0;
    $s=$pdo->prepare('SELECT COUNT(*) FROM reviews WHERE rating=?'); $s->execute([$i]); $c=(int)$s->fetchColumn();
    $stats[$i] = $c;
}
$totalReviews = array_sum($stats);

$currentPage='reviews'; $pageTitle='Reviews'; $pageSubtitle='Customer feedback';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reviews – Kwiker Admin</title>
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
        <div class="page-header-left"><h1>Reviews</h1><p><?= number_format($total) ?> reviews found</p></div>
    </div>

    <!-- Rating Overview -->
    <div class="section-row col-2" style="margin-bottom:20px;">
        <div class="card" style="display:flex;align-items:center;gap:24px;">
            <div style="text-align:center;flex-shrink:0;">
                <div style="font-size:48px;font-weight:800;color:var(--text);line-height:1;"><?= number_format($avgRating,1) ?></div>
                <div style="display:flex;justify-content:center;gap:3px;margin:6px 0;">
                    <?php for($i=1;$i<=5;$i++): ?><i class="fa-solid fa-star" style="font-size:16px;color:<?= $i<=$avgRating?'var(--yellow)':'#e2e8f0' ?>;"></i><?php endfor; ?>
                </div>
                <div style="font-size:12px;color:var(--muted);"><?= number_format($totalReviews) ?> reviews</div>
            </div>
            <div style="flex:1;">
                <?php for($i=5;$i>=1;$i--): $pct = $totalReviews>0?round($stats[$i]/$totalReviews*100):0; ?>
                <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px;">
                    <span style="font-size:12px;font-weight:600;width:10px;"><?= $i ?></span>
                    <i class="fa-solid fa-star" style="font-size:11px;color:var(--yellow);"></i>
                    <div style="flex:1;height:8px;background:#f1f5f9;border-radius:4px;overflow:hidden;">
                        <div style="width:<?= $pct ?>%;height:100%;background:var(--yellow);border-radius:4px;"></div>
                    </div>
                    <span style="font-size:12px;color:var(--muted);width:30px;"><?= $stats[$i] ?></span>
                </div>
                <?php endfor; ?>
            </div>
        </div>
        <div class="card">
            <div class="table-toolbar" style="margin-bottom:0;">
                <div class="search-input-wrap">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <form method="GET"><input type="hidden" name="rating" value="<?= $fRating ?>"><input class="search-input" name="q" value="<?= htmlspecialchars($fQ) ?>" placeholder="Search customer, technician, comment…"></form>
                </div>
                <form method="GET" style="display:flex;gap:8px;">
                    <input type="hidden" name="q" value="<?= htmlspecialchars($fQ) ?>">
                    <select name="rating" class="filter-select" style="width:auto;" onchange="this.form.submit()">
                        <option value="">All Ratings</option>
                        <?php for($i=5;$i>=1;$i--): ?><option value="<?= $i ?>" <?= $fRating===$i?'selected':'' ?>><?= $i ?> Star</option><?php endfor; ?>
                    </select>
                    <a href="reviews.php" class="btn-icon"><i class="fa-solid fa-xmark"></i></a>
                </form>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="table-responsive">
            <table>
                <thead><tr><th>Booking</th><th>Customer</th><th>Technician</th><th>Service</th><th>Rating</th><th>Comment</th><th>Date</th></tr></thead>
                <tbody>
                <?php foreach ($reviews as $rv): ?>
                <tr>
                    <td><span class="booking-no">#<?= htmlspecialchars($rv['booking_no']) ?></span></td>
                    <td style="font-size:12.5px;font-weight:600;"><?= htmlspecialchars($rv['seeker_name']) ?></td>
                    <td style="font-size:12.5px;"><?= htmlspecialchars($rv['tech_name']) ?></td>
                    <td style="font-size:12px;color:var(--muted);"><?= htmlspecialchars($rv['service_name']) ?></td>
                    <td>
                        <div style="display:flex;gap:2px;">
                            <?php for($i=1;$i<=5;$i++): ?><i class="fa-solid fa-star" style="font-size:12px;color:<?= $i<=$rv['rating']?'var(--yellow)':'#e2e8f0' ?>;"></i><?php endfor; ?>
                        </div>
                    </td>
                    <td style="font-size:12.5px;max-width:260px;color:var(--muted);"><?= $rv['comment'] ? htmlspecialchars(mb_strimwidth($rv['comment'],0,80,'…')) : '<span style="color:#cbd5e1;">—</span>' ?></td>
                    <td style="font-size:12px;color:var(--muted);white-space:nowrap;"><?= date('d M Y', strtotime($rv['created_at'])) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($reviews)): ?><tr><td colspan="7"><div class="empty-state"><i class="fa-regular fa-star"></i><p>No reviews found.</p></div></td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="pagination">
            <div class="pagination-info">Showing <?= min(($pageNum-1)*$perPage+1,$total) ?>–<?= min($pageNum*$perPage,$total) ?> of <?= number_format($total) ?></div>
            <div class="pagination-btns">
                <?php if($pageNum>1): ?><a href="?<?= http_build_query(array_filter(['q'=>$fQ,'rating'=>$fRating,'page'=>$pageNum-1])) ?>" class="page-btn"><i class="fa-solid fa-chevron-left"></i></a><?php endif; ?>
                <?php for($i=max(1,$pageNum-2);$i<=min($totalPages,$pageNum+2);$i++): ?><a href="?<?= http_build_query(array_filter(['q'=>$fQ,'rating'=>$fRating,'page'=>$i])) ?>" class="page-btn <?= $i===$pageNum?'active':'' ?>"><?= $i ?></a><?php endfor; ?>
                <?php if($pageNum<$totalPages): ?><a href="?<?= http_build_query(array_filter(['q'=>$fQ,'rating'=>$fRating,'page'=>$pageNum+1])) ?>" class="page-btn"><i class="fa-solid fa-chevron-right"></i></a><?php endif; ?>
            </div>
        </div>
    </div>

</main></div></div>
<script>
document.getElementById('hamburger')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.add('open');document.getElementById('sidebarOverlay').classList.add('active');document.body.style.overflow='hidden';});
document.getElementById('sidebarOverlay')?.addEventListener('click',()=>{document.getElementById('sidebar').classList.remove('open');document.getElementById('sidebarOverlay').classList.remove('active');document.body.style.overflow='';});
</script>
</body></html>
