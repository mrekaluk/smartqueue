<?php

/** @var yii\web\View $this */
/** @var common\models\Route[] $routes */
/** @var array<int,int> $inUse */
/** @var array<int,common\models\Route[]> $entryConflicts */

use common\models\ServiceRoom;
use yii\helpers\Html;

$this->title = 'เส้นทางบริการ · ตั้งค่า';
?>
<?= $this->render('../_head', ['icon' => 'route', 'title' => 'เส้นทางบริการ', 'action' => Html::a('<i class="fa-solid fa-plus" aria-hidden="true"></i> เพิ่มเส้นทาง', ['create'], ['class' => 'btn-sq c-teal'])]) ?>

<?php foreach ($entryConflicts as $rs): ?>
  <div class="admin-flash err"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> เส้นทาง <?= Html::encode(implode(', ', array_map(fn($r) => $r->name, $rs))) ?> เริ่มที่ <?= Html::encode($rs[0]->steps[0]->servicePoint->name) ?> เหมือนกัน —
    ตอนเข้าคิวระบบจะใช้ "<?= Html::encode($rs[0]->name) ?>" เสมอ ให้ปิดเส้นทางที่ไม่ใช้ หรือเปลี่ยนจุดเริ่มต้น</div>
<?php endforeach ?>

<section class="glass admin-card">
  <p class="muted" style="margin:0 0 12px">ผู้ป่วยเข้าคิวที่จุดไหนก่อน ระบบเลือกเส้นทางที่ <b>เริ่มต้นที่จุดนั้น</b> แล้วส่งต่อขั้นถัดไปให้อัตโนมัติเมื่อกด "เสร็จสิ้น"
    · ขั้น <i>ถ้ามี</i> ข้ามได้ด้วยปุ่ม "เสร็จ (ไม่มีค่าใช้จ่าย)"</p>
  <table class="table admin-table">
    <thead><tr><th>ชื่อเส้นทาง</th><th>ขั้นตอน</th><th>วันนี้</th><th>สถานะ</th><th class="text-end">จัดการ</th></tr></thead>
    <tbody>
    <?php foreach ($routes as $r): ?>
      <tr>
        <td><b><?= Html::encode($r->name) ?></b></td>
        <td>
          <?php foreach ($r->steps as $i => $s): ?>
            <?= $i ? ' → ' : '' ?><span class="tag" title="<?= Html::encode(ServiceRoom::TYPES[$s->room_type] ?? '') ?>"><?= $s->step_no ?>. <?= Html::encode($s->label) ?>
              <small class="muted">· <?= Html::encode($s->servicePoint->name) ?></small><?= $s->is_optional ? ' <i>(ถ้ามี)</i>' : '' ?></span>
          <?php endforeach ?>
        </td>
        <td><?= $inUse[$r->id] ? '<span class="tag warn">กำลังใช้ ' . $inUse[$r->id] . ' ราย</span>' : '<span class="muted">–</span>' ?></td>
        <td><?= $r->is_active ? '<span class="tag on">เปิด</span>' : '<span class="tag off">ปิด</span>' ?></td>
        <td class="text-end text-nowrap">
          <?= Html::a('แก้ไข', ['update', 'id' => $r->id], ['class' => 'btn-sq ghost mini']) ?>
          <?= Html::a('ลบ', ['delete', 'id' => $r->id], ['class' => 'btn-sq ghost mini danger', 'data-method' => 'post', 'data-confirm' => 'ลบเส้นทาง "' . $r->name . '" ?']) ?>
        </td>
      </tr>
    <?php endforeach ?>
    </tbody>
  </table>
</section>
