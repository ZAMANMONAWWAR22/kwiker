<?php
require_once '../config/auth.php';
requireSeeker();
require_once '../config/db.php';

function loadSeekerProfile(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare("
        SELECT u.id, u.name, u.phone, u.password,
               sk.id AS seeker_id, sk.city, sk.address
        FROM users u
        LEFT JOIN seeks sk ON sk.user_id = u.id
        WHERE u.id = ? AND u.role = 'seeker'
        LIMIT 1
    ");
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

$userId = (int)($_SESSION['auth_id'] ?? 0);
if ($userId <= 0) {
    header('Location: /kwiker/login.php');
    exit;
}

$errors = [];
$flash  = $_SESSION['profile_flash'] ?? null;
unset($_SESSION['profile_flash']);

$profile = loadSeekerProfile($pdo, $userId);
if (!$profile) {
    header('Location: /kwiker/login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $name    = trim($_POST['name'] ?? '');
        $phone   = preg_replace('/\D+/', '', (string)($_POST['phone'] ?? ''));
        $city    = trim($_POST['city'] ?? '');
        $address = trim($_POST['address'] ?? '');

        if ($name === '' || mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            $errors[] = 'Name must be between 2 and 100 characters.';
        }
        if ($phone === '' || strlen($phone) < 10 || strlen($phone) > 15) {
            $errors[] = 'Please enter a valid phone number.';
        }
        if (mb_strlen($city) > 100) {
            $errors[] = 'City cannot exceed 100 characters.';
        }
        if (mb_strlen($address) > 1000) {
            $errors[] = 'Address cannot exceed 1000 characters.';
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();

                $upUser = $pdo->prepare('UPDATE users SET name = ?, phone = ? WHERE id = ?');
                $upUser->execute([$name, $phone, $userId]);

                if (!empty($profile['seeker_id'])) {
                    $upSeek = $pdo->prepare('UPDATE seeks SET city = ?, address = ? WHERE id = ?');
                    $upSeek->execute([$city !== '' ? $city : null, $address !== '' ? $address : null, $profile['seeker_id']]);
                } else {
                    $insSeek = $pdo->prepare('INSERT INTO seeks (user_id, city, address) VALUES (?, ?, ?)');
                    $insSeek->execute([$userId, $city !== '' ? $city : null, $address !== '' ? $address : null]);
                }

                $pdo->commit();
                $_SESSION['auth_name'] = $name;
                $_SESSION['profile_flash'] = ['type' => 'success', 'text' => 'Profile updated successfully.'];
                header('Location: /kwiker/seeker/profile.php');
                exit;
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e->getCode() === '23000') {
                    $errors[] = 'That phone number is already linked to another account.';
                } else {
                    $errors[] = 'Unable to update profile right now. Please try again.';
                }
            }
        }
    } elseif ($action === 'change_password') {
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword     = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $errors[] = 'Please fill all password fields.';
        } elseif (!password_verify($currentPassword, $profile['password'])) {
            $errors[] = 'Current password is incorrect.';
        } elseif (strlen($newPassword) < 6) {
            $errors[] = 'New password must be at least 6 characters.';
        } elseif ($newPassword !== $confirmPassword) {
            $errors[] = 'New password and confirm password do not match.';
        }

        if (!$errors) {
            $hash = password_hash($newPassword, PASSWORD_DEFAULT);
            $upPwd = $pdo->prepare('UPDATE users SET password = ? WHERE id = ?');
            $upPwd->execute([$hash, $userId]);
            $_SESSION['profile_flash'] = ['type' => 'success', 'text' => 'Password changed successfully.'];
            header('Location: /kwiker/seeker/profile.php');
            exit;
        }
    }

    $profile = loadSeekerProfile($pdo, $userId);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0">
    <title>Profile - Kwiker</title>
    <link rel="stylesheet" href="/kwiker/assets/css/seeker.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>

<div class="app-bar">
    <div class="app-bar-row">
        <a href="/kwiker/seeker/dashboard.php" class="icon-btn" style="background:rgba(255,255,255,0.15);">
            <i class="fa-solid fa-arrow-left"></i>
        </a>
        <div style="flex:1;text-align:center;">
            <div class="app-bar-name" style="font-size:16px;">My Profile</div>
        </div>
        <a href="/kwiker/seeker/logout.php" class="icon-btn" title="Logout" style="background:rgba(255,255,255,0.15);">
            <i class="fa-solid fa-right-from-bracket"></i>
        </a>
    </div>
