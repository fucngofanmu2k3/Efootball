<?php
// EFOOTBALL - CUSTOMER FORUM & DISCUSSIONS (DIỄN ĐÀN THẢO LUẬN CUSTOMERS)
// Tác nhân Customer: Thảo luận forum, đăng bài viết hỏi đáp & comments kinh nghiệm chọn giày

session_start();
require_once 'config/db.php';
require_once 'lib/account_moderation.php';
ensureAccountModerationColumns($pdo);

$message = '';
$error = '';

// Khách chưa đăng nhập vẫn có thể đọc diễn đàn; thao tác tương tác sẽ yêu cầu đăng nhập.
$is_logged_in = isset($_SESSION['user_id']);
$current_user_id = $is_logged_in ? intval($_SESSION['user_id']) : null;
$current_user_banned = $is_logged_in && isAccountBanned($pdo, $current_user_id);

// Bảng lưu mỗi reactions của một tài khoản trên một bài viết.
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS forum_reactions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        topic_id INT NOT NULL,
        user_id INT NOT NULL,
        reaction ENUM('like', 'love', 'fire', 'ball', 'wow') NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY unique_topic_reaction (topic_id, user_id),
        FOREIGN KEY (topic_id) REFERENCES forum_topics(id) ON DELETE CASCADE,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (PDOException $e) {
    $error = 'Unable to load post reactions.';
}

// Handle New Topic / Comment POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$is_logged_in) {
    $error = 'Please sign in to post, comment, or react.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && $current_user_banned) {
    $error = 'Your account is locked and cannot participate in the forum.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'create_topic') {
        $content = trim($_POST['content'] ?? '');
        // Tự động trích tiêu đề từ nội dung
        $title = mb_substr($content, 0, 75);
        if (mb_strlen($content) > 75) $title .= '...';
        
        // Xử lý upload ảnh đính kèm
        $imagePath = null;
        if (isset($_FILES['topic_image']) && $_FILES['topic_image']['error'] === UPLOAD_ERR_OK) {
            $allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'];
            $fileName = $_FILES['topic_image']['name'];
            $fileTmp  = $_FILES['topic_image']['tmp_name'];
            $fileSize = $_FILES['topic_image']['size'];
            $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
            
            if ($fileSize > 5 * 1024 * 1024) {
                $error = "The image exceeds 5 MB.";
            } elseif (!in_array($ext, $allowedExts)) {
                $error = "Invalid image format. Choose JPG, PNG, WEBP, GIF, or SVG.";
            } else {
                $uploadDir = __DIR__ . '/assets/images/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $newFileName = 'forum_' . time() . '_' . substr(md5(uniqid(rand(), true)), 0, 8) . '.' . $ext;
                if (move_uploaded_file($fileTmp, $uploadDir . $newFileName)) {
                    $imagePath = 'assets/images/' . $newFileName;
                }
            }
        }
        
        if (empty($error)) {
            if (!empty($content)) {
                try {
                    $initialViews = 1;
                    $stmt = $pdo->prepare("INSERT INTO forum_topics (user_id, title, content, image, views) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$current_user_id, $title, $content, $imagePath, $initialViews]);
                    $message = "Discussion posted.";
                } catch (PDOException $e) {
                    $error = "Unable to publish the discussion: " . $e->getMessage();
                }
            } else {
                $error = "Please enter your post content.";
            }
        }
    } elseif ($action === 'add_comment') {
        $topic_id = intval($_POST['topic_id'] ?? 0);
        $comment = trim($_POST['comment'] ?? '');
        
        if ($topic_id > 0 && !empty($comment)) {
            try {
                $stmt = $pdo->prepare("INSERT INTO forum_comments (topic_id, user_id, comment) VALUES (?, ?, ?)");
                $stmt->execute([$topic_id, $current_user_id, $comment]);
                
                // Tăng views cho chủ đề khi có người vào comments
                $pdo->prepare("UPDATE forum_topics SET views = COALESCE(views, 0) + 1 WHERE id = ?")->execute([$topic_id]);
                
                $message = "Comment posted.";
            } catch (PDOException $e) {
                $error = "Unable to post your comment.";
            }
        }
    } elseif ($action === 'react_topic') {
        $topic_id = intval($_POST['topic_id'] ?? 0);
        $reaction = $_POST['reaction'] ?? '';
        $allowedReactions = ['like', 'love', 'fire', 'ball', 'wow'];

        if (!$is_logged_in) {
            $error = 'Please sign in to react.';
        } elseif ($topic_id <= 0 || !in_array($reaction, $allowedReactions, true)) {
            $error = 'Invalid reaction.';
        } else {
            try {
                $checkTopic = $pdo->prepare("SELECT id FROM forum_topics WHERE id = ?");
                $checkTopic->execute([$topic_id]);
                if (!$checkTopic->fetch()) {
                    $error = 'Post not found.';
                } else {
                    $currentReaction = $pdo->prepare("SELECT reaction FROM forum_reactions WHERE topic_id = ? AND user_id = ?");
                    $currentReaction->execute([$topic_id, $current_user_id]);
                    $existing = $currentReaction->fetchColumn();

                    if ($existing === $reaction) {
                        $deleteReaction = $pdo->prepare("DELETE FROM forum_reactions WHERE topic_id = ? AND user_id = ?");
                        $deleteReaction->execute([$topic_id, $current_user_id]);
                    } else {
                        $saveReaction = $pdo->prepare("INSERT INTO forum_reactions (topic_id, user_id, reaction) VALUES (?, ?, ?)
                            ON DUPLICATE KEY UPDATE reaction = VALUES(reaction)");
                        $saveReaction->execute([$topic_id, $current_user_id, $reaction]);
                    }
                }
            } catch (PDOException $e) {
                $error = 'Unable to save your reaction. Please try again.';
            }
        }
    }
}

