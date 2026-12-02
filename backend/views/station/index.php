<?php

/** @var yii\web\View $this */
/** @var common\models\ServicePoint[] $points */

use common\models\ServiceRoom;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'เลือกห้องที่ประจำ · SmartQueue';
?>
<h1 style="font-size:30px;margin:6px 0 4px"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i> เลือกห้องที่ประจำวันนี้</h1>
<p class="ink2">ระบบจะจำห้องที่เลือกไว้ทั้งวัน เปลี่ยนได้จากหน้าจอเรียกคิว</p>
<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:20px">
<?php foreach ($points as $p): ?>
  <section class="glass c-<?= Html::encode($p->color) ?>" style="padding:22px">
    <h2 style="font-size:22px;display:flex;align-items:center;gap:10px">
      <span class="qno" style="font-size:28px"><?= Html::encode($p->prefix) ?></span><?= Html::encode($p->name) ?>
    </h2>
    <div style="display:grid;gap:10px;margin-top:14px">
    <?php foreach ($p->rooms as $r): ?>
      <a class="btn-sq c-<?= Html::encode($r->color ?: $p->color) ?>" style="justify-content:space-between" href="<?= Url::to(['room', 'id' => $r->id]) ?>">
        <span><?= Html::encode($r->name) ?></span>
        <span class="pill" style="color:var(--ink)"><?= Html::encode(ServiceRoom::TYPES[$r->room_type]) ?><?= $r->is_open ? '' : ' · ปิด' ?></span>
      </a>
    <?php endforeach ?>
    </div>
  </section>
<?php endforeach ?>
</div>
