<?php

/** @var yii\web\View $this */
/** @var string $content */

use common\assets\LiquidAsset;
use yii\helpers\Html;

LiquidAsset::register($this);
?>
<?php $this->beginPage() ?>
<!DOCTYPE html>
<html lang="th">
<head>
    <meta charset="<?= Yii::$app->charset ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0ea5a4">
    <?= Html::csrfMetaTags() ?>
    <title><?= Html::encode($this->title ?: 'SmartQueue') ?></title>
    <?php $this->head() ?>
</head>
<body class="sq <?= Html::encode($this->params['bodyClass'] ?? '') ?>">
<?php $this->beginBody() ?>
<span class="pill conn"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> กำลังเชื่อมต่อใหม่…</span>
<?= $content ?>
<?php $this->endBody() ?>
</body>
</html>
<?php $this->endPage() ?>
