<?php

/** @var yii\web\View $this */
/** @var string $token */

use common\assets\LiquidAsset;
use common\assets\RealtimeAsset;
use common\services\notify\LineClient;
use frontend\controllers\QController;
use yii\helpers\Json;
use yii\helpers\Html;
use yii\helpers\Url;

$this->title = 'คิวของฉัน · SmartQueue';
$this->params['bodyClass'] = 'pwa';
$logo = $this->assetManager->getPublishedUrl((new LiquidAsset())->sourcePath) . '/img/moph-logo.png';
$statusUrl = Url::to(['q/status', 't' => $token]);
$base = Yii::getAlias('@web');
$this->registerLinkTag(['rel' => 'manifest', 'href' => Url::to(['q/manifest', 't' => $token])]);
$this->registerLinkTag(['rel' => 'apple-touch-icon', 'href' => $logo]);
$poll = (int)(Yii::$app->params['queue.pollSeconds'] ?? 3);
$line = Yii::$container->get(LineClient::class);
$N = Json::htmlEncode([
    'vapid' => (string)(Yii::$app->params['push.vapidPublicKey'] ?? ''),
    'line' => $line !== null && $line->basicId !== '',
    'subscribe' => Url::to(['q/push-subscribe', 't' => $token]),
    'unsubscribe' => Url::to(['q/push-unsubscribe', 't' => $token]),
    'lineLink' => Url::to(['q/line-link', 't' => $token]),
]);
// jitter 1.5 วินาที: มือถือหลายร้อยเครื่องไม่ดึงข้อมูลพร้อมกันเมื่อได้สัญญาณ
$rt = RealtimeAsset::client($this, QController::channels(), Url::to(['q/rt-token', 't' => $token]), 6 * 3600, 1500);
?>
<style>
.pwa .wrap{max-width:460px;margin:0 auto;padding:16px 16px 40px}
.pwa header{display:flex;align-items:center;justify-content:space-between;margin-bottom:14px}
.hero{padding:26px 22px;text-align:center}
.hero .pt{font-family:'Prompt';font-size:18px;color:var(--ink2)}
.hero .qno{font-size:96px;margin:6px 0 2px;color:var(--teal)}
.hero .st{font-family:'Prompt';font-size:20px;font-weight:600}
.hero .nm{font-size:15px;color:var(--muted);margin-top:4px}
.hero.called{background:linear-gradient(140deg,rgba(209,250,229,.95),rgba(255,255,255,.8));animation:flash 1s 8}
.hero.called .qno{color:var(--green)}
.stats{display:grid;grid-template-columns:1fr 1fr 1fr;gap:10px;margin-top:18px}
.stats div{background:var(--glass-strong);border:1px solid var(--stroke);border-radius:16px;padding:10px 4px}
.stats b{display:block;font-family:'Prompt';font-size:26px}
.stats span{font-size:13px;color:var(--ink2)}
.card{padding:18px 20px;margin-top:14px}
.card h3{font-size:17px;margin-bottom:10px}
.steps{list-style:none;margin:0;padding:0}
.steps li{display:flex;align-items:center;gap:12px;padding:8px 0;font-size:16px;border-bottom:1px dashed rgba(15,42,61,.08)}
.steps li:last-child{border:0}
.steps .dot{width:28px;height:28px;border-radius:50%;display:grid;place-items:center;font-size:14px;flex:none;background:#e2e8f0;color:#64748b;font-weight:700}
.steps .done .dot{background:var(--green);color:#fff}
.steps .current .dot{background:var(--sky);color:#fff;box-shadow:0 0 0 5px rgba(2,132,199,.18)}
.steps .current{font-weight:700}
.steps time{margin-left:auto;color:var(--muted);font-size:14px}
.notify{display:grid;gap:10px;margin-top:14px}
.notify .btn-sq{width:100%;padding:14px}
.notify .btn-line{background:#06c755;color:#fff}
.notify .hint{font-size:14px;color:var(--ink2);line-height:1.6;text-align:center;margin:0}
.foot{font-size:13px;color:var(--muted);text-align:center;margin-top:20px;line-height:1.6}
</style>

<div class="wrap">
  <header>
    <div class="brand"><img src="<?= $logo ?>" alt=""><div><b>คิวของฉัน</b><span id="vn">อัปเดตสด</span></div></div>
    <span class="pill" id="live"><i class="fa-solid fa-circle" aria-hidden="true"></i> สด</span>
  </header>

  <section class="glass hero" id="hero">
    <div class="pt" id="point">กำลังโหลด…</div>
    <div class="qno" id="qno">—</div>
    <div class="st" id="status"></div>
    <div class="nm" id="name"></div>
    <div class="stats" id="stats" hidden>
      <div><b id="ahead">–</b><span>คิวก่อนหน้า</span></div>
      <div><b id="eta">–</b><span>นาทีโดยประมาณ</span></div>
      <div><b id="now">–</b><span>กำลังเรียก</span></div>
    </div>
  </section>

  <section class="glass card">
    <h3><i class="fa-solid fa-compass" aria-hidden="true"></i> เส้นทางวันนี้</h3>
    <ol class="steps" id="journey"></ol>
  </section>

  <div class="notify">
    <button class="btn-sq c-teal" id="btnNotify"><i class="fa-solid fa-bell" aria-hidden="true"></i> แจ้งเตือนบนมือถือเครื่องนี้</button>
    <button class="btn-sq btn-line" id="btnLine" hidden><i class="fa-brands fa-line" aria-hidden="true"></i> รับแจ้งเตือนทาง LINE</button>
    <p class="hint" id="notifyHint" hidden></p>
    <p class="hint" style="font-size:13px;color:var(--muted)">เมื่อเปิดแจ้งเตือน ระบบเก็บรหัสเครื่องหรือบัญชี LINE ไว้ใช้แจ้งเตือนคิวของวันนี้เท่านั้น และลบทิ้งหลังสิ้นวัน</p>
  </div>

  <p class="foot"><i class="fa-solid fa-lock" aria-hidden="true"></i> หน้านี้แสดงเฉพาะเลขคิวและขั้นตอน ไม่มีข้อมูลทางการแพทย์<br>QR ใช้ได้เฉพาะวันนี้ · <?= Html::encode(Yii::$app->params['hospitalName']) ?></p>
</div>

<?php
$js = <<<JS
(function(){
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
  const key = 'sq-notified-' + new Date().toDateString();
  let sent = {}; try { sent = JSON.parse(localStorage.getItem(key) || '{}'); } catch(e) {}
  const mark = k => { sent[k] = 1; try { localStorage.setItem(key, JSON.stringify(sent)); } catch(e) {} };

  const N = {$N};
  let swReg = null, pushOn = false;
  const btn = document.getElementById('btnNotify'), btnLine = document.getElementById('btnLine'), hint = document.getElementById('notifyHint');
  const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone;
  const canPush = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && !!N.vapid;
  const b64 = s => { const p = (s + '='.repeat((4 - s.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/'); return Uint8Array.from(atob(p), c => c.charCodeAt(0)); };
  const showHint = t => { hint.textContent = t; hint.hidden = !t; };

  function syncBtn(){
    if (pushOn) { btn.innerHTML = '<i class="fa-solid fa-circle-check" aria-hidden="true"></i> เปิดแจ้งเตือนบนเครื่องนี้แล้ว'; btn.disabled = true; return; }
    if (!canPush && !('Notification' in window)) {
      btn.textContent = 'เครื่องนี้ไม่รองรับการแจ้งเตือน · ดูคิวที่หน้านี้ได้ตลอด'; btn.disabled = true;
      if (isIOS && !standalone) showHint('iPhone/iPad: แตะปุ่มแชร์ <i class="fa-solid fa-arrow-up" aria-hidden="true"></i> → "เพิ่มไปยังหน้าจอโฮม" แล้วเปิดจากไอคอน "คิวของฉัน" เพื่อเปิดการแจ้งเตือน' + (N.line ? ' หรือใช้ LINE แทน' : ''));
      return;
    }
    if (Notification.permission === 'denied') { btn.textContent = 'การแจ้งเตือนถูกปิดในการตั้งค่าเบราว์เซอร์'; btn.disabled = true; }
  }

  async function savePush(sub){
    await SQ.post(N.subscribe, { subscription: JSON.stringify(sub) });
    pushOn = true; syncBtn();
  }

  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('{$base}/sw.js').then(async r => {
      swReg = r;
      if (!canPush || Notification.permission !== 'granted') return;
      // เครื่องนี้เคยเปิดไว้แล้ว: ผูกกับคิว (VN) ของวันนี้ใหม่ทุกครั้งที่เปิดหน้า
      const ready = await navigator.serviceWorker.ready;
      const sub = await ready.pushManager.getSubscription();
      if (sub) savePush(sub).catch(() => {});
    }).catch(() => {});
    navigator.serviceWorker.addEventListener('message', e => {
      if (e.data && e.data.type === 'sq-push') { SQ.toast(e.data.title + ' · ' + e.data.body, 'ok'); if (navigator.vibrate) navigator.vibrate([300,150,300]); }
    });
  }

  btn.addEventListener('click', async () => {
    try {
      const perm = await Notification.requestPermission();
      if (perm !== 'granted') { syncBtn(); return; }
      if (canPush) {
        const ready = await navigator.serviceWorker.ready;
        const sub = await ready.pushManager.getSubscription() || await ready.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64(N.vapid) });
        await savePush(sub);
        SQ.toast('เปิดแจ้งเตือนแล้ว ปิดหน้านี้ได้ ระบบจะแจ้งเมื่อใกล้ถึงคิว', 'ok');
      } else {
        btn.innerHTML = '<i class="fa-solid fa-circle-check" aria-hidden="true"></i> แจ้งเตือนขณะเปิดหน้านี้'; btn.disabled = true;
      }
    } catch (e) { SQ.toast(e.message || 'เปิดการแจ้งเตือนไม่สำเร็จ', 'err'); }
  });
  syncBtn();

  if (N.line) {
    btnLine.hidden = false;
    btnLine.addEventListener('click', async () => {
      try { const r = await SQ.post(N.lineLink); location.href = r.url; }
      catch (e) { SQ.toast(e.message, 'err'); }
    });
  }

  function notify(id, title, body){
    if (sent[id]) return; mark(id);
    if (navigator.vibrate) navigator.vibrate([300,150,300,150,600]);
    // มี Web Push จากเซิร์ฟเวอร์แล้ว: แสดงในหน้าเว็บอย่างเดียว ไม่เด้งซ้ำกับแจ้งเตือนจากเซิร์ฟเวอร์
    if (pushOn || !('Notification' in window) || Notification.permission !== 'granted') { SQ.toast(title + ' · ' + body, 'ok'); return; }
    const opt = { body, tag: 'sq', renotify: true, icon: document.querySelector('link[rel=apple-touch-icon]').href, vibrate: [300,150,300] };
    if (swReg && swReg.showNotification) swReg.showNotification(title, opt); else new Notification(title, opt);
  }

  function render(d){
    if (N.line && d.line_linked) { btnLine.innerHTML = '<i class="fa-solid fa-circle-check" aria-hidden="true"></i> เชื่อม LINE แล้ว · แจ้งเตือนทาง LINE'; btnLine.disabled = true; }
    if (d.vn_masked) document.getElementById('vn').textContent = 'VN ' + d.vn_masked + ' · อัปเดตสด';
    document.getElementById('name').textContent = d.name_masked || '';
    const hero = document.getElementById('hero'), t = d.ticket;
    hero.classList.toggle('called', !!t && t.status === 'CALLED');
    document.getElementById('stats').hidden = !t || t.status !== 'WAITING';
    if (t) {
      document.getElementById('point').textContent = t.point + ' · ' + t.step_label;
      document.getElementById('qno').textContent = t.queue_no;
      let st = t.status_label;
      if (t.status === 'CALLED') st = 'ถึงคิวแล้ว! เชิญที่ ' + (t.room || '');
      if (t.status === 'SERVING') st = 'กำลังรับบริการที่ ' + (t.room || '');
      if (t.status === 'SKIPPED') st = 'เรียกแล้วไม่พบ กรุณาติดต่อเจ้าหน้าที่';
      document.getElementById('status').innerHTML = (t.status === 'CALLED' ? '<i class="fa-solid fa-bell" aria-hidden="true"></i> ' : '') + esc(st);
      document.getElementById('ahead').textContent = t.ahead ?? '–';
      document.getElementById('eta').textContent = t.eta_minutes ? '~' + t.eta_minutes : '–';
      document.getElementById('now').textContent = t.now_calling || '–';

      if (t.status === 'WAITING' && t.ahead !== null && t.ahead < d.notifyBefore)
        notify('near-' + t.queue_no + '-' + t.step_label, 'ใกล้ถึงคิว ' + t.queue_no, 'อีก ' + (t.ahead + 1) + ' คิว กรุณาเตรียมตัวใกล้ ' + t.point);
      if (t.status === 'CALLED')
        notify('call-' + t.queue_no + '-' + t.step_label + '-' + t.call_count, 'ถึงคิว ' + t.queue_no + ' แล้ว', 'เชิญที่ ' + (t.room || '') + ' · ' + t.point);
    } else if (d.finished) {
      document.getElementById('point').textContent = 'เสร็จสิ้นการรับบริการวันนี้';
      document.getElementById('qno').innerHTML = '<i class="fa-solid fa-check" aria-hidden="true"></i>';
      document.getElementById('status').textContent = 'ขอบคุณที่ใช้บริการ ขอให้น้องหายไว ๆ นะคะ';
    } else {
      document.getElementById('point').textContent = 'ยังไม่ได้เข้าคิว';
      document.getElementById('qno').textContent = '—';
      document.getElementById('status').textContent = 'กรุณายื่นใบนำทางให้เจ้าหน้าที่ที่จุดคัดกรอง';
    }
    const icon = s => s === 'done' ? '<i class="fa-solid fa-check" aria-hidden="true"></i>' : (s === 'current' ? '<i class="fa-solid fa-circle" aria-hidden="true"></i>' : '');
    document.getElementById('journey').innerHTML = (d.journey || []).map((s, i) =>
      '<li class="'+s.state+'"><span class="dot">'+(icon(s.state) || (i+1))+'</span><span>'+esc(s.label)+(s.optional?' <span class="muted">(ถ้ามี)</span>':'')+'</span><time>'+esc(s.time||'')+'</time></li>').join('');
  }
  SQ.poll('{$statusUrl}', render, {$poll}, {$rt});
})();
JS;
$this->registerJs($js);
?>
