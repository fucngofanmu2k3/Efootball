<?php
// Keep bookmarked comparison links working with the shared star-based comparison.
$ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string)($_GET['ids'] ?? ''))), static fn($id) => $id > 0))), 0, 4);
$query = $ids ? '?compare=' . implode(',', $ids) : '';
header('Location: index.php' . $query . '#products-section', true, 302);
exit;
