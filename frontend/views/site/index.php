<?php

/** @var yii\web\View $this */
/** @var common\models\ServicePoint[] $points */

use common\assets\LiquidAsset;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'SmartQueue · จอแสดงคิว';
$logo = $this->assetManager->getPublishedUrl((new LiquidAsset())->sourcePath) . '/img/moph-logo.png';
?>
<div style="max-width:760px;margin:0 auto;padding:40px 16px">
  <div class="brand" style="margin-bottom:24px"><img src="<?= $logo ?>" alt=""><div><b>SmartQueue</b><span><?= Html::encode(Yii::$app->params['hospitalName']) ?></span></div></div>
  <div class="glass" style="padding:28px">
    <h2 style="margin-bottom:6px"><i class="fa-solid fa-tv" aria-hidden="true"></i> จอแสดงคิว Android TV</h2>
    <p class="ink2" style="margin-top:0">ตั้ง URL ด้านล่างเป็นหน้าแรกของ Kiosk Browser บนทีวีแต่ละจุด</p>
    <div style="display:grid;gap:12px">
    <?php foreach ($points as $p): ?>
      <a class="btn-sq c-<?= Html::encode($p->color) ?>" style="justify-content:space-between" href="<?= Url::to(['display/index', 'p' => $p->code]) ?>">
        <span><?= Html::encode($p->name) ?></span><span class="pill" style="color:var(--ink)">คิว <?= Html::encode($p->prefix) ?>xxx</span>
      </a>
    <?php endforeach ?>
    </div>
  </div>
</div>
