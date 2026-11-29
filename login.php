<?php
session_start();
require_once 'config/db.php';
require_once 'lib/account_moderation.php';
ensureAccountModerationColumns($pdo);

// Điều hướng nếu đã đăng nhập
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] === 'admin') {
        header('Location: admin_dashboard.php');
    } else {
        header('Location: index.php');
    }
    exit;
}

$error_msg = '';
$success_msg = '';

if (isset($_SESSION['auth_success_flash'])) {
    $success_msg = $_SESSION['auth_success_flash'];
    unset($_SESSION['auth_success_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($email) || empty($password)) {
        $error_msg = 'Please enter both email and password.';
    } else {
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS user_permissions (
                id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL,
                permission_key VARCHAR(100) NOT NULL, granted_by INT DEFAULT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY unique_user_permission (user_id, permission_key),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (granted_by) REFERENCES users(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? OR phone = ? LIMIT 1");
            $stmt->execute([$email, $email]);
            $user = $stmt->fetch();

            if ($user) {
                if (!empty($user['is_banned'])) {
                    $error_msg = 'This account is locked' . (!empty($user['ban_reason']) ? ': ' . $user['ban_reason'] : '.') . ' Please contact an administrator.';
                    $user = false;
                }
            }
            if ($user) {
                $is_pwd_valid = password_verify($password, $user['password']) || ($password === $user['password']);
                if ($is_pwd_valid) {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['fullname'] = $user['fullname'];
                    $_SESSION['email'] = $user['email'];
                    $permissionsStmt = $pdo->prepare("SELECT permission_key FROM user_permissions WHERE user_id = ?");
                    $permissionsStmt->execute([$user['id']]);
                    $_SESSION['permissions'] = $permissionsStmt->fetchAll(PDO::FETCH_COLUMN);

                    if ($user['role'] === 'admin') {
                        header('Location: admin_dashboard.php');
                    } else {
                        header('Location: index.php');
                    }
                    exit;
                } else {
                    $error_msg = 'Incorrect password.';
                }
            } else {
                $error_msg = 'This account does not exist.';
            }
        } catch (PDOException $e) {
            $error_msg = 'Database connection error. Please check MySQL.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In | FUCSPORTS</title>
    
    <!-- Google Fonts & Font Awesome -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: #f2f3f5;
            color: #1a1a1a;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 24px 16px;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
        }

        .auth-card-wrap {
            width: 100%;
            max-width: 440px;
            margin: 0 auto;
        }

        .auth-card {
            background: #ffffff;
            border-radius: 24px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.03);
            border: 1px solid rgba(0, 0, 0, 0.06);
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }

        .auth-card-body {
            padding: 40px 36px 32px;
        }

        .auth-title {
            font-size: 1.45rem;
            font-weight: 700;
            color: #111111;
            text-align: center;
            margin-bottom: 24px;
            letter-spacing: -0.2px;
        }

        .auth-form-group {
            margin-bottom: 14px;
            position: relative;
        }

        .auth-input {
            width: 100%;
            height: 50px;
            padding: 0 16px;
            background: #ffffff;
            border: 1px solid #d4d4d8;
            border-radius: 8px;
            font-family: inherit;
            font-size: 0.92rem;
            color: #18181b;
            outline: none;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }

        .auth-input::placeholder {
            color: #71717a;
            font-weight: 400;
        }

        .auth-input:focus {
            border-color: #27272a;
            box-shadow: 0 0 0 2px rgba(39, 39, 42, 0.08);
        }

        .auth-input.with-eye {
            padding-right: 44px;
        }

        .auth-eye-btn {
            position: absolute;
            right: 14px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: #71717a;
            cursor: pointer;
            padding: 4px;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .auth-eye-btn:hover {
            color: #18181b;
        }

        .auth-btn-submit {
            width: 100%;
            height: 48px;
            background-color: #737373;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-family: inherit;
            font-size: 0.95rem;
            font-weight: 500;
            cursor: pointer;
            margin-top: 6px;
            transition: background-color 0.15s ease;
        }

        .auth-btn-submit:hover {
            background-color: #525252;
        }

        .auth-btn-submit:active {
            background-color: #404040;
        }

        .auth-links-center {
            text-align: center;
            margin-top: 24px;
        }

        .auth-link {
            display: inline-block;
            color: #52525b;
            font-size: 0.85rem;
            text-decoration: underline;
            text-underline-offset: 3px;
            text-decoration-color: #a1a1aa;
            transition: color 0.15s ease;
        }

        .auth-link:hover {
            color: #18181b;
            text-decoration-color: #18181b;
        }

        .auth-sub-action {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 16px;
            font-size: 0.85rem;
        }

        .auth-sub-action a {
            color: #52525b;
            text-decoration: underline;
            text-underline-offset: 2px;
        }
        .auth-sub-action a:hover {
            color: #000;
        }

        .auth-card-footer {
            background-color: #f6f6f6;
            border-top: 1px solid #f0f0f0;
            padding: 16px 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            font-size: 0.82rem;
            color: #6b7280;
        }

        .auth-card-footer strong {
            color: #374151;
            font-weight: 600;
        }

        .auth-alert {
            padding: 10px 14px;
            border-radius: 8px;
            font-size: 0.84rem;
            margin-bottom: 16px;
            text-align: left;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .auth-alert.error {
            background-color: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
        }

        .auth-alert.success {
            background-color: #f0fdf4;
            color: #15803d;
            border: 1px solid #bbf7d0;
        }

        #toast-container {
            position: fixed;
            bottom: 24px;
            right: 24px;
            z-index: 99999;
        }

        .auth-toast {
            padding: 12px 18px;
            background: #18181b;
            color: #ffffff;
            border-radius: 8px;
            font-size: 0.85rem;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            margin-top: 8px;
            animation: toastFadeIn 0.2s ease;
        }

        @keyframes toastFadeIn {
            from { opacity: 0; transform: translateY(8px); }
            to { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 480px) {
            .auth-card-body {
                padding: 30px 20px 24px;
            }
            .auth-card {
                border-radius: 18px;
            }
        }
    </style>
<script src="js/validation.js?v=20261130" defer></script></head>
<body>

    <div class="auth-card-wrap">
        <div class="auth-card">
            
            <div class="auth-card-body">
                <!-- Title -->
                <h1 class="auth-title"><img src="assets/images/Logo.png" alt="" style="width:46px;height:46px;vertical-align:middle;border-radius:11px;object-fit:contain;background:#000;margin-right:10px">FUCSPORTS</h1>

                <!-- Alerts -->
                <?php if (!empty($error_msg)): ?>
                    <div class="auth-alert error">
                        <i class="fas fa-circle-exclamation"></i>
                        <span><?= htmlspecialchars($error_msg) ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($success_msg)): ?>
                    <div class="auth-alert success">
                        <i class="fas fa-circle-check"></i>
                        <span><?= htmlspecialchars($success_msg) ?></span>
                    </div>
                <?php endif; ?>

                <!-- Form -->
                <form action="login.php" method="POST" id="authForm">
                    <div class="auth-form-group">
                        <input 
                            type="text" 
                            name="email" 
                            id="loginEmail"
                            class="auth-input" 
                            placeholder="Enter your email address or phone number" 
                            value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                            required 
                            autofocus
                        >
                    </div>

                    <div class="auth-form-group">
                        <input 
                            type="password" 
                            name="password" 
                            id="loginPassword"
                            class="auth-input with-eye" 
                            placeholder="Enter your password" 
                            required
                        >
                        <button type="button" class="auth-eye-btn" onclick="togglePasswordVisibility('loginPassword', this)">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>

                    <button type="submit" class="auth-btn-submit" id="submitBtn">
                        Continue
                    </button>
                </form>

                <!-- Sub action -->
                <div class="auth-sub-action">
                    <a href="register.php">New here? Create an account</a>
                    <a href="forgot_password.php">Forgot password?</a>
                </div>

                <!-- Center Back Link -->
                <div class="auth-links-center">
                    <a href="index.php" class="auth-link">Back to shopping</a>
                </div>
            </div>

            <!-- Footer Bar -->
            <div class="auth-card-footer">
                <span>Powered by</span>
                <i class="fas fa-bag-shopping" style="color: #4b5563;"></i>
                <strong>FUCSPORTS</strong>
            </div>

        </div>
    </div>

    <div id="toast-container"></div>

    <script>
        function togglePasswordVisibility(inputId, btn) {
            const input = document.getElementById(inputId);
            if (!input) return;
            const icon = btn.querySelector('i');
            
            if (input.type === 'password') {
                input.type = 'text';
                if (icon) {
                    icon.classList.remove('fa-eye');
                    icon.classList.add('fa-eye-slash');
                }
            } else {
                input.type = 'password';
                if (icon) {
                    icon.classList.remove('fa-eye-slash');
                    icon.classList.add('fa-eye');
                }
            }
        }

        function showAuthToast(msg) {
            let container = document.getElementById('toast-container');
            if (!container) {
                container = document.createElement('div');
                container.id = 'toast-container';
                document.body.appendChild(container);
            }

            const toast = document.createElement('div');
            toast.className = 'auth-toast';
            toast.textContent = msg;

            container.appendChild(toast);

            setTimeout(() => {
                toast.style.transition = 'all 0.3s ease';
                toast.style.opacity = '0';
                toast.style.transform = 'translateY(10px)';
                setTimeout(() => toast.remove(), 300);
            }, 2800);
        }
    </script>
</body>
</html>
