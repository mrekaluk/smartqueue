<?php

/** @var yii\web\View $this */
/** @var common\models\ServiceRoom $room */
/** @var common\models\ServiceRoom[] $transferTargets */

use common\assets\RealtimeAsset;
use common\services\Realtime;
use yii\helpers\Html;
use yii\helpers\Json;
use yii\helpers\Url;

$point = $room->servicePoint;
$this->title = $room->name . ' · ' . $point->name;
$urls = Json::htmlEncode([
    'state' => Url::to(['state', 'id' => $room->id]),
    'checkin' => Url::to(['checkin', 'id' => $room->id]),
    'op' => Url::to(['op', 'id' => $room->id]),
    'toggle' => Url::to(['toggle', 'id' => $room->id]),
]);
$targets = [];
foreach ($transferTargets as $t) {
    $targets[$t->servicePoint->name][$t->id] = $t->name;
}
$poll = (int)(Yii::$app->params['queue.pollSeconds'] ?? 3);
$rt = RealtimeAsset::client($this, [Realtime::pointChannel($point->code)], Url::to(['rt-token', 'id' => $room->id]));
$finishOptional = in_array($room->room_type, ['exam', 'vaccine'], true);
?>
<style>
.top{display:flex;gap:16px;align-items:center;flex-wrap:wrap;margin-bottom:18px}
.top h1{font-size:28px}
.scan{flex:1;min-width:280px;display:flex;align-items:center;gap:12px;padding:10px 12px 10px 18px}
.scan input{flex:1;border:0;background:transparent;font-size:20px;font-family:'Prompt';outline:none;color:var(--ink)}
.grid2{display:grid;grid-template-columns:1.15fr 1fr;gap:20px}
@media (max-width:1200px){.grid2{grid-template-columns:1fr}}
.cur{padding:26px 28px}
.cur .lbl{font-family:'Prompt';color:var(--ink2)}
.cur .qno{font-size:110px;margin:4px 0}
.cur .nm{font-family:'Prompt';font-size:26px;font-weight:600}
.cur .meta{color:var(--ink2);font-size:16px;line-height:1.7}
.cur.empty .qno{color:#cbd5e1}
.cur.called{animation:flash 1s 3}
.actions{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-top:20px}
.actions .wide{grid-column:span 3}
.list{padding:20px 22px}
.list h3{font-size:19px;display:flex;align-items:center;gap:8px;margin-bottom:10px}
table.q{width:100%;border-collapse:collapse;font-size:16px}
table.q th{font-family:'Prompt';font-weight:600;text-align:left;color:var(--ink2);padding:8px;border-bottom:1px solid rgba(15,42,61,.1)}
table.q td{padding:8px;border-bottom:1px solid rgba(15,42,61,.06);vertical-align:middle}
table.q td.no{font-family:'Prompt';font-weight:700;font-size:20px;color:var(--sky)}
table.q tr.pri td.no{color:var(--pink)}
.tag{font-size:12px;padding:2px 8px;border-radius:999px;background:#fce7f3;color:var(--pink);font-family:'Prompt'}
.tag.room{background:#e0f2fe;color:var(--sky)}
.mini{padding:4px 10px;font-size:13px;border-radius:10px}
.stat{display:flex;gap:10px;flex-wrap:wrap}
dialog{border:0;padding:0;background:transparent}
dialog::backdrop{background:rgba(15,42,61,.3);backdrop-filter:blur(4px)}
dialog .glass{padding:24px;width:min(420px,90vw)}
dialog select,dialog input{width:100%;font-size:17px;padding:10px;border-radius:12px;border:1px solid #cbd5e1;margin:10px 0 16px;font-family:'Sarabun'}
</style>

<div class="top">
  <div>
    <h1><?= Html::encode($room->name) ?></h1>
    <div class="ink2"><?= Html::encode($point->name) ?> · <a href="<?= Url::to(['index', 'change' => 1]) ?>">เปลี่ยนห้อง</a></div>
  </div>
  <form class="glass scan" id="scanForm" autocomplete="off">
    <span style="font-size:24px"><i class="fa-solid fa-barcode" aria-hidden="true"></i></span>
    <input id="scan" name="input" placeholder="สแกน Barcode/QR ใบนำทาง หรือพิมพ์ VN / HN แล้วกด Enter" autofocus>
    <button class="btn-sq c-teal" type="submit">เข้าคิว</button>
  </form>
  <div class="stat">
    <button class="pill" id="toggle" style="cursor:pointer">…</button>
    <span class="pill" id="avg"><i class="fa-solid fa-stopwatch" aria-hidden="true"></i> –</span>
    <span class="pill" id="done"><i class="fa-solid fa-circle-check" aria-hidden="true"></i> 0 ราย</span>
  </div>
</div>

<div class="grid2">
  <section>
    <div class="glass cur empty" id="cur">
      <div class="lbl" id="curLbl">ยังไม่มีคิวในห้อง</div>
      <div class="qno" id="curNo">—</div>
      <div class="nm" id="curName">กด "เรียกถัดไป" (F1) เพื่อเรียกคิว</div>
      <div class="meta" id="curMeta"></div>
      <div class="actions">
        <button class="btn-sq c-sky wide" data-op="next" style="padding:18px;font-size:20px"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i> เรียกถัดไป <kbd>F1</kbd></button>
        <button class="btn-sq c-violet" data-op="recall" data-cur><i class="fa-solid fa-repeat" aria-hidden="true"></i> เรียกซ้ำ <kbd>F2</kbd></button>
        <button class="btn-sq c-amber" data-op="skip" data-cur><i class="fa-solid fa-forward-step" aria-hidden="true"></i> ข้าม <kbd>F3</kbd></button>
        <button class="btn-sq ghost" data-op="transfer" data-cur><i class="fa-solid fa-shuffle" aria-hidden="true"></i> ส่งต่อ <kbd>F4</kbd></button>
        <button class="btn-sq ghost" data-op="serve" data-cur><i class="fa-solid fa-door-open" aria-hidden="true"></i> รับเข้าห้อง</button>
        <button class="btn-sq ghost" data-op="hold" data-cur><i class="fa-solid fa-pause" aria-hidden="true"></i> พัก / Lab</button>
        <button class="btn-sq c-green" data-op="finish" data-cur><i class="fa-solid fa-circle-check" aria-hidden="true"></i> เสร็จสิ้น <kbd>F5</kbd></button>
        <?php if ($finishOptional): ?>
        <button class="btn-sq ghost wide" data-op="finish" data-skip-optional="1" data-cur><i class="fa-solid fa-circle-check" aria-hidden="true"></i> เสร็จสิ้น · ไม่มีค่าใช้จ่าย (ไม่ต้องไปการเงิน)</button>
        <?php endif ?>
      </div>
    </div>
    <div class="glass list" style="margin-top:20px">
      <h3><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> ข้าม / พัก <span class="pill" id="parkedCount">0</span></h3>
      <table class="q"><tbody id="parked"></tbody></table>
    </div>
  </section>
  <section class="glass list">
    <h3><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i> คิวรอ <span class="pill" id="waitCount">0</span> <span class="muted" style="margin-left:auto;font-size:13px;font-weight:400"><i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i> อัปเดตอัตโนมัติ</span></h3>
    <table class="q">
      <thead><tr><th>คิว</th><th>ชื่อ</th><th>รอ</th><th>หมายเหตุ</th><th></th></tr></thead>
      <tbody id="waiting"></tbody>
    </table>
  </section>
</div>

<dialog id="dlgTransfer"><form method="dialog" class="glass">
  <h3 style="font-size:20px"><i class="fa-solid fa-shuffle" aria-hidden="true"></i> ส่งต่อคิว <span id="trNo"></span></h3>
  <?= Html::dropDownList('to', null, $targets, ['id' => 'trTo']) ?>
  <div style="display:flex;gap:10px;justify-content:flex-end">
    <button class="btn-sq ghost" value="cancel">ยกเลิก</button>
    <button class="btn-sq c-sky" value="ok">ส่งต่อ</button>
  </div>
</form></dialog>
<dialog id="dlgHold"><form method="dialog" class="glass">
  <h3 style="font-size:20px"><i class="fa-solid fa-pause" aria-hidden="true"></i> พักคิว <span id="hoNo"></span></h3>
  <input id="hoNote" placeholder="เหตุผล เช่น ส่ง Lab CBC, X-ray">
  <div style="display:flex;gap:10px;justify-content:flex-end">
    <button class="btn-sq ghost" value="cancel">ยกเลิก</button>
    <button class="btn-sq c-amber" value="ok">พักคิว</button>
  </div>
</form></dialog>

<?php
$js = <<<JS
(function(){
  const U = {$urls};
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
  let S = null, busy = false;

  async function op(name, extra){
    if (busy) return; busy = true;
    try {
      const r = await SQ.post(U.op, Object.assign({op: name, ticket_id: S && S.current ? S.current.id : ''}, extra || {}));
      SQ.toast(r.message, 'ok'); poller.refresh();
    } catch (e) { SQ.toast(e.message, 'err'); }
    finally { busy = false; }
  }

  document.querySelectorAll('[data-op]').forEach(b => b.addEventListener('click', () => {
    const o = b.dataset.op;
    if (o === 'transfer') return openTransfer();
    if (o === 'hold') return openHold();
    op(o, b.dataset.skipOptional ? {skip_optional: 1} : {});
  }));

  function openTransfer(){ if (!S.current) return; document.getElementById('trNo').textContent = S.current.queue_no; const d = document.getElementById('dlgTransfer'); d.showModal();
    d.onclose = () => { if (d.returnValue === 'ok') op('transfer', {to_room_id: document.getElementById('trTo').value}); }; }
  function openHold(){ if (!S.current) return; document.getElementById('hoNo').textContent = S.current.queue_no; const d = document.getElementById('dlgHold'); d.showModal();
    d.onclose = () => { if (d.returnValue === 'ok') op('hold', {note: document.getElementById('hoNote').value}); }; }

  // ปุ่มในตาราง (เรียกคิวที่ระบุ / กลับเข้าคิว / ยกเลิก)
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-row-op]'); if (!b) return;
    if (b.dataset.rowOp === 'cancel' && !confirm('ยกเลิกคิว ' + b.dataset.no + ' ?')) return;
    op(b.dataset.rowOp, {ticket_id: b.dataset.id});
  });

  // คีย์ลัด F1–F5
  addEventListener('keydown', e => {
    const map = {F1: 'next', F2: 'recall', F3: 'skip', F4: 'transfer', F5: 'finish'};
    if (!map[e.key] || document.querySelector('dialog[open]')) return;
    e.preventDefault();
    const btn = document.querySelector('[data-op="'+map[e.key]+'"]:not([data-skip-optional])');
    if (btn && !btn.disabled) btn.click();
  });

  // สแกนเข้าคิว
  const scan = document.getElementById('scan');
  document.getElementById('scanForm').addEventListener('submit', async e => {
    e.preventDefault(); const v = scan.value.trim(); if (!v) return;
    try { const r = await SQ.post(U.checkin, {input: v}); SQ.toast(r.message, 'ok'); poller.refresh(); }
    catch (err) { SQ.toast(err.message, 'err'); }
    scan.value = ''; scan.focus();
  });

  document.getElementById('toggle').addEventListener('click', async () => {
    try { const r = await SQ.post(U.toggle); SQ.toast(r.message, 'ok'); poller.refresh(); } catch (e) { SQ.toast(e.message, 'err'); }
  });

  function render(d){
    S = d;
    const c = d.current, cur = document.getElementById('cur');
    cur.classList.toggle('empty', !c);
    cur.classList.toggle('called', !!c && c.call_count > 0 && !c.served);
    document.getElementById('curLbl').textContent = c ? (c.room ? 'กำลังให้บริการ · ' + c.room : 'กำลังให้บริการ') : 'ยังไม่มีคิวในห้อง';
    document.getElementById('curNo').textContent = c ? c.queue_no : '—';
    document.getElementById('curName').textContent = c ? c.name : 'กด "เรียกถัดไป" (F1) เพื่อเรียกคิว';
    document.getElementById('curMeta').innerHTML = c
      ? 'HN ' + esc(c.hn) + ' · VN ' + esc(c.vn) + '<br>อายุ ' + esc(c.age) + ' · เรียกแล้ว ' + c.call_count + '/' + d.maxCalls + ' ครั้ง · ' + esc((c.called_at||'').slice(11,16))
      : '';
    document.querySelectorAll('[data-cur]').forEach(b => b.disabled = !c);
    document.querySelector('[data-op="recall"]').disabled = !c || c.call_count >= d.maxCalls;
    document.querySelector('[data-op="next"]').disabled = !!c || !d.room.is_open;

    document.getElementById('waitCount').textContent = d.waiting.length;
    document.getElementById('waiting').innerHTML = d.waiting.length ? d.waiting.map(w =>
      '<tr class="'+(w.priority>0?'pri':'')+'"><td class="no">'+esc(w.queue_no)+'</td><td>'+esc(w.name)+'<div class="muted" style="font-size:13px">HN '+esc(w.hn)+'</div></td>'+
      '<td>'+w.wait_minutes+"'</td><td>"+(w.priority>0?'<span class="tag">ด่วน / &lt;1 ปี</span> ':'')+(w.room?'<span class="tag room">'+esc(w.room)+'</span>':'')+'</td>'+
      '<td><button class="btn-sq ghost mini" data-row-op="call" data-id="'+w.id+'" '+(c?'disabled':'')+'>เรียก</button></td></tr>').join('')
      : '<tr><td colspan="5" class="muted" style="text-align:center;padding:30px">ไม่มีคิวรอ <i class="fa-solid fa-face-smile" aria-hidden="true"></i></td></tr>';

    document.getElementById('parkedCount').textContent = d.parked.length;
    document.getElementById('parked').innerHTML = d.parked.length ? d.parked.map(p =>
      '<tr><td class="no" style="color:var(--amber)">'+esc(p.queue_no)+'</td><td>'+esc(p.name)+'<div class="muted" style="font-size:13px">'+esc(p.status_label)+(p.note?' · '+esc(p.note):'')+'</div></td>'+
      '<td style="text-align:right;white-space:nowrap"><button class="btn-sq c-teal mini" data-row-op="requeue" data-id="'+p.id+'">กลับเข้าคิว</button> '+
      '<button class="btn-sq ghost mini" data-row-op="cancel" data-id="'+p.id+'" data-no="'+esc(p.queue_no)+'">ยกเลิก</button></td></tr>').join('')
      : '<tr><td class="muted" style="padding:12px">–</td></tr>';

    const t = document.getElementById('toggle');
    t.innerHTML = d.room.is_open ? '<i style="color:#10b981" class="fa-solid fa-circle" aria-hidden="true"></i> เปิดให้บริการ' : '<i style="color:#ef4444" class="fa-solid fa-circle" aria-hidden="true"></i> ปิดอยู่ (กดเพื่อเปิด)';
    document.getElementById('avg').innerHTML = '<i class="fa-solid fa-stopwatch" aria-hidden="true"></i> เฉลี่ย ' + d.stats.avgServiceMinutes + ' นาที/ราย';
    document.getElementById('done').innerHTML = '<i class="fa-solid fa-circle-check" aria-hidden="true"></i> วันนี้ ' + d.stats.done + ' ราย';
  }

  const poller = SQ.poll(U.state, render, {$poll}, {$rt});
})();
JS;
$this->registerJs($js);
?>
