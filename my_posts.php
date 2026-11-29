<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once 'config/db.php';
$userId = (int) $_SESSION['user_id'];
$message = '';
$error = '';

// Cho phép trang hồ sơ hoạt động ngay cả khi người dùng truy cập trước trang forum.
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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $topicId = (int) ($_POST['topic_id'] ?? 0);

    if ($action === 'edit_topic') {
        $content = trim($_POST['content'] ?? '');
        $title = trim($_POST['title'] ?? '');
        if ($topicId <= 0 || $content === '') {
            $error = 'Please enter your post content.';
        } else {
            if ($title === '') {
                $title = mb_substr($content, 0, 75);
                if (mb_strlen($content) > 75) $title .= '...';
            }
            $newImage = null;
            if (isset($_FILES['topic_image']) && $_FILES['topic_image']['error'] !== UPLOAD_ERR_NO_FILE) {
                $file = $_FILES['topic_image'];
                $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
                $mime = $file['error'] === UPLOAD_ERR_OK && is_uploaded_file($file['tmp_name']) ? mime_content_type($file['tmp_name']) : '';
                if ($file['error'] !== UPLOAD_ERR_OK) {
                    $error = 'Unable to upload the image. Please try again.';
                } elseif ($file['size'] > 5 * 1024 * 1024) {
                    $error = 'Images must not exceed 5 MB.';
                } elseif (!isset($allowed[$mime])) {
                    $error = 'Only JPG, PNG, WEBP, or GIF images are supported.';
                } else {
                    $uploadDir = __DIR__ . '/assets/images/';
                    if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
                    $newImage = 'assets/images/forum_' . time() . '_' . bin2hex(random_bytes(5)) . '.' . $allowed[$mime];
                    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/' . $newImage)) {
                        $error = 'Unable to save the image. Please try again.';
                    }
                }
            }
            if ($error === '') {
                $stmt = $pdo->prepare('UPDATE forum_topics SET title = ?, content = ?, image = COALESCE(?, image) WHERE id = ? AND user_id = ?');
                $stmt->execute([$title, $content, $newImage, $topicId, $userId]);
                $message = $stmt->rowCount() ? 'Post updated.' : 'Post not found or no changes were made.';
            }
        }
    } elseif ($action === 'delete_topic' && $topicId > 0) {
        $stmt = $pdo->prepare('DELETE FROM forum_topics WHERE id = ? AND user_id = ?');
        $stmt->execute([$topicId, $userId]);
        $message = $stmt->rowCount() ? 'Post and related comments deleted.' : 'Post to delete was not found.';
    }
}

