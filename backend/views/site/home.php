<?php

/** @var yii\web\View $this */

$this->title = 'SmartQueue';
?>
<section class="glass" style="padding:28px">
  <h1 style="font-size:28px">สวัสดีค่ะ <?= yii\helpers\Html::encode(Yii::$app->user->identity->fullname ?: Yii::$app->user->identity->username) ?></h1>
  <p class="muted" style="margin-top:8px">บัญชีนี้ยังไม่มีเมนูที่ใช้ได้ Dashboard และรายงานสำหรับผู้บริหารจะเปิดในขั้นถัดไปของเฟส 2</p>
  <p class="muted">หากต้องการสิทธิ์เพิ่ม กรุณาติดต่อผู้ดูแลระบบ</p>
</section>