// Fetch Topics & Tự động tăng views
$topics = [];
$reactionCounts = [];
$userTopicReactions = [];
if (isset($pdo)) {
    try {
        // Tự động tăng views cho các bài viết mỗi khi có người truy cập diễn đàn
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $pdo->query("UPDATE forum_topics SET views = COALESCE(views, 0) + 1");
        }
        
        $stmtT = $pdo->query("SELECT t.*, u.fullname, u.role FROM forum_topics t JOIN users u ON t.user_id = u.id ORDER BY t.id DESC");
        $topics = $stmtT->fetchAll();

        $countsStmt = $pdo->query("SELECT topic_id, reaction, COUNT(*) AS total FROM forum_reactions GROUP BY topic_id, reaction");
        foreach ($countsStmt->fetchAll() as $reactionRow) {
            $reactionCounts[(int)$reactionRow['topic_id']][$reactionRow['reaction']] = (int)$reactionRow['total'];
        }

        if ($is_logged_in) {
            $userReactionsStmt = $pdo->prepare("SELECT topic_id, reaction FROM forum_reactions WHERE user_id = ?");
            $userReactionsStmt->execute([$current_user_id]);
            foreach ($userReactionsStmt->fetchAll() as $reactionRow) {
                $userTopicReactions[(int)$reactionRow['topic_id']] = $reactionRow['reaction'];
            }
        }
    } catch (PDOException $e) {
        // Fallback
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>EFootball | Football Community Forum</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&family=Teko:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="css/main.css">
    <style>
        .forum-layout { padding: 28px 0; background: #fff; color: #111827; min-height: 100vh; }
        .forum-header { display: flex; justify-content: space-between; align-items: center; gap: 24px; margin-bottom: 24px; border-bottom: 1px solid #e5e7eb; padding-bottom: 18px; }
        .forum-header-copy { min-width: 0; }
        .forum-brand { display:inline-flex; align-items:center; gap:8px; color:#111827; text-decoration:none; font-weight:900; font-size:.95rem; }
        .forum-brand img { width:36px; height:36px; object-fit:contain; border-radius:9px; background:#000; }
        .forum-title { font-family: 'Teko', sans-serif; font-size: 2.2rem; line-height: 1; text-transform: uppercase; margin: 12px 0 0; display: flex; align-items: center; gap: 10px; white-space: nowrap; }
        .forum-title i { font-size: 1.6rem; }
        .forum-subtitle { margin: 8px 0 0; color: #374151; font-size: .88rem; }
        .forum-header-actions { display:flex; align-items:center; justify-content:flex-end; gap:8px; flex-wrap:wrap; }
        .forum-header-actions .btn-create { min-height:42px; padding:10px 14px; border-radius:10px; font-size:.86rem; line-height:1; white-space:nowrap; }
        .btn-create { background: #111827; color: #fff; padding: 12px 24px; border-radius: 12px; font-weight: 700; border: none; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; transition: 0.2s; text-decoration: none; }
        .btn-create:hover { background: #374151; transform: translateY(-2px); }
        @media (max-width: 900px) {
            .forum-header { align-items:flex-start; flex-direction:column; }
            .forum-header-actions { justify-content:flex-start; width:100%; }
        }
        @media (max-width: 560px) {
            .forum-layout { padding:20px 0; }
            .forum-title { font-size:1.9rem; white-space:normal; }
            .forum-header-actions .btn-create { flex:1 1 100%; justify-content:center; }
        }
        .topic-card { width:min(100%, 1080px); background: #fff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 20px 22px; margin:0 auto 18px; box-shadow: 0 7px 22px rgba(17,24,39,.07); }
        .topic-title { font-size: 1.3rem; font-weight: 700; color: #111827; margin-bottom: 10px; }
        .topic-meta { display: flex; gap: 20px; font-size: 0.85rem; color: #6b7280; margin-bottom: 14px; }
        .topic-meta i { color: #111827; }
        .topic-content { font-size: 0.95rem; color: #1f2937; line-height: 1.6; margin-bottom: 18px; }
        .comments-section { background: #f9fafb; border-radius: 12px; padding: 16px; margin-top: 14px; border: 1px solid #e5e7eb; }
        .comment-item { border-bottom: 1px solid #e5e7eb; padding: 10px 0; }
        .comment-item:last-child { border-bottom: none; }
        .comment-user { font-weight: 700; color: #111827; font-size: 0.88rem; }
        .comment-text { font-size: 0.9rem; color: #374151; margin-top: 4px; }
        .comment-form { display: flex; gap: 10px; margin-top: 14px; }
        .comment-input { flex: 1; background: #fff; border: 1px solid #d1d5db; color: #111827; padding: 10px 14px; border-radius: 8px; font-size: 0.9rem; }
        .comment-btn { background: #111827; color: #fff; border: none; padding: 0 18px; border-radius: 8px; font-weight: 700; cursor: pointer; }
        .topic-actions { display: flex; align-items: center; gap: 4px; margin-top: 16px; padding-top: 7px; border-top: 1px solid #e5e7eb; }
        .reaction-control { position: relative; }
        .topic-action-btn { display: inline-flex; align-items: center; justify-content: center; min-width: 48px; min-height: 42px; border: 0; border-radius: 8px; background: transparent; color: #111827; cursor: pointer; font: 600 .9rem 'Outfit', sans-serif; padding: 7px 12px; transition: background .16s ease, color .16s ease; }
        .topic-action-btn:hover, .reaction-control.is-open .topic-action-btn { color: #111827; background: #f3f4f6; }
        .topic-action-btn.is-active { color: #111827; }
        .selected-reaction { font-size: 1.55rem; line-height: 1; filter: drop-shadow(0 2px 3px rgba(0,0,0,.35)); }
        .reaction-picker { position: absolute; z-index: 20; bottom: calc(100% + 8px); left: 0; display: flex; align-items: center; gap: 5px; min-width: max-content; padding: 7px 9px; border: 1px solid #d1d5db; border-radius: 999px; background: #fff; box-shadow: 0 8px 25px rgba(17,24,39,.22); opacity: 0; pointer-events: none; transform: translateY(8px) scale(.92); transform-origin: bottom left; transition: opacity .16s ease, transform .16s ease; }
        .reaction-control:hover .reaction-picker, .reaction-control:focus-within .reaction-picker, .reaction-control.is-open .reaction-picker { opacity: 1; pointer-events: auto; transform: translateY(0) scale(1); }
        .reaction-form { margin: 0; }
        .reaction-btn { display: flex; align-items: center; justify-content: center; width: 42px; height: 42px; padding: 0; border: 0; border-radius: 50%; background: transparent; cursor: pointer; font-size: 2rem; line-height: 1; transition: transform .16s ease, filter .16s ease; }
        .reaction-btn:hover, .reaction-btn.is-active { transform: translateY(-7px) scale(1.18); filter: drop-shadow(0 4px 5px rgba(0,0,0,.4)); }
        .reaction-count { display: none; }
        .reaction-total { margin-left: 2px; color: #6b7280; font-size: .82rem; }
        @media (max-width: 560px) { .topic-action-btn { padding: 9px 10px; } .reaction-picker { left: -4px; gap: 2px; padding: 5px 7px; } .reaction-btn { width: 38px; height: 38px; font-size: 1.75rem; } }
        /* Modal Popup */
        .modal-overlay { 
            position: fixed; 
            inset: 0; 
            background: rgba(17,24,39,0.45); 
            backdrop-filter: blur(8px);
            display: none; 
            align-items: center; 
            justify-content: center; 
            z-index: 99999999 !important; 
            padding: 20px;
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition: opacity 0.25s ease, visibility 0.25s ease;
        }
        .modal-overlay.active, .modal-overlay.open { 
            display: flex !important; 
            opacity: 1 !important; 
            visibility: visible !important; 
            pointer-events: auto !important; 
        }
        .modal-box { 
            background: #fff; 
            border: 1px solid #e5e7eb; 
            border-radius: 16px; 
            width: 100%; 
            max-width: 540px; 
            padding: 28px; 
            box-shadow: 0 20px 50px rgba(0,0,0,0.9); 
            color: #111827; 
            position: relative;
            z-index: 100000000;
            animation: modalFadeIn 0.25s ease-out;
        }
        @keyframes modalFadeIn {
            from { transform: translateY(20px) scale(0.96); opacity: 0; }
            to { transform: translateY(0) scale(1); opacity: 1; }
        }
        .modal-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .modal-header h3 { margin: 0; font-size: 1.3rem; font-weight: 700; color: #111827; }
        .close-modal { background: none; border: none; font-size: 1.2rem; cursor: pointer; color: #6b7280; }
        .form-group { margin-bottom: 18px; }
        .form-group label { display: block; font-size: 0.9rem; font-weight: 600; color: #374151; margin-bottom: 8px; }
        .form-group textarea { width: 100%; background: #fff; border: 1px solid #d1d5db; color: #111827; padding: 12px 14px; border-radius: 10px; font-size: 0.95rem; resize: vertical; line-height: 1.5; }
        .form-group textarea:focus { border-color: #111827; outline: none; }
        
        /* Upload Area */
        .upload-zone {
            border: 2px dashed #9ca3af;
            border-radius: 12px;
            padding: 22px 16px;
            text-align: center;
            background: #f9fafb;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        .upload-zone:hover {
            border-color: #111827;
            background: #f3f4f6;
        }
        .upload-icon {
            font-size: 2.2rem;
            color: #111827;
            margin-bottom: 8px;
        }
        .upload-text {
            font-size: 0.92rem;
            color: #111827;
            font-weight: 600;
        }
        .upload-sub {
            font-size: 0.78rem;
            color: #6b7280;
            margin-top: 4px;
        }
        .image-preview-wrap {
            position: relative;
            margin-top: 14px;
            display: none;
        }
        .preview-img {
            width: 100%;
            max-height: 220px;
            object-fit: cover;
            border-radius: 10px;
            border: 1px solid #d1d5db;
            display: block;
        }
        .btn-remove-preview {
            position: absolute;
            top: 8px;
            right: 8px;
            background: rgba(239, 68, 68, 0.9);
            color: #fff;
            border: none;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
            transition: 0.2s;
        }
        .btn-remove-preview:hover {
            background: #dc2626;
            transform: scale(1.1);
        }
        .topic-image-container {
            width:min(100%, 760px);
            margin: 14px auto 16px;
            padding:6px;
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid #e5e7eb;
            background: #f9fafb;
        }
        .topic-post-img {
            width: 100%;
            height:clamp(220px, 28vw, 360px);
            max-height:360px;
            object-fit: contain;
            display: block;
            border-radius:8px;
            background:#fff;
        }
        @media (max-width: 560px) {
            .topic-card { padding:16px; border-radius:12px; }
            .topic-image-container { padding:4px; }
            .topic-post-img { height:220px; }
            .topic-meta { gap:10px; flex-wrap:wrap; }
        }
    </style>
<script src="js/validation.js?v=20261130" defer></script></head>
<body>

    <div class="forum-layout">
        <div class="container">
            
            <!-- FORUM HEADER -->
            <div class="forum-header">
                <div class="forum-header-copy">
                    <a href="index.php" class="forum-brand"><img src="assets/images/Logo.png" alt="Logo FUCSPORTS">FUCSPORTS</a>
                    <h1 class="forum-title"><i class="fas fa-comments"></i> EFootball Community Forum</h1>
                    <p class="forum-subtitle">Share football footwear advice, experiences, and questions with the community.</p>
                </div>
                <div class="forum-header-actions">
                    <?php if ($is_logged_in && !$current_user_banned): ?>
                        <button type="button" class="btn-create" id="btn-open-topic" onclick="openTopicModal()"><i class="fas fa-pen-to-square"></i> New Discussion Post</button>
                    <?php elseif ($is_logged_in): ?>
                        <span style="color:#b91c1c;font-weight:700"><i class="fas fa-lock"></i> Your account cannot participate</span>
                    <?php endif; ?>
                    <?php if ($is_logged_in): ?>
                        <a href="my_posts.php" class="btn-create" style="background:#fff; color:#111827; border:1px solid #d1d5db;"><i class="fas fa-user"></i> My Posts</a>
                    <?php endif; ?>
                    <a href="index.php" class="btn-create" style="background:#fff; color:#111827; border:1px solid #d1d5db;"><i class="fas fa-home"></i> Home</a>
                </div>
            </div>

            <!-- ALERTS -->
            <?php if (!empty($message)): ?>
                <div style="padding: 14px 18px; border-radius: 10px; margin-bottom: 20px; font-weight: 600; background: rgba(34, 197, 94, 0.15); color: #4ade80; border: 1px solid rgba(34, 197, 94, 0.3);"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($message) ?></div>
            <?php endif; ?>
            <?php if (!empty($error)): ?>
                <div style="padding: 14px 18px; border-radius: 10px; margin-bottom: 20px; font-weight: 600; background: rgba(239, 68, 68, 0.15); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.3);"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <!-- TOPICS LIST -->
            <?php if (empty($topics)): ?>
                <div class="topic-card" style="text-align: center; padding: 40px; color: #a1a1aa;">
                    No discussions yet. <?= $is_logged_in ? 'Start the first discussion!' : 'Sign in to start the first discussion.' ?>
                </div>
            <?php else: ?>
                <?php foreach ($topics as $t): ?>
                    <div class="topic-card">
                        <?php if (!empty($t['title'])): ?>
                            <h2 class="topic-title"><?= htmlspecialchars($t['title']) ?></h2>
                        <?php endif; ?>
                        
                        <div class="topic-meta">
                            <span><i class="fas fa-user-circle"></i> Posted by: <strong><?= htmlspecialchars($t['fullname']) ?></strong> (<?= ($t['role'] ?? 'customer') === 'admin' ? 'Admin' : 'Customer' ?>)</span>
                            <span><i class="fas fa-clock"></i> <?= date('d/m/Y H:i', strtotime($t['created_at'])) ?></span>
                            <span><i class="fas fa-eye"></i> <?= $t['views'] ?> views</span>
                        </div>
                        
                        <div class="topic-content">
                            <?= nl2br(htmlspecialchars($t['content'])) ?>
                        </div>

                        <?php if (!empty($t['image'])): ?>
                            <div class="topic-image-container">
                                <img src="<?= htmlspecialchars($t['image']) ?>" alt="Post attachment" class="topic-post-img">
                            </div>
                        <?php endif; ?>

                        <?php
                        $topicId = (int)$t['id'];
                        $topicReactionCounts = $reactionCounts[$topicId] ?? [];
                        $selectedReaction = $userTopicReactions[$topicId] ?? '';
                        $reactionOptions = [
                            'like' => ['👍', 'Like'],
                            'love' => ['❤️', 'Love'],
                            'fire' => ['🔥', 'Fire'],
                            'ball' => ['⚽', 'Football'],
                            'wow' => ['😮', 'Wow'],
                        ];
                        ?>
                        <?php $selectedEmoji = $selectedReaction ? $reactionOptions[$selectedReaction][0] : ''; ?>
                        <?php if ($is_logged_in && !$current_user_banned): ?>
                        <div class="topic-actions" aria-label="React to this post">
                            <div class="reaction-control">
                                <button type="button" class="topic-action-btn <?= $selectedReaction ? 'is-active' : '' ?>" onclick="toggleReactionPicker(this)" aria-label="React">
                                    <?php if ($selectedEmoji): ?>
                                        <span class="selected-reaction"><?= $selectedEmoji ?></span>
                                    <?php else: ?>
                                        <i class="far fa-thumbs-up"></i>
                                    <?php endif; ?>
                                </button>
                                <div class="reaction-picker" aria-label="Choose a reaction">
                                    <?php foreach ($reactionOptions as $reactionKey => [$emoji, $reactionName]): ?>
                                        <form method="POST" action="" class="reaction-form">
                                            <input type="hidden" name="action" value="react_topic">
                                            <input type="hidden" name="topic_id" value="<?= $topicId ?>">
                                            <input type="hidden" name="reaction" value="<?= $reactionKey ?>">
                                            <button type="submit" class="reaction-btn <?= $selectedReaction === $reactionKey ? 'is-active' : '' ?>" title="<?= $reactionName ?>" aria-label="<?= $reactionName ?>">
                                                <?= $emoji ?><span class="reaction-count"><?= $topicReactionCounts[$reactionKey] ?? 0 ?></span>
                                            </button>
                                        </form>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php $totalReactions = array_sum($topicReactionCounts); ?>
                            <?php if ($totalReactions > 0): ?><span class="reaction-total"><?= $totalReactions ?> reactions</span><?php endif; ?>
                        </div>
                        <?php elseif (array_sum($topicReactionCounts) > 0): ?>
                            <div class="topic-actions"><span class="reaction-total"><?= array_sum($topicReactionCounts) ?> reactions</span></div>
                        <?php endif; ?>

                        <!-- COMMENTS -->
                        <div class="comments-section">
                            <div style="font-weight: 700; font-size: 0.88rem; color: #a1a1aa; margin-bottom: 10px;"><i class="fas fa-comment-dots"></i> Discussion & Comments:</div>
                            
                            <?php
                            $stmtC = $pdo->prepare("SELECT c.*, u.fullname, u.role FROM forum_comments c JOIN users u ON c.user_id = u.id WHERE c.topic_id = ? ORDER BY c.id ASC");
                            $stmtC->execute([$t['id']]);
                            $comments = $stmtC->fetchAll();
                            ?>
                            
                            <?php foreach ($comments as $cmt): ?>
                                <div class="comment-item">
                                    <div class="comment-user"><i class="fas fa-user-check"></i> <?= htmlspecialchars($cmt['fullname']) ?> (<?= ($cmt['role'] ?? 'customer') === 'admin' ? 'Admin' : 'Customer' ?>):</div>
                                    <div class="comment-text"><?= htmlspecialchars($cmt['comment']) ?></div>
                                </div>
                            <?php endforeach; ?>

                            <!-- Guest chỉ đọc diễn đàn; tài khoản đăng nhập mới có thể comments. -->
                            <?php if ($is_logged_in && !$current_user_banned): ?>
                            <form method="POST" action="" class="comment-form">
                                <input type="hidden" name="action" value="add_comment">
                                <input type="hidden" name="topic_id" value="<?= $t['id'] ?>">
                                <input type="text" name="comment" id="comment-input-<?= $topicId ?>" class="comment-input" placeholder="Write your comment..." required>
                                <button type="submit" class="comment-btn"><i class="fas fa-paper-plane"></i> Send</button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

        </div>
    </div>

    <?php if ($is_logged_in && !$current_user_banned): ?>
    <!-- MODAL NEW TOPIC (CHỈ CÓ NỘI DUNG VÀ ĐĂNG ẢNH) -->
    <div class="modal-overlay" id="topic-modal">
        <div class="modal-box">
            <div class="modal-header">
                <h3><i class="fas fa-pen-to-square"></i> New Discussion Post</h3>
                <button type="button" class="close-modal" onclick="closeTopicModal()"><i class="fas fa-times"></i></button>
            </div>
            <form method="POST" action="" enctype="multipart/form-data">
                <input type="hidden" name="action" value="create_topic">
                
                <!-- 1. Content bài viết -->
                <div class="form-group">
                    <label><i class="fas fa-align-left"></i> Post Content</label>
                    <textarea name="content" id="topic-content" rows="4" placeholder="Share questions about TF/FG studs, K-Leather, or choosing football footwear..." required></textarea>
                </div>

                <!-- 2. Đăng hình ảnh -->
                <div class="form-group">
                    <label><i class="fas fa-image"></i> Upload Image</label>
                    <div class="upload-zone" onclick="document.getElementById('topic-image-input').click()">
                        <i class="fas fa-cloud-arrow-up upload-icon"></i>
                        <div class="upload-text">Click to choose an image from your device</div>
                        <div class="upload-sub">JPG, PNG, WEBP, GIF (up to 5 MB)</div>
                        <input type="file" name="topic_image" id="topic-image-input" accept="image/*" style="display:none;" onchange="handleImagePreview(this)">
                    </div>

                    <!-- Vùng xem trước ảnh -->
                    <div class="image-preview-wrap" id="image-preview-wrap">
                        <img src="" id="image-preview" alt="Image preview" class="preview-img">
                        <button type="button" class="btn-remove-preview" onclick="removeImagePreview()" title="Remove image">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn-create" style="width: 100%; justify-content: center; margin-top: 10px;">
                    <i class="fas fa-paper-plane"></i> Publish Post
                </button>
            </form>
        </div>
    </div>
    <?php endif; ?>

    <script>
        function openTopicModal() {
            var m = document.getElementById('topic-modal');
            if (m) {
                m.classList.add('active');
                m.classList.add('open');
            }
        }
        document.addEventListener('DOMContentLoaded', function() {
            // Form submissions reload this PHP page. Remember the reader's
            // position so reacting or commenting does not jump back to top.
            var savedScroll = sessionStorage.getItem('forum-scroll-position');
            if (savedScroll !== null) {
                sessionStorage.removeItem('forum-scroll-position');
                window.setTimeout(function() { window.scrollTo(0, Number(savedScroll) || 0); }, 0);
            }
            document.querySelectorAll('form[action=""], form:not([action])').forEach(function(form) {
                form.addEventListener('submit', function() {
                    sessionStorage.setItem('forum-scroll-position', String(window.scrollY));
                });
            });
            if (new URLSearchParams(window.location.search).get('new') === '1') {
                openTopicModal();
                // Không giữ ?new=1 sau khi mở modal, tránh các form khác (cảm xúc/bình luận)
                // tải lại trang và mở nhầm form đăng bài.
                window.history.replaceState({}, document.title, window.location.pathname);
            }
        });
        function closeTopicModal() {
            var m = document.getElementById('topic-modal');
            if (m) {
                m.classList.remove('active');
                m.classList.remove('open');
            }
        }
        // Xử lý xem trước ảnh khi chọn file
        function handleImagePreview(input) {
            var wrap = document.getElementById('image-preview-wrap');
            var img = document.getElementById('image-preview');
            if (input.files && input.files[0]) {
                var reader = new FileReader();
                reader.onload = function(e) {
                    img.src = e.target.result;
                    wrap.style.display = 'block';
                };
                reader.readAsDataURL(input.files[0]);
            }
        }
        // Delete ảnh xem trước nếu muốn hủy
        function removeImagePreview() {
            var input = document.getElementById('topic-image-input');
            var wrap = document.getElementById('image-preview-wrap');
            var img = document.getElementById('image-preview');
            if (input) input.value = '';
            if (img) img.src = '';
            if (wrap) wrap.style.display = 'none';
        }
        function toggleReactionPicker(button) {
            var control = button.closest('.reaction-control');
            document.querySelectorAll('.reaction-control.is-open').forEach(function(item) {
                if (item !== control) item.classList.remove('is-open');
            });
            if (control) control.classList.toggle('is-open');
        }
        document.addEventListener('click', function(e) {
            if (!e.target.closest('.reaction-control')) {
                document.querySelectorAll('.reaction-control.is-open').forEach(function(item) { item.classList.remove('is-open'); });
            }
        });
        // Close modal khi bấm ra ngoài vùng tối (backdrop)
        window.addEventListener('click', function(e) {
            var m = document.getElementById('topic-modal');
            if (e.target === m) {
                closeTopicModal();
            }
        });
        // Close modal khi bấm phím ESC
        window.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeTopicModal();
            }
        });
    </script>
</body>
</html>
