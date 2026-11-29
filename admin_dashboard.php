<?php
session_start();
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}

require_once 'config/db.php';
require_once 'lib/account_moderation.php';
ensureAccountModerationColumns($pdo);

$pdo->exec("CREATE TABLE IF NOT EXISTS user_permissions (
    id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL,
    permission_key VARCHAR(100) NOT NULL, granted_by INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user_permission (user_id, permission_key),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (granted_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$message = '';
$error = '';

if (empty($_SESSION['admin_csrf'])) $_SESSION['admin_csrf'] = bin2hex(random_bytes(32));

// Handle Actions (Add, Edit, Delete Customer)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['admin_csrf'], $_POST['csrf']))) {
    http_response_code(403);
    $error = 'Your session is invalid. Please reload the page and try again.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add_customer') {
        $fullname = trim($_POST['fullname'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $password = trim($_POST['password'] ?? '');
        
        if (!empty($fullname) && !empty($email) && !empty($password)) {
            try {
                $hashedPwd = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (fullname, email, phone, password, role) VALUES (?, ?, ?, ?, 'customer')");
                $stmt->execute([$fullname, $email, $phone, $hashedPwd]);
                $message = "Customer account created.";
            } catch (PDOException $e) {
                $error = "This email address is already registered.";
            }
        } else {
            $error = "Please complete all required fields.";
        }
    } elseif ($action === 'edit_customer') {
        $id = intval($_POST['user_id'] ?? 0);
        $fullname = trim($_POST['fullname'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        
        if ($id > 0 && !empty($fullname) && !empty($email)) {
            try {
                $stmt = $pdo->prepare("UPDATE users SET fullname = ?, email = ?, phone = ? WHERE id = ? AND role = 'customer'");
                $stmt->execute([$fullname, $email, $phone, $id]);
                $message = "Customer account updated.";
            } catch (PDOException $e) {
                $error = "Unable to update the account.";
            }
        }
    } elseif ($action === 'delete_customer') {
        $id = intval($_POST['user_id'] ?? 0);
        if ($id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'customer'");
                $stmt->execute([$id]);
                $message = "Customer account deleted.";
            } catch (PDOException $e) {
                $error = "Unable to delete this account.";
            }
        }
    } elseif ($action === 'admin_create_topic' || $action === 'admin_delete_topic') {
        $topicId = (int)($_POST['topic_id'] ?? 0);
        $title = trim((string)($_POST['topic_title'] ?? ''));
        $content = trim((string)($_POST['topic_content'] ?? ''));
        if ($action === 'admin_delete_topic') {
            if ($topicId <= 0) $error = 'Invalid post.';
            else { $pdo->prepare('DELETE FROM forum_topics WHERE id = ?')->execute([$topicId]); $message = 'Post and related comments deleted.'; }
        } elseif ($title === '' || $content === '') {
            $error = 'Post title and content are required.';
        } elseif ($action === 'admin_create_topic') {
            $pdo->prepare('INSERT INTO forum_topics (user_id, title, content, views) VALUES (?, ?, ?, 0)')->execute([$_SESSION['user_id'], $title, $content]);
            $message = 'Forum post created.';
        } else $error = 'Invalid action.';
    } elseif ($action === 'ban_customer' || $action === 'unban_customer') {
        $id = intval($_POST['user_id'] ?? 0);
        $reason = trim((string)($_POST['ban_reason'] ?? 'Violation of forum rules.'));
        $target = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'customer'");
        $target->execute([$id]);
        if (!$target->fetch()) $error = 'Only valid customer accounts can be locked.';
        elseif ($action === 'ban_customer') {
            $pdo->prepare('UPDATE users SET is_banned = 1, ban_reason = ?, banned_at = NOW(), banned_by = ? WHERE id = ?')->execute([$reason ?: 'Violation of forum rules.', $_SESSION['user_id'], $id]);
            $message = 'Account locked.';
        } else {
            $pdo->prepare('UPDATE users SET is_banned = 0, ban_reason = NULL, banned_at = NULL, banned_by = NULL WHERE id = ?')->execute([$id]);
            $message = 'Account unlocked.';
        }
    } elseif ($action === 'grant_inventory' || $action === 'revoke_inventory') {
        $id = intval($_POST['user_id'] ?? 0);
        if ($id <= 0) {
            $error = 'Invalid account.';
        } else {
            $customerCheck = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'customer'");
            $customerCheck->execute([$id]);
            if (!$customerCheck->fetch()) {
                $error = 'Inventory access can only be granted to customer accounts.';
            } elseif ($action === 'grant_inventory') {
                $grant = $pdo->prepare("INSERT IGNORE INTO user_permissions (user_id, permission_key, granted_by) VALUES (?, 'inventory.manage', ?)");
                $grant->execute([$id, $_SESSION['user_id']]);
                $message = 'Inventory access granted.';
            } else {
                $revoke = $pdo->prepare("DELETE FROM user_permissions WHERE user_id = ? AND permission_key = 'inventory.manage'");
                $revoke->execute([$id]);
                $message = 'Inventory access revoked.';
            }
        }
    }
}

// Fetch all Customer Accounts
$customers = [];
$totalCustomers = 0;
$totalInventoryStaff = 0;
$totalProducts = 0; $totalBanned = 0;
$forumTopics = [];

if (isset($pdo)) {
    try {
        $stmt = $pdo->query("SELECT u.*, EXISTS(SELECT 1 FROM user_permissions up WHERE up.user_id = u.id AND up.permission_key = 'inventory.manage') AS can_manage_inventory FROM users u WHERE u.role = 'customer' ORDER BY u.id DESC");
        $customers = $stmt->fetchAll();
        
        $totalCustomers = count($customers);
        $totalBanned = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer' AND is_banned = 1")->fetchColumn();
        
        $stmtM = $pdo->query("SELECT COUNT(*) FROM user_permissions WHERE permission_key = 'inventory.manage'");
        $totalInventoryStaff = $stmtM->fetchColumn();
        
        $stmtP = $pdo->query("SELECT COUNT(*) FROM products");
        $totalProducts = $stmtP->fetchColumn();
        $forumTopics = $pdo->query('SELECT t.id, t.user_id, t.title, t.content, t.views, t.created_at, u.fullname, (SELECT COUNT(*) FROM forum_comments c WHERE c.topic_id = t.id) AS comments_count FROM forum_topics t JOIN users u ON u.id = t.user_id ORDER BY t.id DESC')->fetchAll();
    } catch (PDOException $e) {
        // Fallback for UI preview if DB is offline
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EFootball | Admin Dashboard - Customer Account Management</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&family=Teko:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="css/main.css">
    <style>
        .admin-layout { padding: 40px 0; background: #f8fafc; min-height: 100vh; color: #0f172a; }
        .admin-header-card { background: #000000; color: #fff; padding: 30px; border-radius: 16px; margin-bottom: 30px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 10px 30px rgba(0,0,0,0.3); }
        .admin-title { font-family: 'Teko', sans-serif; font-size: 2.5rem; text-transform: uppercase; margin: 0; display: flex; align-items: center; gap: 12px; }
        .admin-badge { background: #00e5ff; color: #000; padding: 4px 12px; border-radius: 20px; font-size: 0.85rem; font-weight: 700; font-family: 'Outfit', sans-serif; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 20px; display: flex; align-items: center; gap: 16px; box-shadow: 0 4px 15px rgba(0,0,0,0.03); }
        .stat-icon { width: 50px; height: 50px; border-radius: 12px; background: rgba(0, 229, 255, 0.1); color: #0088cc; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; }
        .stat-val { font-size: 1.8rem; font-weight: 800; color: #0f172a; line-height: 1; }
        .stat-lbl { font-size: 0.85rem; color: #64748b; margin-top: 4px; }
        .table-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 24px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); }
        .table-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px; }
        .table-title { font-size: 1.25rem; font-weight: 700; color: #0f172a; margin: 0; }
        .btn-add { background: #000000; color: #fff; border: none; padding: 10px 20px; border-radius: 10px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: 0.2s; }
        .btn-add:hover { background: #1e293b; transform: translateY(-2px); }
        .custom-table { width: 100%; border-collapse: collapse; text-align: left; }
        .custom-table th { background: #f1f5f9; padding: 14px 16px; font-weight: 700; color: #334155; font-size: 0.88rem; text-transform: uppercase; border-bottom: 2px solid #e2e8f0; }
        .custom-table td { padding: 14px 16px; border-bottom: 1px solid #e2e8f0; font-size: 0.92rem; color: #1e293b; }
        .role-badge { display: inline-block; padding: 4px 10px; border-radius: 6px; font-size: 0.75rem; font-weight: 700; background: #e0f2fe; color: #0369a1; }
        .ban-badge { display:inline-block; padding:4px 10px; border-radius:999px; font-size:.75rem; font-weight:700; background:#dcfce7; color:#166534; }
        .ban-badge.locked { background:#fee2e2; color:#b91c1c; }
        .action-btns { display: flex; gap: 8px; }
        .btn-edit { background: #f1f5f9; color: #2563eb; border: 1px solid #cbd5e1; padding: 6px 12px; border-radius: 6px; cursor: pointer; font-size: 0.82rem; font-weight: 600; }
        .btn-edit:hover { background: #dbeafe; }
        .btn-del { background: #fef2f2; color: #dc2626; border: 1px solid #fecaca; padding: 6px 12px; border-radius: 6px; cursor: pointer; font-size: 0.82rem; font-weight: 600; }
        .btn-del:hover { background: #fee2e2; }
        .alert-box { padding: 14px 18px; border-radius: 10px; margin-bottom: 20px; font-weight: 600; }
        .alert-success { background: #dcfce7; color: #15803d; border: 1px solid #bbf7d0; }
        .alert-error { background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; }
        /* Modal */
        .modal-overlay { position: fixed; inset: 0; background: rgba(0,0,0,0.6); display: none; align-items: center; justify-content: center; z-index: 999; padding: 20px; }
        .modal-overlay.active { display: flex; }
        .modal-box { background: #fff; border-radius: 16px; width: 100%; max-width: 480px; padding: 28px; box-shadow: 0 20px 50px rgba(0,0,0,0.3); }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .modal-header h3 { margin: 0; font-size: 1.3rem; font-weight: 700; color: #0f172a; }
        .close-modal { background: none; border: none; font-size: 1.2rem; cursor: pointer; color: #64748b; }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-size: 0.85rem; font-weight: 600; color: #334155; margin-bottom: 6px; }
        .form-group input { width: 100%; padding: 10px 14px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.95rem; }
    </style>
<script src="js/validation.js?v=20261130" defer></script></head>
<body>

    <div class="admin-layout">
        <div class="container">
            
            <!-- ADMIN HEADER -->
            <div class="admin-header-card">
                <div>
                    <a href="index.php" style="display:inline-flex;align-items:center;gap:9px;color:#fff;text-decoration:none;font-weight:900"><img src="assets/images/Logo.png" alt="" style="width:42px;height:42px;object-fit:contain;border-radius:10px;background:#000">FUCSPORTS</a>
                    <h1 class="admin-title"><i class="fas fa-user-shield"></i> Admin Dashboard</h1>
                    <p style="margin: 6px 0 0; color: #94a3b8; font-size: 0.95rem;">Manage user accounts and customer permissions</p>
                </div>
                <div style="display:flex; align-items:center; gap: 12px;">
                    <span class="admin-badge"><i class="fas fa-crown"></i> ADMIN ROLE</span>
                    <a href="inventory_manager.php" class="btn-add"><i class="fas fa-warehouse"></i> Inventory Management</a>
                    <a href="order_manager.php" class="btn-add"><i class="fas fa-money-check-dollar"></i> Confirm payment</a>
                    <a href="logout.php" class="btn-add" style="background:#ef4444"><i class="fas fa-sign-out-alt"></i> Sign Out</a>
                </div>
            </div>

            <!-- ALERTS -->
            <?php if (!empty($message)): ?>
                <div class="alert-box alert-success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($message) ?></div>
            <?php endif; ?>
            <?php if (!empty($error)): ?>
                <div class="alert-box alert-error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <!-- STATS GRID -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                    <div>
                        <div class="stat-val"><?= $totalCustomers ?></div>
                        <div class="stat-lbl">Customer Accounts</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon" style="background:#fee2e2;color:#dc2626"><i class="fas fa-user-lock"></i></div>
                    <div><div class="stat-val"><?= $totalBanned ?></div><div class="stat-lbl">Locked accounts</div></div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(168, 85, 247, 0.1); color: #a855f7;"><i class="fas fa-user-tie"></i></div>
                    <div>
                        <div class="stat-val"><?= $totalInventoryStaff ?></div>
                        <div class="stat-lbl">Staff with inventory access</div>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon" style="background: rgba(34, 197, 94, 0.1); color: #22c55e;"><i class="fas fa-shoe-prints"></i></div>
                    <div>
                        <div class="stat-val"><?= $totalProducts ?></div>
                        <div class="stat-lbl">Total Boot Products</div>
                    </div>
                </div>
            </div>

            <!-- TABLE CUSTOMER ACCOUNTS -->
            <div class="table-card">
                <div class="table-top">
                    <h2 class="table-title"><i class="fas fa-users-gear"></i> Customer Account List</h2>
                    <button class="btn-add" onclick="openAddModal()"><i class="fas fa-plus"></i> Add Customer Account</button>
                </div>

                <div style="overflow-x: auto;">
                    <table class="custom-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Full Name</th>
                                <th>Sign-in Email</th>
                                <th>Phone Number</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Inventory Permission</th>
                                <th>Created Date</th>
                                <th>Admin Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($customers)): ?>
                                <tr>
                                    <td colspan="9" style="text-align: center; color: #64748b; padding: 30px;">
                                        No customer accounts yet. Select "Add Customer Account" to get started.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($customers as $c): ?>
                                    <tr>
                                        <td>#<?= $c['id'] ?></td>
                                        <td><strong><?= htmlspecialchars($c['fullname']) ?></strong></td>
                                        <td><?= htmlspecialchars($c['email']) ?></td>
                                        <td><?= htmlspecialchars($c['phone']) ?></td>
                                        <td><span class="role-badge"><i class="fas fa-user"></i> Customer</span></td>
                                        <td>
                                            <?php if (!empty($c['is_banned'])): ?>
                                                <span class="ban-badge locked"><i class="fas fa-lock"></i> Locked</span>
                                                <?php if (!empty($c['ban_reason'])): ?><div style="font-size:.75rem;color:#64748b;margin-top:5px;max-width:170px"><?= htmlspecialchars($c['ban_reason']) ?></div><?php endif; ?>
                                            <?php else: ?><span class="ban-badge"><i class="fas fa-check"></i> Active</span><?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($c['can_manage_inventory']): ?>
                                                <form method="POST" style="display:inline"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['admin_csrf'], ENT_QUOTES, 'UTF-8')?>"><input type="hidden" name="action" value="revoke_inventory"><input type="hidden" name="user_id" value="<?= $c['id'] ?>"><button class="btn-del" type="submit"><i class="fas fa-user-minus"></i> Revoke</button></form>
                                            <?php else: ?>
                                                <form method="POST" style="display:inline"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['admin_csrf'], ENT_QUOTES, 'UTF-8')?>"><input type="hidden" name="action" value="grant_inventory"><input type="hidden" name="user_id" value="<?= $c['id'] ?>"><button class="btn-edit" type="submit"><i class="fas fa-warehouse"></i> Grant access</button></form>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= date('d/m/Y H:i', strtotime($c['created_at'])) ?></td>
                                        <td>
                                            <div class="action-btns">
                                                <button class="btn-edit" onclick="openEditModal(<?= $c['id'] ?>, '<?= htmlspecialchars($c['fullname'], ENT_QUOTES) ?>', '<?= htmlspecialchars($c['email'], ENT_QUOTES) ?>', '<?= htmlspecialchars($c['phone'], ENT_QUOTES) ?>')">
                                                    <i class="fas fa-edit"></i> Edit
                                                </button>
                                                <form method="POST" action="" onsubmit="return confirm('Delete this customer account?')" style="display:inline"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['admin_csrf'], ENT_QUOTES, 'UTF-8')?>">
                                                    <input type="hidden" name="action" value="delete_customer">
                                                    <input type="hidden" name="user_id" value="<?= $c['id'] ?>">
                                                    <button type="submit" class="btn-del"><i class="fas fa-trash"></i> Delete</button>
                                                </form>
                                                <?php if (!empty($c['is_banned'])): ?>
                                                    <form method="POST" style="display:inline"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['admin_csrf'], ENT_QUOTES, 'UTF-8')?>"><input type="hidden" name="action" value="unban_customer"><input type="hidden" name="user_id" value="<?= $c['id'] ?>"><button type="submit" class="btn-edit"><i class="fas fa-unlock"></i> Unlock</button></form>
                                                <?php else: ?>
                                                    <form method="POST" onsubmit="return confirm('Lock this account to prevent sign-in and forum activity?')" style="display:inline"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['admin_csrf'], ENT_QUOTES, 'UTF-8')?>"><input type="hidden" name="action" value="ban_customer"><input type="hidden" name="user_id" value="<?= $c['id'] ?>"><input type="hidden" name="ban_reason" value="Violation of forum rules."><button type="submit" class="btn-del"><i class="fas fa-ban"></i> Lock</button></form>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="table-card" style="margin-top:30px">
                <div class="table-top">
                    <h2 class="table-title"><i class="fas fa-comments"></i> Forum Moderation</h2>
                    <div style="display:flex;gap:8px;flex-wrap:wrap"><a href="forum.php" class="btn-edit" style="text-decoration:none;padding:10px 14px"><i class="fas fa-arrow-up-right-from-square"></i> View forum</a><button class="btn-add" type="button" onclick="openTopicAdminModal()"><i class="fas fa-plus"></i> Create post</button></div>
                </div>
                <div style="overflow-x:auto"><table class="custom-table"><thead><tr><th>ID</th><th>Title / Content</th><th>Author</th><th>Comments</th><th>Published</th><th>Actions</th></tr></thead><tbody>
                <?php if (!$forumTopics): ?><tr><td colspan="6" style="text-align:center;color:#64748b;padding:30px">There are no forum posts yet.</td></tr><?php endif; ?>
                <?php foreach ($forumTopics as $topic): ?><tr><td>#<?= (int)$topic['id'] ?></td><td style="min-width:300px"><strong><?= htmlspecialchars($topic['title']) ?></strong><div style="color:#64748b;font-size:.82rem;margin-top:4px"><?= htmlspecialchars(mb_strimwidth($topic['content'], 0, 130, '...')) ?></div></td><td><?= htmlspecialchars($topic['fullname']) ?></td><td><?= (int)$topic['comments_count'] ?></td><td><?= date('d/m/Y H:i', strtotime($topic['created_at'])) ?></td><td><div class="action-btns"><form method="POST" onsubmit="return confirm('Delete this post and all related comments?')"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['admin_csrf'], ENT_QUOTES, 'UTF-8')?>"><input type="hidden" name="action" value="admin_delete_topic"><input type="hidden" name="topic_id" value="<?= (int)$topic['id'] ?>"><button class="btn-del"><i class="fas fa-trash"></i> Delete</button></form></div></td></tr><?php endforeach; ?>
                </tbody></table></div>
            </div>

        </div>
    </div>

    <!-- MODAL ADD CUSTOMER -->
    <div class="modal-overlay" id="add-modal">
        <div class="modal-box">
            <div class="modal-header">
                <h3><i class="fas fa-user-plus"></i> Add Customer Account</h3>
                <button class="close-modal" onclick="closeAddModal()"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST" action=""><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['admin_csrf'], ENT_QUOTES, 'UTF-8')?>">
                <input type="hidden" name="action" value="add_customer">
                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" name="fullname" placeholder="Alex Smith" required>
                </div>
                <div class="form-group">
                    <label>Sign-in Email</label>
                    <input type="email" name="email" placeholder="customer@example.com" required>
                </div>
                <div class="form-group">
                    <label>Phone Number</label>
                    <input type="text" name="phone" placeholder="0988123456" required>
                </div>
                <div class="form-group">
                    <label>Account Password</label>
                    <input type="password" name="password" placeholder="New account password" required>
                </div>
                <button type="submit" class="btn-add" style="width: 100%; justify-content: center; margin-top: 10px;">
                    <i class="fas fa-check"></i> Confirm Account Creation
                </button>
            </form>
        </div>
    </div>

    <!-- MODAL EDIT CUSTOMER -->
    <div class="modal-overlay" id="edit-modal">
        <div class="modal-box">
            <div class="modal-header">
                <h3><i class="fas fa-user-pen"></i> Edit Customer Account</h3>
                <button class="close-modal" onclick="closeEditModal()"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST" action=""><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['admin_csrf'], ENT_QUOTES, 'UTF-8')?>">
                <input type="hidden" name="action" value="edit_customer">
                <input type="hidden" name="user_id" id="edit-user-id">
                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" name="fullname" id="edit-fullname" required>
                </div>
                <div class="form-group">
                    <label>Sign-in Email</label>
                    <input type="email" name="email" id="edit-email" required>
                </div>
                <div class="form-group">
                    <label>Phone Number</label>
                    <input type="text" name="phone" id="edit-phone" required>
                </div>
                <button type="submit" class="btn-add" style="width: 100%; justify-content: center; margin-top: 10px;">
                    <i class="fas fa-save"></i> Save Changes
                </button>
            </form>
        </div>
    </div>

    <div class="modal-overlay" id="topic-admin-modal">
        <div class="modal-box">
            <div class="modal-header"><h3><i class="fas fa-comments"></i> Create post</h3><button type="button" class="close-modal" onclick="closeTopicAdminModal()"><i class="fas fa-times"></i></button></div>
            <form method="POST"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['admin_csrf'], ENT_QUOTES, 'UTF-8')?>"><input type="hidden" name="action" value="admin_create_topic">
                <div class="form-group"><label>Title</label><input name="topic_title" required></div>
                <div class="form-group"><label>Content</label><textarea name="topic_content" rows="7" required style="width:100%;padding:10px 14px;border:1px solid #cbd5e1;border-radius:8px;font:inherit;resize:vertical"></textarea></div>
                <button class="btn-add" style="width:100%;justify-content:center"><i class="fas fa-save"></i> Save post</button>
            </form>
        </div>
    </div>

    <script>
        function openAddModal() { document.getElementById('add-modal').classList.add('active'); }
        function closeAddModal() { document.getElementById('add-modal').classList.remove('active'); }
        function openEditModal(id, fullname, email, phone) {
            document.getElementById('edit-user-id').value = id;
            document.getElementById('edit-fullname').value = fullname;
            document.getElementById('edit-email').value = email;
            document.getElementById('edit-phone').value = phone;
            document.getElementById('edit-modal').classList.add('active');
        }
        function closeEditModal() { document.getElementById('edit-modal').classList.remove('active'); }
        function openTopicAdminModal() { document.getElementById('topic-admin-modal').classList.add('active'); }
        function closeTopicAdminModal() { document.getElementById('topic-admin-modal').classList.remove('active'); }
    </script>
</body>
</html>
