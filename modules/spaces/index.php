<?php
$title = '空間查詢';
$rooms = query('SELECT code, name, capacity FROM classrooms ORDER BY code')->fetchAll();
?>
<h1>空間查詢</h1>
<div class="panel table-wrap">
<table>
    <thead><tr><th>教室代號</th><th>名稱</th><th>容量</th></tr></thead>
    <tbody>
    <?php foreach ($rooms as $room): ?>
        <tr><td><?= e($room['code']) ?></td><td><?= e($room['name']) ?></td><td><?= e($room['capacity']) ?> 人</td></tr>
    <?php endforeach ?>
    <?php if (!$rooms): ?><tr><td colspan="3">目前沒有教室資料。</td></tr><?php endif ?>
    </tbody>
</table>
</div>