$stmt = $pdo->prepare("SELECT t.*, 
    (SELECT COUNT(*) FROM forum_comments c WHERE c.topic_id = t.id) AS comment_count,
    (SELECT COUNT(*) FROM forum_reactions r WHERE r.topic_id = t.id) AS reaction_count
    FROM forum_topics t WHERE t.user_id = ? ORDER BY t.id DESC");
$stmt->execute([$userId]);
$posts = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Posts | EFootball</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Teko:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        * { box-sizing: border-box; } body { margin:0; background:#f8fafc; color:#111827; font-family:Outfit, sans-serif; }
        .container { width:min(1120px, calc(100% - 32px)); margin:auto; } .page { padding:42px 0 64px; }
        .header { display:flex; justify-content:space-between; align-items:center; gap:18px; padding-bottom:24px; border-bottom:1px solid #e5e7eb; margin-bottom:28px; }
        h1 { margin:0; font-family:Teko, sans-serif; font-size:3rem; line-height:1; text-transform:uppercase; } .sub { margin:7px 0 0; color:#6b7280; }
        .buttons { display:flex; flex-wrap:wrap; gap:10px; } .btn { display:inline-flex; gap:8px; align-items:center; border-radius:10px; padding:11px 16px; font-weight:700; text-decoration:none; border:1px solid #d1d5db; color:#111827; background:#fff; cursor:pointer; }
        .btn.primary { background:#111827; border-color:#111827; color:#fff; } .btn.danger { color:#b91c1c; border-color:#fecaca; background:#fff; } .btn:hover { transform:translateY(-1px); }
        .notice { padding:13px 16px; border-radius:10px; margin-bottom:18px; font-weight:600; } .success { background:#ecfdf5; color:#047857; border:1px solid #a7f3d0; } .error { background:#fef2f2; color:#b91c1c; border:1px solid #fecaca; }
        .post { background:#fff; border:1px solid #e5e7eb; border-radius:15px; padding:22px; margin-bottom:16px; box-shadow:0 4px 14px rgba(15,23,42,.04); } .post h2 { margin:0 0 8px; font-size:1.2rem; } .meta { color:#6b7280; font-size:.85rem; display:flex; gap:16px; flex-wrap:wrap; } .content { margin:16px 0; color:#374151; line-height:1.65; white-space:pre-wrap; } .image { display:block; max-width:100%; max-height:270px; border-radius:10px; border:1px solid #e5e7eb; margin-bottom:16px; } .actions { display:flex; gap:8px; }
        .empty { padding:50px 20px; text-align:center; color:#6b7280; background:#fff; border:1px dashed #cbd5e1; border-radius:15px; }.empty i { font-size:2.5rem; display:block; margin-bottom:12px; color:#9ca3af; }
        .modal { display:none; position:fixed; inset:0; background:rgba(15,23,42,.42); padding:20px; z-index:20; align-items:center; justify-content:center; }.modal.open { display:flex; }.modal-box { background:#fff; width:min(620px,100%); max-height:90vh; overflow:auto; border-radius:16px; padding:24px; box-shadow:0 20px 45px rgba(15,23,42,.22); }.modal-head { display:flex; justify-content:space-between; align-items:center; margin-bottom:18px; }.modal-head h2 { margin:0; }.close { border:0; background:transparent; font-size:1.2rem; cursor:pointer; color:#6b7280; } label { display:block; font-weight:700; margin:13px 0 6px; } input,textarea { width:100%; border:1px solid #d1d5db; border-radius:9px; padding:11px 12px; font:inherit; } textarea { min-height:150px; resize:vertical; }.image-editor { margin-top:18px; padding:14px; border:1px dashed #cbd5e1; border-radius:10px; background:#f8fafc; }.image-editor p { margin:0 0 10px; color:#64748b; font-size:.85rem; font-weight:500; }.image-preview { display:none; width:100%; max-height:220px; margin-top:12px; object-fit:contain; border:1px solid #e2e8f0; border-radius:8px; background:#fff; }.form-actions { display:flex; justify-content:flex-end; gap:10px; margin-top:18px; }
        @media(max-width:650px) { .header { align-items:flex-start; flex-direction:column; } h1 { font-size:2.5rem; } .actions { flex-wrap:wrap; } }
    </style>
<script src="js/validation.js?v=20261130" defer></script></head>
<body>
<main class="page"><div class="container">
    <header class="header"><div><a href="index.php" style="display:inline-flex;align-items:center;gap:9px;color:#0f172a;text-decoration:none;font-weight:900"><img src="assets/images/Logo.png" alt="" style="width:42px;height:42px;object-fit:contain;border-radius:10px;background:#000">FUCSPORTS</a><h1><i class="fas fa-user-pen"></i> My Posts</h1><p class="sub">Manage the posts you have shared with the community.</p></div><div class="buttons"><a class="btn primary" href="forum.php?new=1"><i class="fas fa-plus"></i> Create post</a><a class="btn" href="forum.php"><i class="fas fa-comments"></i> Forum</a></div></header>
    <?php if ($message): ?><div class="notice success"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="notice error"><i class="fas fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?></div><?php endif; ?>
    <?php if (!$posts): ?><section class="empty"><i class="far fa-pen-to-square"></i>You have not posted anything yet.<br><br><a class="btn primary" href="forum.php?new=1">Create your first post</a></section><?php endif; ?>
    <?php foreach ($posts as $post): ?><article class="post"><h2><?= htmlspecialchars($post['title'] ?: 'Untitled post') ?></h2><div class="meta"><span><i class="far fa-clock"></i> <?= date('d/m/Y H:i', strtotime($post['created_at'])) ?></span><span><i class="far fa-eye"></i> <?= (int)$post['views'] ?> views</span><span><i class="far fa-comment"></i> <?= (int)$post['comment_count'] ?> comments</span><span>😊 <?= (int)$post['reaction_count'] ?> reactions</span></div><div class="content"><?= htmlspecialchars($post['content']) ?></div><?php if ($post['image']): ?><img class="image" src="<?= htmlspecialchars($post['image']) ?>" alt="Post image"><?php endif; ?><div class="actions"><button class="btn" type="button" onclick='openEdit(<?= (int)$post['id'] ?>, <?= json_encode($post['content'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>, <?= json_encode($post['image'], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>)'><i class="fas fa-pen"></i> Edit</button><form method="POST" onsubmit="return confirm('Delete this post? Related comments and reactions will also be deleted.');"><input type="hidden" name="action" value="delete_topic"><input type="hidden" name="topic_id" value="<?= (int)$post['id'] ?>"><button class="btn danger" type="submit"><i class="fas fa-trash"></i> Delete</button></form></div></article><?php endforeach; ?>
</div></main>
<div class="modal" id="edit-modal"><div class="modal-box"><div class="modal-head"><h2>Edit post</h2><button class="close" type="button" aria-label="Close" onclick="closeEdit()"><i class="fas fa-times"></i></button></div><form method="POST" enctype="multipart/form-data"><input type="hidden" name="action" value="edit_topic"><input type="hidden" name="topic_id" id="edit-id"><label for="edit-content">Content</label><textarea id="edit-content" name="content" required></textarea><section class="image-editor" aria-labelledby="edit-image-label"><label id="edit-image-label" for="edit-image">Post image</label><p>Choose a new image to replace the current one. JPG, PNG, WEBP, GIF; maximum 5 MB.</p><input id="edit-image" name="topic_image" type="file" accept="image/jpeg,image/png,image/webp,image/gif"><img class="image-preview" id="edit-image-preview" alt="Post image preview"></section><div class="form-actions"><button class="btn" type="button" onclick="closeEdit()">Cancel</button><button class="btn primary" type="submit"><i class="fas fa-floppy-disk"></i> Save changes</button></div></form></div></div>
<script>function openEdit(id,content,image){document.getElementById('edit-id').value=id;document.getElementById('edit-content').value=content||'';const preview=document.getElementById('edit-image-preview');preview.src=image||'';preview.style.display=image?'block':'none';document.getElementById('edit-image').value='';document.getElementById('edit-modal').classList.add('open')}function closeEdit(){document.getElementById('edit-modal').classList.remove('open')}document.getElementById('edit-image').addEventListener('change',function(){const file=this.files[0],preview=document.getElementById('edit-image-preview');if(!file)return;preview.src=URL.createObjectURL(file);preview.style.display='block'});document.getElementById('edit-modal').addEventListener('click',function(e){if(e.target===this)closeEdit()})</script>
</body></html>
