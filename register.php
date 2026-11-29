<?php
session_start();
require_once 'config/db.php';
require_once 'lib/password_reset.php';

// Điều hướng nếu đã đăng nhập
if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$error_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullname = trim($_POST['fullname'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($fullname) || empty($email) || empty($phone) || empty($password)) {
        $error_msg = 'Please complete all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_msg = 'Please enter a valid email address.';
    } elseif (strlen($password) < 6) {
        $error_msg = 'Your password must contain at least 6 characters.';
    } else {
        try {
            $checkStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? OR phone = ? LIMIT 1");
            $checkStmt->execute([$email, $phone]);
            if ($checkStmt->fetch()) {
                $error_msg = 'This email address or phone number is already registered.';
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (fullname, email, phone, password, role) VALUES (?, ?, ?, ?, 'customer')");
                $stmt->execute([$fullname, $email, $phone, $hashed_password]);
                $userId = (int) $pdo->lastInsertId();
                // Email chào mừng không được phép làm thất bại việc tạo tài khoản.
                $welcomeEmailSent = sendWelcomeEmail($email, $fullname);
                $pdo->exec("CREATE TABLE IF NOT EXISTS user_vouchers (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, code VARCHAR(40) NOT NULL, discount_type ENUM('percent','fixed') NOT NULL, discount_value DECIMAL(12,0) NOT NULL, min_order_amount DECIMAL(12,0) NOT NULL DEFAULT 0, used_at TIMESTAMP NULL DEFAULT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE KEY unique_user_voucher (user_id, code), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                $pdo->prepare("INSERT INTO user_vouchers (user_id, code, discount_type, discount_value) VALUES (?, 'WELCOME10', 'percent', 10)")->execute([$userId]);

                $_SESSION['auth_success_flash'] = $welcomeEmailSent
                    ? 'Account created. A welcome email has been sent. Please also check your spam folder.'
                    : 'Account created. The welcome email could not be sent, but you can sign in now.';
                header('Location: login.php');
                exit;
            }
        } catch (PDOException $e) {
            $error_msg = 'Unable to create your account. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Account | FUCSPORTS</title>
    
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
            justify-content: center;
            align-items: center;
            margin-top: 16px;
            font-size: 0.85rem;
        }

        .auth-sub-action a {
            color: #18181b;
            text-decoration: underline;
            text-underline-offset: 2px;
            font-weight: 600;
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

                <!-- Form -->
                <form action="register.php" method="POST" id="authRegisterForm">
                    <div class="auth-form-group">
                        <input 
                            type="text" 
                            name="fullname" 
                            class="auth-input" 
                            placeholder="Your full name" 
                            value="<?= htmlspecialchars($_POST['fullname'] ?? '') ?>"
                            required 
                            autofocus
                        >
                    </div>

                    <div class="auth-form-group">
                        <input 
                            type="email" 
                            name="email" 
                            class="auth-input" 
                            placeholder="Address email" 
                            value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                            required
                        >
                    </div>

                    <div class="auth-form-group">
                        <input 
                            type="tel" 
                            name="phone" 
                            class="auth-input" 
                            placeholder="Phone number" 
                            value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>"
                            required
                        >
                    </div>

                    <div class="auth-form-group">
                        <input 
                            type="password" 
                            name="password" 
                            id="regPassword"
                            class="auth-input with-eye" 
                            placeholder="Create a password (at least 6 characters)" 
                            required
                        >
                        <button type="button" class="auth-eye-btn" onclick="togglePasswordVisibility('regPassword', this)">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>

                    <button type="submit" class="auth-btn-submit" id="regSubmitBtn">
                        Continue
                    </button>
                </form>

                <!-- Sub action -->
                <div class="auth-sub-action">
                    <span>Already have an account? <a href="login.php">Sign in</a></span>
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
