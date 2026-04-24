<?php
require_once '../config/auth.php';
requireTechnician();
require_once '../config/db.php';

$techId = (int)($_SESSION['profile_id'] ?? 0);
$userId = (int)($_SESSION['auth_id']    ?? 0);

function loadTechProfile(PDO $pdo, int $techId): ?array {
    $s = $pdo->prepare("
        SELECT t.*, u.name, u.phone, u.email, u.password,
               sc.name AS category_name
        FROM   technicians t
        JOIN   users u ON t.user_id = u.id
        LEFT JOIN service_categories sc ON t.category_id = sc.id
        WHERE  t.id = ?
    ");
    $s->execute([$techId]);
    return $s->fetch() ?: null;
}

$profile = loadTechProfile($pdo, $techId);
if (!$profile) { header('Location: /kwiker/login.php'); exit; }

$flash  = $_SESSION['tech_profile_flash'] ?? null;
unset($_SESSION['tech_profile_flash']);
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    /* ── Toggle availability ── */
    if ($action === 'toggle_availability') {
        $next = match($profile['availability']) {
            'available' => 'busy',
            'busy'      => 'offline',
            default     => 'available',
        };
        $pdo->prepare('UPDATE technicians SET availability=? WHERE id=?')->execute([$next, $techId]);
        $_SESSION['tech_profile_flash'] = ['type'=>'success','text'=>'Availability updated to '.ucfirst($next).'.'];
        header('Location: /kwiker/technician/profile.php');
        exit;
    }

    /* ── Update profile ── */
    if ($action === 'update_profile') {
        $name  = trim($_POST['name']  ?? '');
        $phone = preg_replace('/\D+/', '', $_POST['phone'] ?? '');
        $city  = trim($_POST['city']  ?? '');
        $catId = (int)($_POST['category_id'] ?? 0);

        if (strlen($name) < 2)   $errors[] = 'Name must be at least 2 characters.';
        if (strlen($phone) < 10) $errors[] = 'Enter a valid 10-digit phone number.';

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE users SET name=?, phone=? WHERE id=?')
                    ->execute([$name, $phone, $userId]);
                $pdo->prepare('UPDATE technicians SET city=?, category_id=? WHERE id=?')
                    ->execute([$city ?: null, $catId ?: null, $techId]);
                $pdo->commit();
                $_SESSION['auth_name'] = $name;
                $_SESSION['tech_profile_flash'] = ['type'=>'success','text'=>'Profile updated successfully.'];
                header('Location: /kwiker/technician/profile.php');
                exit;
            } catch (PDOException $e) {
                $pdo->rollBack();
                $errors[] = $e->getCode() === '23000'
                    ? 'That phone number is already in use.'
                    : 'Could not update profile. Please try again.';
            }
        }
    }

    /* ── Change password ── */
    if ($action === 'change_password') {
        $cur     = $_POST['current_password'] ?? '';
        $new     = $_POST['new_password']     ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (!$cur || !$new || !$confirm) {
            $errors[] = 'Please fill all password fields.';
        } elseif (!password_verify($cur, $profile['password'])) {
            $errors[] = 'Current password is incorrect.';
        } elseif (strlen($new) < 6) {
            $errors[] = 'New password must be at least 6 characters.';
        } elseif ($new !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }

        if (!$errors) {
            $pdo->prepare('UPDATE users SET password=? WHERE id=?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
            $_SESSION['tech_profile_flash'] = ['type'=>'success','text'=>'Password changed successfully.'];
            header('Location: /kwiker/technician/profile.php');
            exit;
        }
    }

    $profile = loadTechProfile($pdo, $techId);
}

$categories = $pdo->query("SELECT id, name FROM service_categories WHERE status='active' ORDER BY name")->fetchAll();
$notifCount = (int)$pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0')
    ->execute([$userId]) ? 0 : 0;
$nS = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');
$nS->execute([$userId]); $notifCount = (int)$nS->fetchColumn();

function initials(string $n): string {
    $p = explode(' ', trim($n));
    $i = strtoupper(substr($p[0],0,1));
    if (isset($p[1])) $i .= strtoupper(substr($p[1],0,1));
    return $i;
}

$availColors = ['available'=>'#22c55e','busy'=>'#f97316','offline'=>'#94a3b8'];
$activePage  = 'profile';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>My Profile – Kwiker</title>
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
            <div class="app-bar-name" style="font-size:16px;">My Profile</div>
        </div>
        <a href="/kwiker/technician/logout.php" class="icon-btn" style="background:rgba(255,255,255,0.15);" title="Logout">
            <i class="fa-solid fa-right-from-bracket"></i>
        </a>
    </div>
</div>

