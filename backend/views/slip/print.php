<?php

/** @var yii\web\View $this */
/** @var common\models\Visit $visit */
/** @var string $qr SVG */
/** @var string $barcode SVG */
/** @var string $url */

use yii\helpers\Html;

$this->title = 'ใบนำทาง ' . $visit->vn;
$p = $visit->patient;
?>
<style>
.slip{width:80mm;background:#fff;color:#000;padding:6mm;font-family:'Sarabun';font-size:13px;border-radius:8px;box-shadow:0 10px 30px rgba(0,0,0,.12)}
.slip h2{font-family:'Prompt';font-size:16px;text-align:center;margin:0 0 4px}
.slip .row2{display:flex;justify-content:space-between}
.slip .qr svg{width:38mm;height:38mm;display:block;margin:4px auto}
.slip .bc{text-align:center;margin-top:6px}
.slip .bc svg{max-width:100%;height:14mm}
.slip hr{border:0;border-top:1px dashed #999;margin:8px 0}
.slip .hint{text-align:center;font-size:11px}
@media print{body{background:#fff!important}.slip{box-shadow:none}.noprint{display:none}}
</style>
<div>
<div class="slip">
  <h2>ใบนำทางผู้ป่วยนอก</h2>
  <div style="text-align:center"><?= Html::encode(Yii::$app->params['hospitalName']) ?></div>
  <hr>
  <div class="row2"><span>HN <b><?= Html::encode($visit->hn) ?></b></span><span>VN <b><?= Html::encode($visit->vn) ?></b></span></div>
  <div><b><?= Html::encode($p?->getFullname()) ?></b> · อายุ <?= Html::encode($p?->getAgeText()) ?></div>
  <div>วันที่ <?= Yii::$app->formatter->asDate($visit->visit_date, 'php:j/n/') . ((int)substr($visit->visit_date, 0, 4) + 543) ?></div>
  <hr>
  <div class="qr"><?= $qr ?></div>
  <div class="hint"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i> สแกน QR เพื่อดูคิวและรับแจ้งเตือนบนมือถือ<br>(ใช้ได้เฉพาะวันนี้)</div>
  <div class="bc"><?= $barcode ?><div style="letter-spacing:2px"><?= Html::encode($visit->vn) ?></div></div>
</div>
<p class="noprint" style="text-align:center;margin-top:14px"><button class="btn-sq c-teal" onclick="print()"><i class="fa-solid fa-print" aria-hidden="true"></i> พิมพ์</button>
<a class="btn-sq ghost" target="_blank" href="<?= Html::encode($url) ?>">เปิดหน้าคิวของผู้ปกครอง</a></p>
</div>
