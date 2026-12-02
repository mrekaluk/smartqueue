<?php

/** @var yii\web\View $this */

use backend\controllers\ReportController;
use common\assets\LiquidAsset;
use common\assets\RealtimeAsset;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'Dashboard · SmartQueue';
$this->registerJsFile('@web/js/sqchart.js', ['depends' => [LiquidAsset::class]]);
$rt = RealtimeAsset::client($this, ReportController::channels(), Url::to(['rt-token']));
$todayUrl = Url::to(['today']);
$poll = 30;   // ไม่มี realtime ก็อัปเดตทุก 30 วินาที (Dashboard ไม่ต้องเร็วเท่าจอเรียกคิว)
?>
<?= $this->render('@backend/views/admin/_head', ['icon' => 'chart-column', 'title' => 'Dashboard วันนี้',
    'action' => '<span class="pill" id="upd">กำลังโหลด…</span> ' . Html::a('รายงานย้อนหลัง <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>', ['range'], ['class' => 'btn-sq ghost'])]) ?>

<div class="kpis">
  <div class="glass kpi"><span>ผู้ป่วยวันนี้</span><b id="k-visits">–</b><small>ราย (นับครั้งเดียวต่อคน)</small></div>
  <div class="glass kpi"><span>กำลังรอ</span><b id="k-waiting">–</b><small>คิว ทุกจุด</small></div>
  <div class="glass kpi"><span>ให้บริการเสร็จ</span><b id="k-done">–</b><small>คิว (นับทุกขั้นตอน)</small></div>
  <div class="glass kpi"><span>เวลารอ (มัธยฐาน)</span><b id="k-wait">–</b><small id="k-wait90">นาที</small></div>
  <div class="glass kpi"><span>ไม่มาตามเรียก</span><b id="k-noshow">–</b><small>คิวที่ถูกข้าม</small></div>
</div>

<div class="pcards" id="points"></div>

<section class="glass chart-card">
  <h3>ผู้ป่วยเข้าคิวรายชั่วโมง (วันนี้)</h3>
  <p>ทุกจุดรวมกัน · ชี้ที่แท่งเพื่อดูจำนวนและเวลารอ</p>
  <div id="hourly"></div>
  <details style="margin-top:8px"><summary class="muted">ดูเป็นตาราง</summary><table class="table admin-table" id="hourlyTable"></table></details>
</section>

<p class="muted" style="font-size:13px">เวลารอ = ถูกเรียกครั้งแรก − เข้าคิว · เวลาบริการ = เสร็จสิ้น − ถูกเรียก · ใช้มัธยฐานเป็นค่าหลัก (คิวที่ค้างนานผิดปกติไม่ทำให้ค่าเพี้ยน) และ P90 = 9 ใน 10 คิวรอไม่เกินค่านี้</p>

<?php
$js = <<<JS
(function(){
  const esc = SQChart.esc, m = v => v === null || v === undefined ? '–' : v;
  function render(d){
    document.getElementById('upd').innerHTML = '<i class="fa-solid fa-circle" aria-hidden="true"></i> อัปเดต ' + d.updatedAt;
    document.getElementById('k-visits').textContent = d.all.visits;
    document.getElementById('k-waiting').textContent = d.all.waiting;
    document.getElementById('k-done').textContent = d.all.completed;
    document.getElementById('k-wait').textContent = m(d.all.wait.median);
    document.getElementById('k-wait90').textContent = 'นาที · P90 ' + m(d.all.wait.p90) + ' นาที';
    document.getElementById('k-noshow').textContent = d.all.noshow;
    document.getElementById('points').innerHTML = d.points.map(p => {
      const long = p.longestWaitMin;
      const longTxt = long === null ? '–' : (long >= 30 ? '<span class="tag off"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> ' + long + ' นาที</span>' : long + ' นาที');
      return '<section class="glass pcard c-' + esc(p.point.color) + '">' +
        '<h3>' + esc(p.point.name) + ' <small class="muted">ห้องเปิด ' + p.roomsOpen + '/' + p.roomsTotal + '</small></h3>' +
        '<div class="big">' + p.waiting + ' <small style="font-size:16px;color:var(--ink2);font-weight:500">คิวรอ</small></div>' +
        '<dl><dt>กำลังรับบริการ</dt><dd>' + p.inService + '</dd>' +
        '<dt>เสร็จแล้ววันนี้</dt><dd>' + p.completed + '</dd>' +
        '<dt>รอนานสุดตอนนี้</dt><dd>' + longTxt + '</dd>' +
        '<dt>เวลารอ มัธยฐาน / P90</dt><dd>' + m(p.wait.median) + ' / ' + m(p.wait.p90) + ' นาที</dd>' +
        '<dt>เวลาบริการ มัธยฐาน</dt><dd>' + m(p.service.median) + ' นาที</dd>' +
        '<dt>ไม่มาตามเรียก</dt><dd>' + p.noshow + '</dd></dl></section>';
    }).join('');
    const h = d.hourly.map(r => ({ label: String(r.hour).padStart(2, '0'), value: r.arrivals,
      tip: String(r.hour).padStart(2, '0') + ':00–' + String(r.hour + 1).padStart(2, '0') + ':00 · เข้าคิว <b>' + r.arrivals + '</b> คิว · รอ (มัธยฐาน) ' + m(r.wait) + ' นาที' }));
    SQChart.bars(document.getElementById('hourly'), h, { label: 'จำนวนเข้าคิวรายชั่วโมง', unit: 'คิว' });
    document.getElementById('hourlyTable').innerHTML = '<thead><tr><th>ชั่วโมง</th><th>เข้าคิว</th><th>รอ (มัธยฐาน, นาที)</th></tr></thead><tbody>' +
      d.hourly.map(r => '<tr><td>' + String(r.hour).padStart(2, '0') + ':00</td><td>' + r.arrivals + '</td><td>' + m(r.wait) + '</td></tr>').join('') + '</tbody>';
  }
  let last = null;
  SQ.poll('{$todayUrl}', d => { last = d; render(d); }, {$poll}, {$rt});
  addEventListener('resize', () => last && render(last));
})();
JS;
$this->registerJs($js);
