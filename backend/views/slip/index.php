<?php

/** @var yii\web\View $this */
/** @var common\models\Visit[] $visits */

use common\models\QueueTicket;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'ใบนำทาง (ทดสอบ) · SmartQueue';
$active = QueueTicket::find()->select(['queue_no', 'vn'])->where(['queue_date' => date('Y-m-d'), 'status' => QueueTicket::ACTIVE])->indexBy('vn')->column();
?>
<h1 style="font-size:28px;margin:6px 0 4px"><i class="fa-solid fa-print" aria-hidden="true"></i> ใบนำทางตัวอย่าง (Visit วันนี้)</h1>
<p class="ink2">ใช้ทดสอบระหว่างพัฒนา: เปิดใบนำทาง แล้วสแกน Barcode ที่หน้าจอเรียกคิว หรือสแกน QR ด้วยมือถือ<br>
ระบบจริง: QR และ Barcode จะพิมพ์บนใบนำทางของ HIS ตอนออก VN · สร้าง Visit ทดสอบเพิ่มด้วย <code>php yii seed/demo</code></p>
<div class="glass" style="padding:8px 20px">
<table class="table table-borderless align-middle mb-0" style="background:transparent">
  <thead><tr><th>VN</th><th>HN</th><th>ชื่อ</th><th>อายุ</th><th>คิวปัจจุบัน</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($visits as $v): ?>
    <tr>
      <td class="prompt"><?= Html::encode($v->vn) ?></td>
      <td><?= Html::encode($v->hn) ?></td>
      <td><?= Html::encode($v->patient?->getFullname()) ?></td>
      <td><?= Html::encode($v->patient?->getAgeText()) ?></td>
      <td class="prompt"><?= Html::encode($active[$v->vn] ?? '–') ?></td>
      <td class="text-end"><a class="btn-sq ghost" style="padding:6px 12px;font-size:14px" target="_blank" href="<?= Url::to(['print', 'vn' => $v->vn]) ?>">เปิดใบนำทาง</a></td>
    </tr>
  <?php endforeach ?>
  </tbody>
</table>
</div>