</div>

<div class="page-content" style="padding-bottom:96px;">
    <?php if ($flash): ?>
        <div class="card" style="border-left:4px solid <?= $flash['type'] === 'success' ? 'var(--green)' : 'var(--red)' ?>;margin-bottom:12px;padding:12px 14px;">
            <div style="font-size:13px;font-weight:600;color:<?= $flash['type'] === 'success' ? '#166534' : '#b91c1c' ?>;">
                <?= htmlspecialchars($flash['text']) ?>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="card" style="border-left:4px solid var(--red);margin-bottom:12px;padding:12px 14px;">
            <?php foreach ($errors as $err): ?>
                <div style="font-size:13px;font-weight:600;color:#b91c1c;"><?= htmlspecialchars($err) ?></div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="card" style="margin-bottom:14px;">
        <div style="font-size:11px;color:var(--muted);font-weight:700;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:14px;">Profile Details</div>
        <form method="POST" action="/kwiker/seeker/profile.php">
            <input type="hidden" name="action" value="update_profile">

            <div class="form-group">
                <label class="form-label" for="name">Name</label>
                <input class="form-control" type="text" name="name" id="name" maxlength="100" required
                       value="<?= htmlspecialchars($profile['name'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label class="form-label" for="phone">Phone</label>
                <input class="form-control" type="tel" name="phone" id="phone" maxlength="15" required
                       value="<?= htmlspecialchars($profile['phone'] ?? '') ?>">
            </div>

            <div class="form-group">
                <label class="form-label" for="city">City</label>
                <input class="form-control" type="text" name="city" id="city" maxlength="100"
                       value="<?= htmlspecialchars($profile['city'] ?? '') ?>">
            </div>

            <div class="form-group" style="margin-bottom:18px;">
                <label class="form-label" for="address">Address</label>
                <textarea class="form-control" name="address" id="address" rows="3" maxlength="1000" placeholder="Enter your full address"><?= htmlspecialchars($profile['address'] ?? '') ?></textarea>
            </div>

            <button class="btn-primary" type="submit">
                <i class="fa-solid fa-floppy-disk"></i> Save Profile
            </button>
        </form>
    </div>

    <div class="card" style="margin-bottom:14px;">
        <div style="font-size:11px;color:var(--muted);font-weight:700;text-transform:uppercase;letter-spacing:0.5px;margin-bottom:14px;">Change Password</div>
        <form method="POST" action="/kwiker/seeker/profile.php">
            <input type="hidden" name="action" value="change_password">

            <div class="form-group">
                <label class="form-label" for="current_password">Current Password</label>
                <input class="form-control" type="password" name="current_password" id="current_password" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="new_password">New Password</label>
                <input class="form-control" type="password" name="new_password" id="new_password" minlength="6" required>
            </div>

            <div class="form-group" style="margin-bottom:18px;">
                <label class="form-label" for="confirm_password">Confirm Password</label>
                <input class="form-control" type="password" name="confirm_password" id="confirm_password" minlength="6" required>
            </div>

            <button class="btn-outline" type="submit">
                <i class="fa-solid fa-key"></i> Update Password
            </button>
        </form>
    </div>

    <a href="/kwiker/seeker/logout.php" class="btn-outline" style="border-color:var(--red);color:var(--red);">
        <i class="fa-solid fa-right-from-bracket"></i> Logout
    </a>
</div>

<nav class="bottom-nav">
    <a href="/kwiker/seeker/dashboard.php" class="bottom-nav-item"><i class="fa-solid fa-house"></i>Home</a>
    <a href="/kwiker/seeker/book/step1-appliance.php" class="bottom-nav-item"><i class="fa-solid fa-plus-circle"></i>Book</a>
    <a href="/kwiker/seeker/bookings.php" class="bottom-nav-item"><i class="fa-solid fa-calendar-check"></i>Bookings</a>
    <a href="/kwiker/seeker/profile.php" class="bottom-nav-item active"><i class="fa-regular fa-user"></i>Profile</a>
</nav>

</body>
</html>
