<?php

/** @var yii\web\View $this */
/** @var common\models\Route $route */
/** @var array $steps */
/** @var common\models\ServicePoint[] $points */
/** @var string[] $errors */
/** @var int $inUse */

use common\models\ServiceRoom;
use yii\helpers\Html;
use yii\helpers\Json;

$isNew = $route->isNewRecord;
$this->title = ($isNew ? 'เพิ่ม' : 'แก้ไข') . 'เส้นทาง · ตั้งค่า';
// ประเภทห้องที่มีจริงในแต่ละจุด (ให้ dropdown เลือกได้เฉพาะที่มี)
$typesByPoint = [];
foreach ($points as $p) {
    foreach ($p->rooms as $r) {
        $typesByPoint[$p->id][$r->room_type] = ServiceRoom::TYPES[$r->room_type];
    }
}
$pointNames = [];
foreach ($points as $p) {
    $pointNames[$p->id] = $p->name . ($p->is_active ? '' : ' (ปิด)');
}
?>
<?= $this->render('../_head', ['icon' => 'route', 'title' => ($isNew ? 'เพิ่มเส้นทาง' : 'แก้ไขเส้นทาง · ' . $route->getOldAttribute('name')), 'action' => Html::a('<i class="fa-solid fa-arrow-left" aria-hidden="true"></i> กลับ', ['index'], ['class' => 'btn-sq ghost'])]) ?>

<?php if ($inUse): ?>
  <div class="admin-flash err"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> มีผู้ป่วยกำลังใช้เส้นทางนี้ <?= $inUse ?> ราย — แก้ได้เฉพาะชื่อ/สถานะ ส่วนขั้นตอนแก้ได้หลังปิดคลินิก</div>
<?php endif ?>
<?php foreach ($errors as $e): ?><div class="admin-flash err"><?= Html::encode($e) ?></div><?php endforeach ?>

<section class="glass admin-card" style="max-width:980px">
  <?= Html::beginForm() ?>
  <div class="row g-3 align-items-end">
    <div class="col-md-7">
      <label class="form-label">ชื่อเส้นทาง</label>
      <?= Html::activeTextInput($route, 'name', ['class' => 'form-control' . ($route->hasErrors('name') ? ' is-invalid' : ''), 'maxlength' => 100, 'placeholder' => 'เช่น เด็กป่วย']) ?>
      <div class="invalid-feedback"><?= Html::encode($route->getFirstError('name')) ?></div>
    </div>
    <div class="col-md-5"><label><?= Html::activeCheckbox($route, 'is_active', ['label' => ' เปิดใช้งาน']) ?></label></div>
  </div>

  <h3 style="font-size:18px;margin:22px 0 10px">ขั้นตอน</h3>
  <table class="table admin-table" id="steps">
    <thead><tr><th style="width:40px">#</th><th>จุดบริการ</th><th>ประเภทห้อง</th><th>ชื่อขั้นตอน (หน้าผู้ปกครอง)</th><th>ถ้ามี</th><th></th></tr></thead>
    <tbody></tbody>
  </table>
  <button type="button" class="btn-sq ghost mini" id="addStep"><i class="fa-solid fa-plus" aria-hidden="true"></i> เพิ่มขั้นตอน</button>

  <div style="display:flex;gap:10px;margin-top:22px">
    <button class="btn-sq c-teal"><?= $isNew ? 'เพิ่มเส้นทาง' : 'บันทึก' ?></button>
    <?= Html::a('ยกเลิก', ['index'], ['class' => 'btn-sq ghost']) ?>
  </div>
  <?= Html::endForm() ?>
</section>

<?php
$data = Json::htmlEncode(['steps' => $steps ?: [['service_point_id' => '', 'room_type' => '', 'label' => '', 'is_optional' => 0]],
    'points' => $pointNames, 'types' => $typesByPoint, 'locked' => (bool)$inUse]);
$js = <<<JS
(function(){
  const D = {$data};
  const tb = document.querySelector('#steps tbody');
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
  const opts = (map, sel, prompt) => '<option value="">' + prompt + '</option>' + Object.entries(map || {}).map(([v, t]) =>
      '<option value="' + esc(v) + '"' + (String(v) === String(sel) ? ' selected' : '') + '>' + esc(t) + '</option>').join('');
  function row(s){
    const tr = document.createElement('tr');
    tr.innerHTML = '<td class="n"></td>' +
      '<td><select class="form-select" data-k="service_point_id">' + opts(D.points, s.service_point_id, '— เลือกจุด —') + '</select></td>' +
      '<td><select class="form-select" data-k="room_type">' + opts(D.types[s.service_point_id], s.room_type, '— ประเภทห้อง —') + '</select></td>' +
      '<td><input class="form-control" data-k="label" maxlength="100" value="' + esc(s.label) + '" placeholder="เช่น ตรวจโดยแพทย์"></td>' +
      '<td class="text-center"><input type="checkbox" data-k="is_optional" value="1"' + (s.is_optional ? ' checked' : '') + '></td>' +
      '<td class="text-nowrap"><button type="button" class="btn-sq ghost mini" data-a="up" title="เลื่อนขึ้น"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></button> <button type="button" class="btn-sq ghost mini" data-a="down" title="เลื่อนลง"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></button> ' +
      '<button type="button" class="btn-sq ghost mini danger" data-a="del"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></td>';
    tr.querySelector('[data-k=service_point_id]').addEventListener('change', e => {
      const t = tr.querySelector('[data-k=room_type]'); const keep = t.value;
      t.innerHTML = opts(D.types[e.target.value], keep, '— ประเภทห้อง —');
    });
    return tr;
  }
  function renumber(){
    [...tb.rows].forEach((tr, i) => {
      tr.querySelector('.n').textContent = i + 1;
      tr.querySelectorAll('[data-k]').forEach(el => el.name = 'steps[' + i + '][' + el.dataset.k + ']');
    });
  }
  D.steps.forEach(s => tb.appendChild(row(s)));
  renumber();
  document.getElementById('addStep').addEventListener('click', () => { tb.appendChild(row({})); renumber(); });
  tb.addEventListener('click', e => {
    const btn = e.target.closest('[data-a]'); const a = btn && btn.dataset.a; if (!a) return;
    const tr = e.target.closest('tr');
    if (a === 'del') { if (tb.rows.length > 1) tr.remove(); }
    if (a === 'up' && tr.previousElementSibling) tb.insertBefore(tr, tr.previousElementSibling);
    if (a === 'down' && tr.nextElementSibling) tb.insertBefore(tr.nextElementSibling, tr);
    renumber();
  });
  if (D.locked) document.querySelectorAll('#steps select, #steps input, #steps button, #addStep').forEach(el => el.disabled = true);
})();
JS;
$this->registerJs($js);
