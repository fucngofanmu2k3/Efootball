<?php
// Translate known system-generated labels only; names and customer-entered addresses are retained.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../config/db.php';
$apply=in_array('--apply',$argv,true);
$prefixes=[
    'Nhập hàng '=>'Stock receipt ',
    'Nhap bo sung 5 doi cho size chua co hang - '=>'Added 5 pairs for missing sizes - ',
    'Bo sung size chua ton tai, 10 doi - '=>'Added missing sizes, 10 pairs each - ',
];
$changes=[];
$pdo->beginTransaction();
try {
    $rows=$pdo->query('SELECT id,note FROM inventory_movements FOR UPDATE')->fetchAll();
    foreach ($rows as $row) {
        foreach ($prefixes as $from=>$to) {
            if (str_starts_with((string)$row['note'],$from)) {
                $changes[]=['id'=>$row['id'],'old'=>$row['note'],'new'=>$to.substr($row['note'],strlen($from))];
                break;
            }
        }
    }
    if ($apply) {
        $stmt=$pdo->prepare('UPDATE inventory_movements SET note=? WHERE id=? AND note=?');
        foreach ($changes as $change) $stmt->execute([$change['new'],$change['id'],$change['old']]);
        $stmt=$pdo->prepare('UPDATE orders SET shipping_address=? WHERE shipping_address=?');
        $stmt->execute(['Store pickup at FUCSPORTS','Nhận tại cửa hàng FUCSPORTS']);
        $pickups=$stmt->rowCount();
        $stmt=$pdo->prepare('UPDATE users SET ban_reason=? WHERE ban_reason=?');
        $stmt->execute(['Violation of forum rules.','Vi phạm quy định diễn đàn.']);
        $reasons=$stmt->rowCount();
        $pdo->commit();
        echo 'Updated '.count($changes)." inventory notes, $pickups pickup labels, and $reasons system moderation labels.\n";
    } else {
        $pdo->rollBack();
        echo 'Preview: '.count($changes)." inventory notes match known system text. No data changed.\n";
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
