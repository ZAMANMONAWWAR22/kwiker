<?php
require_once '../../config/auth.php';
requireSeeker();
require_once '../../config/db.php';

// Guard: must have category from step1
if (empty($_SESSION['booking']['category_id'])) {
    header('Location: /kwiker/seeker/book/step1-appliance.php');
    exit;
}

$catId = (int)$_SESSION['booking']['category_id'];

// POST: save selections → go to step3
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $serviceId = (int)($_POST['service_id'] ?? 0);
    $notes     = trim($_POST['issue_notes'] ?? '');

    if (!$serviceId) {
        $error = 'Please select at least one service.';
    } else {
        $svc = $pdo->prepare('SELECT name, base_price FROM services WHERE id=? AND category_id=?');
        $svc->execute([$serviceId, $catId]);
        $svcRow = $svc->fetch();

        if (!$svcRow) { $error = 'Invalid service selected.'; }
        else {
            $_SESSION['booking']['service_id']   = $serviceId;
            $_SESSION['booking']['service_name'] = $svcRow['name'];
            $_SESSION['booking']['amount']       = $svcRow['base_price'];
            $_SESSION['booking']['issue_notes']  = $notes;
            header('Location: /kwiker/seeker/book/step3-datetime.php');
            exit;
        }
    }
}

// Load category + services
$cat = $pdo->prepare('SELECT * FROM service_categories WHERE id=?');
$cat->execute([$catId]);
$cat = $cat->fetch();

$services = $pdo->prepare("SELECT * FROM services WHERE category_id=? AND status='active' ORDER BY base_price");
$services->execute([$catId]);
$services = $services->fetchAll();

if (!$cat) { header('Location: /kwiker/seeker/book/step1-appliance.php'); exit; }

$selectedSvc = (int)($_POST['service_id'] ?? $_SESSION['booking']['service_id'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>Describe Issue – Kwiker</title>
    <link rel="stylesheet" href="/kwiker/assets/css/seeker.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

<!-- App Bar -->
<div class="app-bar">
    <div class="app-bar-row">
        <a href="/kwiker/seeker/book/step1-appliance.php" class="icon-btn" style="background:rgba(255,255,255,0.15);">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div style="flex:1;text-align:center;">
            <div class="app-bar-name" style="font-size:15px;"><?= htmlspecialchars($cat['name']) ?></div>
        </div>
        <div style="width:36px;"></div>
    </div>
</div>

<!-- Step Indicator -->
<div class="step-indicator">
    <div class="step active">
        <div class="step-circle">1</div>
        <div class="step-label">Service</div>
    </div>
    <div class="step">
        <div class="step-circle">2</div>
        <div class="step-label">Date &amp; Time</div>
    </div>
    <div class="step">
        <div class="step-circle">3</div>
        <div class="step-label">Technician</div>
    </div>
    <div class="step">
        <div class="step-circle">4</div>
        <div class="step-label">Confirm</div>
    </div>
</div>

<form method="POST" id="step2Form">
<div class="page-content" style="padding-bottom:120px;">

    <?php if (!empty($error)): ?>
    <div style="background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px 14px;font-size:13px;font-weight:600;margin-bottom:16px;display:flex;gap:8px;align-items:center;">
        <i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?>
    </div>
    <?php endif; ?>

    <p style="font-size:13.5px;font-weight:600;color:var(--text);margin-bottom:14px;">What service do you need?</p>

    <div class="issue-list">
        <?php foreach ($services as $svc): ?>
        <label class="issue-item <?= $selectedSvc===$svc['id']?'selected':'' ?>" onclick="selectSvc(this, <?= $svc['id'] ?>)">
            <div class="issue-checkbox">
                <?php if ($selectedSvc===$svc['id']): ?><i class="fa-solid fa-check" style="font-size:11px;"></i><?php endif; ?>
            </div>
            <div style="flex:1;">
                <div class="issue-label"><?= htmlspecialchars($svc['name']) ?></div>
                <?php if ($svc['description']): ?>
                    <div style="font-size:11.5px;color:var(--muted);margin-top:2px;"><?= htmlspecialchars($svc['description']) ?></div>
                <?php endif; ?>
            </div>
            <div style="font-weight:700;font-size:13px;color:var(--text);flex-shrink:0;">₹<?= number_format($svc['base_price']) ?></div>
        </label>
        <?php endforeach; ?>
    </div>

    <input type="hidden" name="service_id" id="serviceIdInput" value="<?= $selectedSvc ?>">

    <div class="form-group mt-20">
        <label class="form-label">Additional Details <span style="color:var(--muted);font-weight:400;">(optional)</span></label>
        <textarea name="issue_notes" class="form-control" rows="3" placeholder="Describe the issue in detail…"><?= htmlspecialchars($_SESSION['booking']['issue_notes'] ?? '') ?></textarea>
    </div>

</div>

<!-- Sticky Continue Button -->
<div style="position:fixed;bottom:0;left:50%;transform:translateX(-50%);width:100%;max-width:480px;padding:16px 20px;background:white;border-top:1px solid var(--border);z-index:100;">
    <button type="submit" class="btn-primary">
        <i class="fa-solid fa-arrow-right"></i> Continue
    </button>
</div>
</form>

<script>
function selectSvc(el, id) {
    document.querySelectorAll('.issue-item').forEach(i => {
        i.classList.remove('selected');
        i.querySelector('.issue-checkbox').innerHTML = '';
    });
    el.classList.add('selected');
    el.querySelector('.issue-checkbox').innerHTML = '<i class="fa-solid fa-check" style="font-size:11px;"></i>';
    document.getElementById('serviceIdInput').value = id;
}
</script>
</body>
</html>
