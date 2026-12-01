/* SmartQueue client helpers: polling (realtime fallback), JSON POST, toast, Thai TTS */
window.SQ = (function () {
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content;
  const csrfParam = () => document.querySelector('meta[name="csrf-param"]')?.content;

  function toast(msg, kind) {
    let el = document.querySelector('.sq-toast');
    if (!el) { el = document.createElement('div'); el.className = 'sq-toast'; document.body.appendChild(el); }
    el.textContent = msg; el.className = 'sq-toast show ' + (kind || '');
    clearTimeout(el._t); el._t = setTimeout(() => el.classList.remove('show'), 3200);
  }

  async function post(url, data) {
    const body = new URLSearchParams(data || {});
    if (csrfParam()) body.append(csrfParam(), csrf());
    const r = await fetch(url, { method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
    const j = await r.json().catch(() => ({ ok: false, error: 'เซิร์ฟเวอร์ตอบกลับผิดรูปแบบ (' + r.status + ')' }));
    if (!j.ok) throw new Error(j.error || j.message || 'เกิดข้อผิดพลาด');
    return j;
  }

  /**
   * poll(url, onData, seconds, rt): เรียก onData เมื่อ version เปลี่ยน; แสดงสถานะหลุดการเชื่อมต่อ + reconnect เอง
   * rt (ไม่บังคับ) = {url, token, tokenUrl, jitter}: เชื่อม Centrifugo แล้วดึงข้อมูลทันทีเมื่อได้สัญญาณ
   * ระหว่างเชื่อม realtime อยู่ยัง poll ทุก 30 วินาทีเป็น safety net; หลุดเมื่อไรกลับไป poll ทุก `seconds`
   */
  function poll(url, onData, seconds, rt) {
    let version = -1, timer, failures = 0, live = false, busy = false, again = null;
    const badge = document.querySelector('.conn');
    const every = () => live ? 30 : (seconds || 3);
    async function tick(force) {
      if (busy) { again = again || !!force; return; }
      busy = true; clearTimeout(timer);
      try {
        const r = await fetch(url + (url.includes('?') ? '&' : '?') + '_=' + Date.now(), { headers: { 'Accept': 'application/json' } });
        if (!r.ok) throw new Error(r.status);
        const d = await r.json();
        failures = 0; badge && badge.classList.remove('off');
        if (force || d.version !== version) { version = d.version; onData(d); }
      } catch (e) {
        failures++; if (badge && failures >= 2) badge.classList.add('off');
      } finally {
        busy = false;
        if (again !== null) { const f = again; again = null; tick(f); return; }
      }
      timer = setTimeout(tick, Math.min(30, every() * (failures ? Math.min(failures, 5) : 1)) * 1000);
    }
    tick(true);
    if (rt && window.Centrifuge) live_(rt);

    function live_(rt) {
      const ws = rt.url.startsWith('/') ? (location.protocol === 'https:' ? 'wss://' : 'ws://') + location.host + rt.url : rt.url;
      const c = new Centrifuge(ws, {
        token: rt.token,
        getToken: async () => {
          const r = await fetch(rt.tokenUrl, { headers: { 'Accept': 'application/json' } });
          if (r.status === 403) throw new Centrifuge.UnauthorizedError('forbidden');
          if (!r.ok) throw new Error(r.status);
          return (await r.json()).token;
        },
      });
      let soon;
      c.on('publication', ctx => {
        const d = ctx.data || {};
        if (d.a === 'ping') return;
        // กระจายโหลด: มือถือหลายร้อยเครื่องไม่ยิงพร้อมกัน (jitter) — 'room' (เปิด/ปิดห้อง) และ 'config' (แก้ตั้งค่า) ไม่เปลี่ยน version จึงบังคับ render
        clearTimeout(soon);
        soon = setTimeout(() => tick(d.a === 'room' || d.a === 'config'), rt.jitter ? Math.random() * rt.jitter : 30);
      });
      c.on('connected', () => { live = true; document.body.dataset.rt = 'live'; tick(false); });
      c.on('disconnected', () => { live = false; document.body.dataset.rt = 'off'; tick(false); });
      c.on('connecting', () => { if (live) { live = false; document.body.dataset.rt = 'off'; tick(false); } });
      c.connect();
      window.SQ_RT = c;
    }
    return { refresh: () => tick(true) };
  }

  /* ---- เสียง: ดิ๊งด่อง + พูดไทย ---- */
  let audioCtx;
  function unlockAudio() { audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)(); audioCtx.resume(); }
  function chime() {
    if (!audioCtx) return Promise.resolve();
    const now = audioCtx.currentTime;
    [[880, 0], [660, .45]].forEach(([f, t]) => {
      const o = audioCtx.createOscillator(), g = audioCtx.createGain();
      o.type = 'sine'; o.frequency.value = f; o.connect(g); g.connect(audioCtx.destination);
      g.gain.setValueAtTime(0.0001, now + t); g.gain.exponentialRampToValueAtTime(0.35, now + t + .03);
      g.gain.exponentialRampToValueAtTime(0.0001, now + t + .9); o.start(now + t); o.stop(now + t + 1);
    });
    return new Promise(r => setTimeout(r, 1400));
  }
  const TH_DIGIT = ['ศูนย์', 'หนึ่ง', 'สอง', 'สาม', 'สี่', 'ห้า', 'หก', 'เจ็ด', 'แปด', 'เก้า'];
  const TH_LETTER = { K: 'เค', W: 'ดับเบิลยู', F: 'เอฟ', A: 'เอ', B: 'บี', C: 'ซี' };
  function spellQueue(q) { return q.split('').map(ch => TH_LETTER[ch] || TH_DIGIT[+ch] || ch).join(' '); }
  function thaiVoice() { return speechSynthesis.getVoices().find(v => /^th/i.test(v.lang)); }
  function speak(text, times) {
    if (!('speechSynthesis' in window)) return;
    for (let i = 0; i < (times || 2); i++) {
      const u = new SpeechSynthesisUtterance(text); u.lang = 'th-TH'; u.rate = .9;
      const v = thaiVoice(); if (v) u.voice = v;
      speechSynthesis.speak(u);
    }
  }
  async function announce(queueNo, room) {
    await chime();
    speak('ขอเชิญหมายเลข ' + spellQueue(queueNo) + ' ที่ ' + room, 2);
  }

  return { toast, post, poll, unlockAudio, chime, speak, announce, spellQueue, hasThaiVoice: () => !!thaiVoice() };
})();
