<?php

/** @var yii\web\View $this */

use common\helpers\Icon;
use common\services\SystemCheck;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'ทดสอบการเชื่อมต่อ · ตั้งค่า';
$this->registerCss(<<<CSS
.chk-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(340px,1fr));gap:14px}
.chk{padding:16px 18px;display:flex;flex-direction:column;gap:6px}
.chk .hd{display:flex;gap:10px;align-items:center}
.chk .ic{font-size:22px;color:var(--teal);width:30px;text-align:center}
.chk .hd b{font-family:'Prompt';font-size:17px}
.chk .hd small{display:block;color:var(--muted);font-size:13px}
.chk .hd .tag{margin-left:auto;white-space:nowrap}
.chk .dt{font-size:14px;color:var(--ink2);word-break:break-word}
.chk ul{list-style:none;padding:0;margin:4px 0 0;font-size:14px}
.chk li{display:flex;gap:8px;padding:5px 0;border-top:1px solid rgba(15,42,61,.06)}
.chk li i{margin-top:3px} .chk li b{font-weight:600;font-family:'Prompt'}
.chk .ft{display:flex;align-items:center;gap:8px;margin-top:auto;padding-top:6px;font-size:13px;color:var(--muted)}
.chk .ft button{margin-left:auto}
.s-ok{color:var(--green)} .s-warn{color:var(--amber)} .s-fail{color:var(--red)} .s-off{color:var(--muted)}
.summary{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:14px}
.scan-out{font-size:14px;margin-top:8px}
CSS);
?>
<?= $this->render('../_head', ['icon' => 'stethoscope', 'title' => 'ทดสอบการเชื่อมต่อระบบและอุปกรณ์',
    'action' => '<span style="display:flex;gap:8px">' . Html::a(Icon::i('plug') . ' ตั้งค่า HOSxP', ['his'], ['class' => 'btn-sq ghost'])
        . '<button class="btn-sq c-teal" id="run-all">' . Icon::i('arrows-rotate') . ' ทดสอบใหม่ทั้งหมด</button></span>']) ?>

<div class="summary" id="summary"><span class="muted"><?= Icon::i('spinner', 'fa-spin') ?> กำลังทดสอบ…</span></div>

<div class="chk-grid">
  <?php foreach (SystemCheck::CHECKS as $key => [$title, $icon, $desc]): ?>
    <section class="glass chk" data-key="<?= $key ?>">
      <div class="hd"><span class="ic"><?= Icon::i($icon) ?></span><span><b><?= Html::encode($title) ?></b><small><?= Html::encode($desc) ?></small></span>
        <span class="tag" data-tag>รอ…</span></div>
      <div class="dt" data-detail></div>
      <ul data-items></ul>
      <div class="ft"><span data-ms></span><button class="btn-sq ghost mini" data-run><?= Icon::i('rotate-right') ?> ทดสอบ</button></div>
    </section>
  <?php endforeach ?>

  <section class="glass chk">
    <div class="hd"><span class="ic"><?= Icon::i('barcode') ?></span><span><b>เครื่องอ่านบาร์โค้ด</b><small>ทดสอบที่เครื่องนี้: คลิกช่องแล้วสแกนบาร์โค้ด VN/HN บนใบสั่งยา</small></span></div>
    <input class="form-control" id="scan" placeholder="คลิกแล้วสแกน…" autocomplete="off">
    <div class="scan-out" id="scan-out"></div>
  </section>

  <section class="glass chk">
    <div class="hd"><span class="ic"><?= Icon::i('print') ?></span><span><b>เครื่องพิมพ์ใบนำทาง</b><small>พิมพ์หน้าทดสอบขนาดกระดาษความร้อน 80 มม.</small></span></div>
    <div class="dt">ตรวจว่าตัวอักษรไทยคม ไม่ตกขอบ และ QR สแกนได้ ก่อนใช้กับใบนำทางจริง</div>
    <div class="ft"><span></span><button class="btn-sq ghost mini" id="print-test"><?= Icon::i('print') ?> พิมพ์หน้าทดสอบ</button></div>
  </section>
</div>

