<?php

/** @var yii\web\View $this */
/** @var string $from */
/** @var string $to */
/** @var int|null $pointId */
/** @var string|null $error */
/** @var common\models\ServicePoint[] $points */
/** @var array $summary */
/** @var array $daily */
/** @var array $hourly */
/** @var array $heatmap */
/** @var array $rooms */
/** @var int $days */
/** @var int $workdays */

use common\assets\LiquidAsset;
use common\models\ServiceRoom;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

$this->title = 'รายงาน · SmartQueue';
$this->registerJsFile('@web/js/sqchart.js', ['depends' => [LiquidAsset::class]]);
$m = fn($v) => $v === null ? '–' : $v;
$q = ['from' => $from, 'to' => $to, 'point' => $pointId];
$all = $summary['all'];
$dow = [1 => 'จ.', 2 => 'อ.', 3 => 'พ.', 4 => 'พฤ.', 5 => 'ศ.', 6 => 'ส.', 7 => 'อา.'];
$thDate = fn(string $d) => (int)substr($d, 8, 2) . '/' . (int)substr($d, 5, 2) . '/' . ((int)substr($d, 0, 4) + 543);
// sequential ramp (teal) สว่าง→เข้ม สำหรับ heatmap
$ramp = ['#e7f7f6', '#bfe9e6', '#86d5d0', '#3db9b3', '#0e8f8a'];
$heatMax = max(1, ...array_map(fn($r) => max(array_map('floatval', array_filter($r, fn($v) => $v !== null)) ?: [0]), $heatmap));
$cell = function ($v) use ($ramp, $heatMax) {
    if ($v === null) return '<td style="background:transparent" class="muted">·</td>';
    $i = $v <= 0 ? -1 : min(4, (int)floor($v / $heatMax * 4.999));
    $bg = $i < 0 ? 'rgba(15,42,61,.04)' : $ramp[$i];
    return '<td style="background:' . $bg . ';color:' . ($i >= 3 ? '#fff' : 'var(--ink)') . '" title="เฉลี่ย ' . $v . ' คิว/วัน">' . ($v > 0 ? $v : '') . '</td>';
};
$quick = [
    '7 วันล่าสุด' => [date('Y-m-d', strtotime('-6 days')), date('Y-m-d')],
    '30 วันล่าสุด' => [date('Y-m-d', strtotime('-29 days')), date('Y-m-d')],
    'เดือนนี้' => [date('Y-m-01'), date('Y-m-d')],
    'เดือนที่แล้ว' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
];
?>
<?= $this->render('@backend/views/admin/_head', ['icon' => 'chart-line', 'title' => 'รายงานย้อนหลัง',
    'action' => Html::a('<i class="fa-solid fa-file-excel" aria-hidden="true"></i> ส่งออก Excel', ['export'] + $q, ['class' => 'btn-sq c-green']) . ' ' . Html::a('<i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Dashboard วันนี้', ['index'], ['class' => 'btn-sq ghost'])]) ?>

<?= Html::beginForm(['range'], 'get', ['class' => 'glass filters']) ?>
  <div><label>ตั้งแต่</label><?= Html::input('date', 'from', $from, ['class' => 'form-control', 'max' => date('Y-m-d')]) ?></div>
  <div><label>ถึง</label><?= Html::input('date', 'to', $to, ['class' => 'form-control', 'max' => date('Y-m-d')]) ?></div>
  <div><label>จุดบริการ</label><?= Html::dropDownList('point', $pointId, \yii\helpers\ArrayHelper::map($points, 'id', 'name'), ['class' => 'form-select', 'prompt' => 'ทุกจุด']) ?></div>
  <button class="btn-sq c-sky" style="padding:8px 16px">ดูรายงาน</button>
  <div style="display:flex;gap:6px;flex-wrap:wrap;margin-left:auto">
    <?php foreach ($quick as $label => [$f, $t]): ?>
      <?= Html::a($label, ['range', 'from' => $f, 'to' => $t, 'point' => $pointId], ['class' => 'btn-sq mini ' . ($f === $from && $t === $to ? 'c-sky' : 'ghost')]) ?>
    <?php endforeach ?>
  </div>
<?= Html::endForm() ?>
<?php if ($error): ?><div class="admin-flash err"><?= Html::encode($error) ?></div><?php endif ?>

<p class="muted" style="margin:-4px 0 12px"><?= $thDate($from) ?> – <?= $thDate($to) ?> · <?= $days ?> วัน (มีบริการ <?= $workdays ?> วัน)</p>

