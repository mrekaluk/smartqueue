<?php

/** @var yii\web\View $this */
/** @var string $content */

use backend\assets\AppAsset;
use common\assets\LiquidAsset;
use yii\helpers\Html;

AppAsset::register($this);
LiquidAsset::register($this);
?>
<?php $this->beginPage() ?>
<!DOCTYPE html>
<html lang="th" data-bs-theme="light">
<head>
    <meta charset="<?= Yii::$app->charset ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php $this->registerCsrfMetaTags() ?>
    <title><?= Html::encode($this->title) ?></title>
    <?php $this->head() ?>
</head>
<body class="sq d-flex justify-content-center align-items-center" style="min-height:100vh">
<?php $this->beginBody() ?>
<?= $content ?>
<?php $this->endBody() ?>
</body>
</html>
<?php $this->endPage();
