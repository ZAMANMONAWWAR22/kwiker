<?php
require_once 'config/auth.php';
require_once 'config/db.php';

// Redirect if already logged in
if (isLoggedIn()) {
    $role = currentRole();
    if ($role === 'admin')      { header('Location: /kwiker/admin/dashboard.php');       exit; }
    if ($role === 'seeker')     { header('Location: /kwiker/seeker/dashboard.php');      exit; }
    if ($role === 'technician') { header('Location: /kwiker/technician/dashboard.php');  exit; }
}

$error   = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $role     = trim($_POST['role']     ?? 'admin');
    $phone    = trim($_POST['phone']    ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($phone) || empty($password)) {
        $error = 'Please enter your mobile number and password.';
    } else {
        $phone = preg_replace('/\D/', '', $phone); // digits only

        // All roles live in the users table — just filter by role column
        $allowedStatuses = ($role === 'technician') ? ['active', 'inactive'] : ['active'];
        $stmt = $pdo->prepare('
            SELECT id, name, email, phone, password, role
            FROM   users
            WHERE  phone  = ?
              AND  role   = ?
              AND  status = "active"
            LIMIT 1
        ');
        $stmt->execute([$phone, $role]);

        $account = $stmt->fetch();

        if ($account && password_verify($password, $account['password'])) {
            session_regenerate_id(true);
            $_SESSION['auth_id']    = $account['id'];
            $_SESSION['auth_name']  = $account['name'];
            $_SESSION['auth_email'] = $account['email'] ?? $account['phone'];
            $_SESSION['role']       = $account['role'];  // use DB value

            // Store extension-table profile id for convenience
            if ($account['role'] === 'technician') {
                $ps = $pdo->prepare('SELECT id FROM technicians WHERE user_id = ?');
                $ps->execute([$account['id']]);
                $_SESSION['profile_id'] = (int)$ps->fetchColumn();
            } elseif ($account['role'] === 'seeker') {
                $ps = $pdo->prepare('SELECT id FROM seeks WHERE user_id = ?');
                $ps->execute([$account['id']]);
                $_SESSION['profile_id'] = (int)$ps->fetchColumn();
            }

            if ($account['role'] === 'admin') {
                header('Location: /kwiker/admin/dashboard.php');
            } elseif ($account['role'] === 'seeker') {
                header('Location: /kwiker/seeker/dashboard.php');
            } else {
                header('Location: /kwiker/technician/dashboard.php');
            }
            exit;
        } else {
            $error = 'Invalid credentials. Please check your mobile number and password.';
        }
    }
}

// Normalise legacy 'user' → 'seeker' if someone posts the old value
$activeRole = $_POST['role'] ?? 'admin';
if ($activeRole === 'user') $activeRole = 'seeker';
$activeRole = htmlspecialchars($activeRole);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kwiker – Login</title>
    <link rel="stylesheet" href="/kwiker/assets/css/login.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body>
    <div class="login-bg">
        <div class="login-card">

            <!-- Logo -->
            <div class="login-logo">
                <div class="logo-icon">
                    <svg width="38" height="38" viewBox="0 0 38 38" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <rect width="38" height="38" rx="10" fill="#1e40af"/>
                        <path d="M10 10 L18 19 L10 28" stroke="white" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M18 10 L26 19 L18 28" stroke="#93c5fd" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </div>
                <span class="logo-text">Kwiker</span>
            </div>

            <!-- Role Tabs -->
            <div class="role-tabs">
                <button type="button" class="role-tab <?= $activeRole === 'admin' ? 'active' : '' ?>" data-role="admin">
                    <i class="fa-solid fa-user-shield"></i> Admin
                </button>
                <button type="button" class="role-tab <?= $activeRole === 'seeker' ? 'active' : '' ?>" data-role="seeker">
                    <i class="fa-solid fa-user"></i> User
                </button>
                <button type="button" class="role-tab <?= $activeRole === 'technician' ? 'active' : '' ?>" data-role="technician">
                    <i class="fa-solid fa-screwdriver-wrench"></i> Technician
                </button>
            </div>

            <!-- Title -->
            <div class="login-title">
                <h2 id="loginTitle">
                    <?= $activeRole === 'admin' ? 'Admin Login' : ($activeRole === 'technician' ? 'Technician Login' : 'User Login') ?>

                </h2>
                <p>Welcome back! Please login to continue.</p>
            </div>

            <!-- Error / Success -->
            <?php if ($error): ?>
                <div class="alert alert-error">
                    <i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?>
                </div>
            <?php endif; ?>

            <!-- Login Form -->
            <form method="POST" action="/kwiker/login.php" id="loginForm">
                <input type="hidden" name="role" id="roleInput" value="<?= $activeRole ?>">

                <div class="form-group">
                    <label for="phone">Mobile Number</label>
                    <div class="input-with-prefix">
                        <span class="prefix">+91</span>
                        <input type="tel" id="phone" name="phone"
                               placeholder="Enter mobile number"
                               maxlength="10"
                               value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>"
                               required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="input-with-icon">
                        <input type="password" id="password" name="password"
                               placeholder="Enter your password"
                               required>
                        <button type="button" class="toggle-password" onclick="togglePassword()">
                            <i class="fa-regular fa-eye" id="eyeIcon"></i>
                        </button>
                    </div>
                </div>

                <div class="form-row">
                    <label class="checkbox-label">
                        <input type="checkbox" name="remember"> Remember me
                    </label>
                    <a href="#" class="forgot-link">Forgot Password?</a>
                </div>

                <button type="submit" class="btn-login">
                    <i class="fa-solid fa-right-to-bracket"></i> Login
                </button>
            </form>

            <div class="divider"><span>or login with</span></div>

            <button type="button" class="btn-otp" onclick="alert('OTP login coming soon!')">
                <i class="fa-solid fa-mobile-screen-button"></i> Login with OTP
            </button>

            <p class="terms">
                By continuing, you agree to our
                <a href="#">Terms &amp; Conditions</a> and
                <a href="#">Privacy Policy</a>
            </p>

            <!-- Demo Credentials hint -->
            <div class="demo-hint">
                <strong>Demo:</strong> Phone <code>9999999999</code> Admin &nbsp;|&nbsp;
                <code>9876543210</code> User &nbsp;|&nbsp; <code>8765432100</code> Tech
                &nbsp;|&nbsp; Password: <code>password</code>
            </div>
        </div>
    </div>

    <script>
        const tabs = document.querySelectorAll('.role-tab');
        const roleInput = document.getElementById('roleInput');
        const loginTitle = document.getElementById('loginTitle');
        const titles = { admin: 'Admin Login', seeker: 'User Login', technician: 'Technician Login' };

        tabs.forEach(tab => {
            tab.addEventListener('click', () => {
                tabs.forEach(t => t.classList.remove('active'));
                tab.classList.add('active');
                const role = tab.dataset.role;
                roleInput.value = role;
                loginTitle.textContent = titles[role];
            });
        });

        function togglePassword() {
            const pwd = document.getElementById('password');
            const icon = document.getElementById('eyeIcon');
            if (pwd.type === 'password') {
                pwd.type = 'text';
                icon.className = 'fa-regular fa-eye-slash';
            } else {
                pwd.type = 'password';
                icon.className = 'fa-regular fa-eye';
            }
        }
    </script>
</body>
</html>