<div class="kpis">
  <div class="glass kpi"><span>ผู้ป่วย</span><b><?= number_format($all['visits']) ?></b><small>ราย · เฉลี่ย <?= $workdays ? round($all['visits'] / $workdays) : 0 ?> รายต่อวันทำการ</small></div>
  <div class="glass kpi"><span>คิวที่ให้บริการเสร็จ</span><b><?= number_format($all['completed']) ?></b><small>จาก <?= number_format($all['tickets']) ?> คิว (ทุกขั้นตอน)</small></div>
  <div class="glass kpi"><span>เวลารอ (มัธยฐาน)</span><b><?= $m($all['wait']['median']) ?></b><small>นาที · P90 <?= $m($all['wait']['p90']) ?> นาที</small></div>
  <div class="glass kpi"><span>เวลาบริการ (มัธยฐาน)</span><b><?= $m($all['service']['median']) ?></b><small>นาที · P90 <?= $m($all['service']['p90']) ?> นาที</small></div>
  <div class="glass kpi"><span>ไม่มาตามเรียก</span><b><?= $all['tickets'] ? round($all['noshow'] / $all['tickets'] * 100, 1) : 0 ?>%</b><small><?= $all['noshow'] ?> คิว</small></div>
</div>

<section class="glass chart-card">
  <h3>สรุปรายจุดบริการ</h3>
  <table class="table admin-table">
    <thead><tr><th>จุดบริการ</th><th class="text-end">ผู้ป่วย</th><th class="text-end">คิวเสร็จ</th><th class="text-end">รอ มัธยฐาน</th><th class="text-end">รอ P90</th><th class="text-end">รอนานสุด</th><th class="text-end">บริการ มัธยฐาน</th><th class="text-end">ไม่มาตามเรียก</th><th class="text-end">คิวด่วน (เด็ก &lt;1 ปี)</th></tr></thead>
    <tbody>
    <?php foreach ($summary['points'] as $p): ?>
      <tr><td><span class="swatch" style="background:var(--<?= Html::encode($p['point']->color) ?>)"></span> <?= Html::encode($p['point']->name) ?></td>
        <td class="text-end"><?= number_format($p['visits']) ?></td><td class="text-end"><?= number_format($p['completed']) ?></td>
        <td class="text-end"><?= $m($p['wait']['median']) ?></td><td class="text-end"><?= $m($p['wait']['p90']) ?></td><td class="text-end"><?= $m($p['wait']['max']) ?></td>
        <td class="text-end"><?= $m($p['service']['median']) ?></td><td class="text-end"><?= $p['noshow'] ?></td><td class="text-end"><?= $p['priority'] ?></td></tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <p class="muted" style="font-size:13px;margin:6px 0 0">เวลาเป็นนาที · ผู้ป่วย 1 รายอาจมีหลายคิวในจุดเดียว (เช่น คัดกรอง แล้วห้องตรวจ)</p>
</section>

<section class="glass chart-card">
  <h3>จำนวนผู้ป่วยรายวัน</h3>
  <p>ชี้ที่แท่งเพื่อดูเวลารอของวันนั้น</p>
  <div id="daily"></div>
  <details style="margin-top:8px"><summary class="muted">ดูเป็นตาราง</summary>
    <table class="table admin-table">
      <thead><tr><th>วันที่</th><th class="text-end">ผู้ป่วย</th><th class="text-end">คิวเสร็จ</th><th class="text-end">รอ มัธยฐาน</th><th class="text-end">รอ P90</th><th class="text-end">บริการ มัธยฐาน</th><th class="text-end">ไม่มาตามเรียก</th></tr></thead>
      <tbody><?php foreach ($daily as $d): ?>
        <tr><td><?= $dow[(int)date('N', strtotime($d['date']))] ?> <?= $thDate($d['date']) ?></td><td class="text-end"><?= $d['visits'] ?></td><td class="text-end"><?= $d['completed'] ?></td>
          <td class="text-end"><?= $m($d['wait']['median']) ?></td><td class="text-end"><?= $m($d['wait']['p90']) ?></td><td class="text-end"><?= $m($d['service']['median']) ?></td><td class="text-end"><?= $d['noshow'] ?></td></tr>
      <?php endforeach ?></tbody>
    </table>
  </details>
</section>

