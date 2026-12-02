<?php

/** @var string $icon ชื่อไอคอน Font Awesome เช่น gear */
/** @var string $title */
/** @var string|null $action */

use common\helpers\Icon;
use yii\helpers\Html;
?>
<div class="admin-head">
  <h1><?= Icon::i($icon) ?> <?= Html::encode($title) ?></h1>
  <?= $action ?? '' ?>
</div>
<?php foreach (['success' => 'ok', 'error' => 'err'] as $k => $cls): ?>
  <?php if ($msg = Yii::$app->session->getFlash($k)): ?>
    <div class="admin-flash <?= $cls ?>"><?= Html::encode($msg) ?></div>
  <?php endif ?>
<?php endforeach ?>