<?php
$checkUrl = Url::to(['check']);
$hisTestUrl = Url::to(['his-test']);
$js = <<<JS
(function(){
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
  const TAG = {ok:['on','ผ่าน'], warn:['warn','ควรตรวจ'], fail:['off','ไม่ผ่าน'], off:['','ปิดอยู่']};
  const ICON = {ok:'circle-check', warn:'triangle-exclamation', fail:'circle-xmark', off:'circle-minus', info:'circle-info'};
  const results = {};

  function summary(){
    const keys = [...document.querySelectorAll('[data-key]')].map(e => e.dataset.key);
    const done = keys.filter(k => results[k]);
    const n = s => done.filter(k => results[k] === s).length;
    document.getElementById('summary').innerHTML = done.length < keys.length
      ? '<span class="muted"><i class="fa-solid fa-spinner fa-spin"></i> กำลังทดสอบ ' + done.length + '/' + keys.length + '…</span>'
      : '<span class="tag on">ผ่าน ' + n('ok') + '</span><span class="tag warn">ควรตรวจ ' + n('warn') + '</span><span class="tag off">ไม่ผ่าน ' + n('fail') + '</span><span class="tag">ปิดอยู่ ' + n('off') + '</span>'
        + '<span class="muted" style="font-size:13px">ทดสอบเมื่อ ' + new Date().toLocaleTimeString('th-TH') + '</span>';
  }

  async function run(card){
    const key = card.dataset.key, tag = card.querySelector('[data-tag]');
    delete results[key]; summary();
    tag.className = 'tag'; tag.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> ทดสอบ';
    card.querySelector('[data-run]').disabled = true;
    let r;
    try { r = await SQ.post('{$checkUrl}&key=' + encodeURIComponent(key)); }
    catch (e) { r = {status:'fail', detail:e.message, items:[], ms:0}; }
    const [cls, label] = TAG[r.status] || ['', r.status];
    tag.className = 'tag ' + cls; tag.textContent = label;
    card.querySelector('[data-detail]').textContent = r.detail || '';
    card.querySelector('[data-items]').innerHTML = (r.items || []).map(i => '<li><i class="fa-solid fa-' + (ICON[i.status] || 'circle') + ' s-' + i.status + '"></i><span><b>'
      + esc(i.label) + '</b> · ' + esc(i.detail) + '</span></li>').join('');
    card.querySelector('[data-ms]').textContent = r.ms + ' ms';
    card.querySelector('[data-run]').disabled = false;
    results[key] = r.status; summary();
  }
  const runAll = () => document.querySelectorAll('[data-key]').forEach(run);
  document.querySelectorAll('[data-run]').forEach(b => b.addEventListener('click', () => run(b.closest('[data-key]'))));
  document.getElementById('run-all').addEventListener('click', runAll);
  runAll();

  // เครื่องอ่านบาร์โค้ด: สแกนเนอร์พิมพ์เร็วมาก (< 35 ms/ตัว) แล้วจบด้วย Enter
  const scan = document.getElementById('scan'), out = document.getElementById('scan-out');
  let times = [];
  scan.addEventListener('keydown', async e => {
    if (e.key !== 'Enter') { times.push(performance.now()); return; }
    e.preventDefault();
    const v = scan.value.trim(), n = times.length;
    const avg = n > 1 ? (times[n-1] - times[0]) / (n - 1) : 0;
    times = []; scan.value = '';
    if (!v) return;
    const kind = n > 3 && avg < 35 ? '<span class="tag on">สแกนเนอร์</span>' : '<span class="tag warn">น่าจะพิมพ์มือ</span>';
    const fmt = /^\d{12}$/.test(v) ? 'รูปแบบ VN' : (/^\d{1,10}$/.test(v) ? 'รูปแบบ HN' : 'ไม่ใช่ตัวเลข VN/HN — ตรวจภาษาแป้นพิมพ์ (ต้องเป็น EN) หรือ prefix/suffix ของเครื่องสแกน');
    out.innerHTML = kind + ' <b>' + esc(v) + '</b> · ' + v.length + ' ตัว · ' + Math.round(avg) + ' ms/ตัว · ' + fmt + '<div class="muted" data-his><i class="fa-solid fa-spinner fa-spin"></i> ค้นใน HIS…</div>';
    try {
      const r = await SQ.post('{$hisTestUrl}', {lookup: v});
      const s = r.steps[r.steps.length - 1];
      out.querySelector('[data-his]').innerHTML = '<i class="fa-solid fa-' + (ICON[s.status] || 'circle') + ' s-' + s.status + '"></i> ' + esc(s.step) + ': ' + esc(s.detail);
    } catch (err) { out.querySelector('[data-his]').textContent = err.message; }
  });

  document.getElementById('print-test').addEventListener('click', () => {
    const w = window.open('', '_blank', 'width=420,height=640');
    if (!w) { SQ.toast('เบราว์เซอร์บล็อกหน้าต่างใหม่', 'err'); return; }
    const now = new Date().toLocaleString('th-TH');
    w.document.write('<!doctype html><meta charset="utf-8"><title>ทดสอบเครื่องพิมพ์</title><style>@page{size:80mm auto;margin:3mm}body{font-family:Sarabun,Tahoma,sans-serif;width:74mm;margin:0 auto}'
      + 'h1{font-size:20px;text-align:center;margin:4px 0}.big{font-size:44px;font-weight:700;text-align:center;letter-spacing:2px}.box{border:2px solid #000;border-radius:6px;padding:6px;margin:6px 0}'
      + '.ruler{display:flex;justify-content:space-between;border-top:1px dashed #000;font-size:10px}.qr{width:30mm;height:30mm;margin:6px auto;background:repeating-conic-gradient(#000 0 25%,#fff 0 50%) 0 0/6mm 6mm}</style>'
      + '<h1>ทดสอบเครื่องพิมพ์ SmartQueue</h1><div class="big">A001</div><div class="box">ภาษาไทย: กขฃคฅฆง ก่ ก้ ก๊ ก๋ ปู่ ป้า ฎีกา ฤดู<br>English 0123456789</div>'
      + '<div class="qr"></div><div class="ruler"><span>|0</span><span>20</span><span>40</span><span>60</span><span>74มม.|</span></div><p style="font-size:11px;text-align:center">' + now + '</p>'
      + '<script>onload=()=>{print()}<\/script>');
    w.document.close();
  });
})();
JS;
$this->registerJs($js);