<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(420px,1fr));gap:18px">
  <section class="glass chart-card">
    <h3>เข้าคิวเฉลี่ยต่อชั่วโมง</h3>
    <p>เฉลี่ยต่อวันทำการ · ใช้ดูช่วงที่ต้องเปิดห้องเพิ่ม</p>
    <div id="hourly"></div>
  </section>
  <section class="glass chart-card">
    <h3>ความหนาแน่นตามวันและเวลา</h3>
    <p>จำนวนเข้าคิวเฉลี่ยต่อวัน แยกวันในสัปดาห์ × ชั่วโมง</p>
    <div style="overflow-x:auto"><table class="heat">
      <tr><th></th><?php foreach (array_keys(reset($heatmap)) as $h): ?><th><?= str_pad((string)$h, 2, '0', STR_PAD_LEFT) ?></th><?php endforeach ?></tr>
      <?php foreach ($heatmap as $d => $row): if (array_filter($row, fn($v) => $v !== null && $v > 0) === [] && $d >= 6) continue; ?>
        <tr><th><?= $dow[$d] ?></th><?php foreach ($row as $v) echo $cell($v) ?></tr>
      <?php endforeach ?>
    </table></div>
    <div class="legend-ramp">น้อย <?php foreach ($ramp as $c): ?><i style="background:<?= $c ?>"></i><?php endforeach ?> มาก (สูงสุด <?= $heatMax ?> คิว/วัน)</div>
  </section>
</div>

<section class="glass chart-card">
  <h3>รายห้อง</h3>
  <table class="table admin-table">
    <thead><tr><th>จุดบริการ</th><th>ห้อง</th><th>ประเภท</th><th class="text-end">ให้บริการเสร็จ</th><th class="text-end">เฉลี่ยต่อวันทำการ</th><th class="text-end">บริการ มัธยฐาน</th><th class="text-end">บริการ P90</th></tr></thead>
    <tbody><?php foreach ($rooms as $r): ?>
      <tr><td><?= Html::encode($r['room']->servicePoint->name) ?></td><td><?= Html::encode($r['room']->name) ?></td><td><?= Html::encode(ServiceRoom::TYPES[$r['room']->room_type]) ?></td>
        <td class="text-end"><?= $r['completed'] ?></td><td class="text-end"><?= $workdays ? round($r['completed'] / $workdays, 1) : 0 ?></td>
        <td class="text-end"><?= $m($r['service']['median']) ?></td><td class="text-end"><?= $m($r['service']['p90']) ?></td></tr>
    <?php endforeach ?></tbody>
  </table>
</section>

<p class="muted" style="font-size:13px">เวลารอ = ถูกเรียกครั้งแรก − เข้าคิว · เวลาบริการ = เสร็จสิ้น − ถูกเรียก · ไม่มาตามเรียก = คิวที่จบวันในสถานะข้าม · รายงานไม่มีชื่อหรือเลขประจำตัวผู้ป่วย</p>

<?php
$dailyJs = Json::htmlEncode(array_map(fn($d) => [
    'label' => (int)substr($d['date'], 8, 2) . '/' . (int)substr($d['date'], 5, 2), 'value' => $d['visits'],
    'tip' => Html::encode($dow[(int)date('N', strtotime($d['date']))] . ' ' . $thDate($d['date'])) . ' · ผู้ป่วย <b>' . $d['visits'] . '</b> ราย · รอ (มัธยฐาน) ' . $m($d['wait']['median']) . ' นาที',
], $daily));
$hourlyJs = Json::htmlEncode(array_map(fn($h) => [
    'label' => str_pad((string)$h['hour'], 2, '0', STR_PAD_LEFT), 'value' => $h['perDay'],
    'tip' => sprintf('%02d:00–%02d:00', $h['hour'], $h['hour'] + 1) . ' · เฉลี่ย <b>' . $h['perDay'] . '</b> คิว/วัน · รอ (มัธยฐาน) ' . $m($h['wait']) . ' นาที',
], $hourly));
$this->registerJs(<<<JS
(function(){
  const draw = () => {
    SQChart.bars(document.getElementById('daily'), {$dailyJs}, { label: 'จำนวนผู้ป่วยรายวัน', unit: 'ราย' });
    SQChart.bars(document.getElementById('hourly'), {$hourlyJs}, { label: 'เข้าคิวเฉลี่ยต่อชั่วโมง', unit: 'คิว/วัน', height: 200 });
  };
  draw(); addEventListener('resize', draw);
})();
JS);
