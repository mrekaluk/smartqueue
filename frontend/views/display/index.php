<?php

/** @var yii\web\View $this */
/** @var common\models\ServicePoint $point */

use common\assets\LiquidAsset;
use common\assets\RealtimeAsset;
use common\services\Realtime;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'จอแสดงคิว · ' . $point->name;
$this->params['bodyClass'] = 'tv';
$logo = $this->assetManager->getPublishedUrl((new LiquidAsset())->sourcePath) . '/img/moph-logo.png';
$dataUrl = Url::to(array_filter(['display/data', 'p' => $point->code, 'device' => $device]));
$poll = (int)(Yii::$app->params['queue.pollSeconds'] ?? 3);
$rt = RealtimeAsset::client($this, [Realtime::pointChannel($point->code)], Url::to(['display/rt-token', 'p' => $point->code]));
$tv = yii\helpers\Json::htmlEncode([
    'audio' => Yii::getAlias('@web/audio/th'),
    'status' => Url::to(['display/status']),
    'device' => $device,
    'test' => (bool)Yii::$app->request->get('test'),
    'sampleNo' => $point->prefix . '001',
    'sampleRoom' => $point->rooms[0]->name ?? '',
]);
?>
<style>
/* 1920×1080 canvas scaled to fit any TV */
body.tv{overflow:hidden;height:100vh}
.stage{width:1920px;height:1080px;position:absolute;left:50%;top:50%;transform-origin:center;padding:36px 48px 0;display:grid;grid-template-rows:auto 1fr auto;gap:26px}
.tv-head{display:flex;align-items:center;gap:22px}
.tv-head img{width:86px;height:86px}
.tv-head h1{font-size:54px;font-weight:700;line-height:1.05}
.tv-head .en{font-size:24px;color:var(--ink2)}
.tv-head .hosp{font-size:22px;color:var(--green);font-family:'Prompt';font-weight:600}
.clock{margin-left:auto;text-align:right}
.clock b{font-family:'Prompt';font-size:72px;font-weight:600;display:block;line-height:1}
.clock span{font-size:22px;color:var(--ink2)}
.tv-main{display:grid;grid-template-columns:1.25fr 1fr;gap:28px;min-height:0}
.rooms{display:flex;flex-direction:column;gap:18px;min-height:0}
.room{display:grid;grid-template-columns:1fr auto;align-items:center;padding:20px 34px;flex:1;max-height:200px;border-left:14px solid var(--c)}
.room .rn{font-family:'Prompt';font-size:38px;font-weight:600}
.room .nm{font-size:28px;color:var(--ink2);margin-top:4px}
.room .qno{font-size:120px}
.room.empty .qno{color:#cbd5e1;font-size:90px}
.room.closed{opacity:.5}
.room.hot{background:linear-gradient(120deg,rgba(209,250,229,.95),rgba(255,255,255,.75));animation:flash 1s ease-in-out 6}
.room .hot-lbl{display:none;color:var(--green)}
.room.hot .hot-lbl{display:inline}
.side{display:grid;grid-template-rows:1fr auto auto;gap:22px;min-height:0}
.panel{padding:24px 30px}
.panel h3{font-size:30px;font-weight:600;margin-bottom:16px;display:flex;align-items:center;gap:10px}
.panel h3 .count{margin-left:auto}
.wait-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}
.wait-grid div{font-family:'Prompt';font-weight:600;font-size:46px;text-align:center;padding:10px 0;border-radius:18px;background:var(--glass-strong);border:1px solid var(--stroke)}
.wait-grid div.pri{color:var(--pink)}
.skip-row{display:flex;gap:14px;flex-wrap:wrap}
.skip-row span{font-family:'Prompt';font-weight:600;font-size:36px;color:var(--amber);padding:4px 18px;border-radius:14px;background:#fff7ed;border:1px solid #fed7aa}
.qr{display:flex;align-items:center;gap:22px}
.qr .ic{font-size:64px}
.qr b{font-family:'Prompt';font-size:30px;display:block}
.qr span{font-size:24px;color:var(--ink2)}
.qr .avg{margin-left:auto;text-align:right}
.qr .avg b{font-size:44px;color:var(--teal)}
.ticker{height:76px;margin:0 -48px;background:linear-gradient(90deg,var(--green),var(--teal));color:#fff;display:flex;align-items:center;overflow:hidden;font-size:30px;font-family:'Prompt'}
.ticker .lbl{flex:none;padding:0 28px;height:100%;display:flex;align-items:center;background:rgba(0,0,0,.15);font-weight:600}
.ticker .track{white-space:nowrap;animation:marquee 40s linear infinite;padding-left:100%}
@keyframes marquee{to{transform:translateX(-100%)}}
.callout{position:fixed;inset:0;display:none;align-items:center;justify-content:center;z-index:40;background:rgba(15,42,61,.25);backdrop-filter:blur(6px)}
.callout.show{display:flex}
.callout .card{padding:50px 90px;text-align:center;animation:pop .35s ease-out}
.callout .lbl{font-family:'Prompt';font-size:44px;color:var(--ink2)}
.callout .qno{font-size:260px;color:var(--green)}
.callout .to{font-family:'Prompt';font-size:64px;font-weight:600}
.unlock{position:fixed;inset:0;z-index:60;display:flex;align-items:center;justify-content:center;background:rgba(236,253,248,.7);backdrop-filter:blur(8px);cursor:pointer}
.unlock .card{padding:40px 60px;text-align:center;font-family:'Prompt';font-size:32px}
</style>

<div class="unlock" id="unlock"><div class="glass card"><i class="fa-solid fa-volume-high" aria-hidden="true"></i> แตะ / กด OK ที่รีโมท 1 ครั้ง<br><span class="muted" style="font-size:22px">เพื่อเปิดเสียงเรียกคิว</span></div></div>

<div class="stage" id="stage">
  <header class="tv-head">
    <img src="<?= $logo ?>" alt="กระทรวงสาธารณสุข">
    <div>
      <div class="hosp"><?= Html::encode(Yii::$app->params['hospitalName']) ?></div>
      <h1><?= Html::encode($point->name) ?></h1>
      <div class="en"><?= Html::encode($point->name_en) ?></div>
    </div>
    <div class="clock"><b id="clock">--:--</b><span id="date"></span></div>
  </header>

  <main class="tv-main">
    <section class="rooms" id="rooms"></section>
    <section class="side">
      <div class="glass panel">
        <h3><i class="fa-solid fa-hourglass-half" aria-hidden="true"></i> คิวถัดไป <span class="pill count" id="wcount">0 คิว</span></h3>
        <div class="wait-grid" id="waiting"></div>
      </div>
      <div class="glass panel" id="skipPanel">
        <h3><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> เรียกแล้วไม่มา <span class="muted" style="font-size:20px;font-weight:400">กรุณาติดต่อเจ้าหน้าที่</span></h3>
        <div class="skip-row" id="skipped"></div>
      </div>
      <div class="glass panel qr">
        <div class="ic"><i class="fa-solid fa-mobile-screen-button" aria-hidden="true"></i></div>
        <div><b>สแกน QR บนใบนำทาง</b><span>ติดตามคิวบนมือถือ ไม่ต้องรอหน้าห้อง</span></div>
        <div class="avg"><span>รอเฉลี่ย</span><b id="avg">–</b></div>
      </div>
    </section>
  </main>

  <footer class="ticker"><div class="lbl"><i class="fa-solid fa-bullhorn" aria-hidden="true"></i> ประกาศ</div><div class="track" id="ticker"></div></footer>
</div>

<div class="callout" id="callout"><div class="glass glass-strong card">
  <div class="lbl">ขอเชิญหมายเลข</div><div class="qno" id="coNo"></div><div class="to" id="coTo"></div>
</div></div>

<?php
$js = <<<JS
(function(){
  const stage = document.getElementById('stage');
  function fit(){ const s = Math.min(innerWidth/1920, innerHeight/1080); stage.style.transform = 'translate(-50%,-50%) scale('+s+')'; }
  addEventListener('resize', fit); fit();

  const days = ['อาทิตย์','จันทร์','อังคาร','พุธ','พฤหัสบดี','ศุกร์','เสาร์'];
  const months = ['ม.ค.','ก.พ.','มี.ค.','เม.ย.','พ.ค.','มิ.ย.','ก.ค.','ส.ค.','ก.ย.','ต.ค.','พ.ย.','ธ.ค.'];
  function clock(){ const d = new Date();
    document.getElementById('clock').textContent = d.toLocaleTimeString('th-TH',{hour:'2-digit',minute:'2-digit'});
    document.getElementById('date').textContent = 'วัน'+days[d.getDay()]+' '+d.getDate()+' '+months[d.getMonth()]+' '+(d.getFullYear()+543); }
  setInterval(clock, 10000); clock();

  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
  let lastCallId = null, unlocked = false, queue = [], speaking = false;

  const TV = {$tv};
  let voiceMode = null, wake = null;
  /** รายงานโหมดเสียงของจอนี้ไปหน้าตั้งค่า "จอทีวี" (ตรวจ Android TV จริงจากระยะไกลได้) */
  function report(){
    if (!TV.device) return;
    const m = SQ.voiceMode(TV.sampleRoom);
    if (m === voiceMode) return;
    // จำว่ารายงานแล้วเมื่อส่งสำเร็จเท่านั้น (ทีวีเปิดตอน Wi-Fi ยังไม่พร้อม → ส่งใหม่รอบถัดไป)
    SQ.post(TV.status, { device: TV.device, voice: m, thai: SQ.hasThaiVoice() ? 1 : 0, ua: navigator.userAgent.slice(0, 180),
      screen: screen.width + 'x' + screen.height }).then(() => { voiceMode = m; }).catch(() => {});
  }
  async function keepAwake(){ try { if ('wakeLock' in navigator && document.visibilityState === 'visible') wake = await navigator.wakeLock.request('screen'); } catch (e) {} }
  document.addEventListener('visibilitychange', keepAwake);
  if (window.speechSynthesis) speechSynthesis.addEventListener?.('voiceschanged', () => unlocked && report());
  SQ.loadVoice(TV.audio);
  setInterval(() => SQ.loadVoice(TV.audio).then(() => unlocked && report()), 15 * 60 * 1000);   // ชื่อห้องเปลี่ยน → ไฟล์เสียงใหม่

  const unlock = document.getElementById('unlock');
  async function doUnlock(){
    if (!unlock.isConnected) return;
    SQ.unlockAudio(); unlocked = true; unlock.remove();
    window.speechSynthesis?.getVoices();
    keepAwake();
    await SQ.loadVoice(TV.audio);   // preload ไฟล์เสียงหลังเปิด AudioContext
    report(); setTimeout(report, 3000);
    if (TV.test) { await SQ.testVoice(); queue.push({ queue_no: TV.sampleNo, room: TV.sampleRoom, test: true }); playQueue(); }
  }
  unlock.addEventListener('click', doUnlock);
  addEventListener('keydown', () => doUnlock());

  async function playQueue(){
    if (speaking || !queue.length) return; speaking = true;
    const c = queue.shift();
    const co = document.getElementById('callout');
    document.getElementById('coNo').textContent = c.queue_no;
    document.getElementById('coTo').textContent = 'ที่ ' + c.room;
    co.classList.add('show');
    if (unlocked) { await SQ.announce(c.queue_no, c.room); report(); }
    setTimeout(() => { co.classList.remove('show'); speaking = false; playQueue(); }, 7000);
  }

  function render(d){
    document.getElementById('rooms').innerHTML = d.rooms.map(r =>
      '<div class="glass room c-'+esc(r.color||'sky')+(r.queue_no?'':' empty')+(r.is_open?'':' closed')+(d.lastCall && r.queue_no===d.lastCall.queue_no && r.name===d.lastCall.room ? ' hot':'')+'">'+
        '<div><div class="rn"><span class="hot-lbl"><i class="fa-solid fa-bell" aria-hidden="true"></i> เชิญที่ </span>'+esc(r.name)+'</div><div class="nm">'+(r.is_open ? esc(r.name_masked||'ว่าง') : 'ปิดให้บริการ')+'</div></div>'+
        '<div class="qno">'+esc(r.queue_no||'—')+'</div></div>').join('');
    document.getElementById('waiting').innerHTML = d.waiting.length
      ? d.waiting.map(w => '<div class="'+(w.priority>0?'pri':'')+'">'+esc(w.queue_no)+'</div>').join('')
      : '<span class="muted" style="font-size:26px;grid-column:1/-1">ไม่มีคิวรอ</span>';
    document.getElementById('wcount').textContent = d.waitingCount + ' คิว';
    document.getElementById('skipped').innerHTML = d.skipped.map(q => '<span>'+esc(q)+'</span>').join('') || '<span class="muted" style="background:none;border:0;color:var(--muted);font-size:24px">–</span>';
    document.getElementById('avg').textContent = d.avgWaitMinutes != null ? d.avgWaitMinutes + ' นาที' : '–';
    const t = document.getElementById('ticker'); const msg = d.announcements.join('     •     ');
    if (t.textContent !== msg) t.textContent = msg;

    if (d.lastCall && d.lastCall.id !== lastCallId) {
      if (lastCallId !== null) { queue.push(d.lastCall); playQueue(); }
      lastCallId = d.lastCall.id;
    } else if (!d.lastCall && lastCallId === null) { lastCallId = 0; }
  }

  SQ.poll('{$dataUrl}', render, {$poll}, {$rt});
  // reload ทุก 6 ชั่วโมง ป้องกัน memory leak บน WebView ของทีวี
  setTimeout(() => location.reload(), 6 * 3600 * 1000);
})();
JS;
$this->registerJs($js);
?>
