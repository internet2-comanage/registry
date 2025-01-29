<?php
$petition_attributes = $vv_petition_attributes->toArray();
?>
<ul>
  <?php foreach ($petition_attributes as $attribute): ?>
    <li>ID: <?= $attribute->id?>, Value: <?= $attribute->value?>, Column Name: <?= $attribute->column_name ?></li>
  <?php endforeach; ?>
</ul>