<div class="page-content" style="padding-bottom:96px;">

    <!-- Flash / Errors -->
    <?php if ($flash): ?>
    <div style="background:<?= $flash['type']==='success'?'#dcfce7':'#fee2e2' ?>;border-left:4px solid <?= $flash['type']==='success'?'var(--green)':'var(--red)' ?>;border-radius:10px;padding:12px 14px;margin-bottom:14px;">
        <div style="font-size:13px;font-weight:600;color:<?= $flash['type']==='success'?'#166534':'#b91c1c' ?>;"><?= htmlspecialchars($flash['text']) ?></div>
    </div>
    <?php endif; ?>
    <?php if ($errors): ?>
    <div style="background:#fee2e2;border-left:4px solid var(--red);border-radius:10px;padding:12px 14px;margin-bottom:14px;">
        <?php foreach ($errors as $e): ?><div style="font-size:13px;font-weight:600;color:#b91c1c;"><?= htmlspecialchars($e) ?></div><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Profile Card -->
    <div class="card" style="margin-bottom:14px;text-align:center;padding:24px 20px;">
        <div style="width:72px;height:72px;border-radius:50%;background:linear-gradient(135deg,#1e40af,#2563eb);display:flex;align-items:center;justify-content:center;font-weight:800;font-size:24px;color:white;margin:0 auto 12px;">
            <?= initials($profile['name']) ?>
        </div>
        <div style="font-size:18px;font-weight:800;color:var(--text);"><?= htmlspecialchars($profile['name']) ?></div>
        <div style="font-size:13px;color:var(--muted);margin-top:3px;"><?= htmlspecialchars($profile['category_name'] ?? 'Technician') ?></div>

        <!-- Ratings -->
        <div style="display:flex;justify-content:center;gap:3px;margin:10px 0 4px;">
            <?php for($s=1;$s<=5;$s++): ?>
                <i class="fa-solid fa-star" style="font-size:14px;color:<?= $s<=$profile['rating']?'var(--yellow)':'#e2e8f0' ?>;"></i>
            <?php endfor; ?>
        </div>
        <div style="font-size:12.5px;color:var(--muted);"><?= number_format($profile['rating'],1) ?> rating · <?= number_format($profile['total_jobs']) ?> jobs completed</div>

        <!-- Availability toggle -->
        <div style="margin-top:14px;">
            <form method="POST" style="display:inline;">
                <input type="hidden" name="action" value="toggle_availability">
                <button type="submit" style="background:<?= $availColors[$profile['availability']] ?>22;border:2px solid <?= $availColors[$profile['availability']] ?>;color:<?= $availColors[$profile['availability']] ?>;border-radius:20px;padding:6px 18px;font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit;display:inline-flex;align-items:center;gap:7px;">
                    <span style="width:8px;height:8px;border-radius:50%;background:<?= $availColors[$profile['availability']] ?>;"></span>
                    <?= ucfirst($profile['availability']) ?> — tap to change
                </button>
            </form>
        </div>
    </div>

    <!-- Edit Profile -->
    <div class="card" style="margin-bottom:14px;">
        <div style="font-size:11px;color:var(--muted);font-weight:700;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:14px;">Profile Details</div>
        <form method="POST">
            <input type="hidden" name="action" value="update_profile">

            <div class="form-group">
                <label class="form-label">Name</label>
                <input class="form-control" type="text" name="name" maxlength="100" required value="<?= htmlspecialchars($profile['name']) ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Phone</label>
                <input class="form-control" type="tel" name="phone" maxlength="15" required value="<?= htmlspecialchars($profile['phone']) ?>">
            </div>
            <div class="form-group">
                <label class="form-label">City</label>
                <input class="form-control" type="text" name="city" maxlength="100" value="<?= htmlspecialchars($profile['city'] ?? '') ?>">
            </div>
            <div class="form-group" style="margin-bottom:18px;">
                <label class="form-label">Service Category</label>
                <select class="form-control" name="category_id">
                    <option value="">— Select Category —</option>
                    <?php foreach ($categories as $cat): ?>
                    <option value="<?= $cat['id'] ?>" <?= $profile['category_id']==$cat['id']?'selected':'' ?>><?= htmlspecialchars($cat['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <button type="submit" class="btn-primary">
                <i class="fa-solid fa-floppy-disk"></i> Save Profile
            </button>
        </form>
    </div>

    <!-- Change Password -->
    <div class="card" style="margin-bottom:14px;">
        <div style="font-size:11px;color:var(--muted);font-weight:700;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:14px;">Change Password</div>
        <form method="POST">
            <input type="hidden" name="action" value="change_password">
            <div class="form-group">
                <label class="form-label">Current Password</label>
                <input class="form-control" type="password" name="current_password" required>
            </div>
            <div class="form-group">
                <label class="form-label">New Password</label>
                <input class="form-control" type="password" name="new_password" minlength="6" required>
            </div>
            <div class="form-group" style="margin-bottom:18px;">
                <label class="form-label">Confirm New Password</label>
                <input class="form-control" type="password" name="confirm_password" minlength="6" required>
            </div>
            <button type="submit" class="btn-outline">
                <i class="fa-solid fa-key"></i> Update Password
            </button>
        </form>
    </div>

    <!-- Logout -->
    <a href="/kwiker/technician/logout.php" class="btn-outline" style="border-color:var(--red);color:var(--red);">
        <i class="fa-solid fa-right-from-bracket"></i> Logout
    </a>

</div>

<!-- Bottom Nav -->
<nav class="bottom-nav">
    <a href="/kwiker/technician/dashboard.php"    class="bottom-nav-item"><i class="fa-solid fa-house"></i>Home</a>
    <a href="/kwiker/technician/jobs.php"          class="bottom-nav-item"><i class="fa-solid fa-briefcase"></i>My Jobs</a>
    <a href="/kwiker/technician/earnings.php"      class="bottom-nav-item"><i class="fa-solid fa-indian-rupee-sign"></i>Earnings</a>
    <a href="/kwiker/technician/notifications.php" class="bottom-nav-item" style="position:relative;"><i class="fa-regular fa-bell"></i><?php if($notifCount>0):?><span style="position:absolute;top:8px;right:18px;width:8px;height:8px;background:var(--red);border-radius:50%;border:2px solid white;"></span><?php endif;?>Alerts</a>
    <a href="/kwiker/technician/profile.php"       class="bottom-nav-item active"><i class="fa-regular fa-user"></i>Profile</a>
</nav>

</body>
</html>
