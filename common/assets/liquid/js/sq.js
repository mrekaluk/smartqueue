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
  const TH_LETTER = { A: 'เอ', B: 'บี', C: 'ซี', D: 'ดี', E: 'อี', F: 'เอฟ', G: 'จี', H: 'เอช', I: 'ไอ', J: 'เจ', K: 'เค', L: 'แอล', M: 'เอ็ม',
    N: 'เอ็น', O: 'โอ', P: 'พี', Q: 'คิว', R: 'อาร์', S: 'เอส', T: 'ที', U: 'ยู', V: 'วี', W: 'ดับเบิลยู', X: 'เอ็กซ์', Y: 'วาย', Z: 'แซด' };
  function spellQueue(q) { return q.split('').map(ch => TH_LETTER[ch] || TH_DIGIT[+ch] || ch).join(' '); }
  function thaiVoice() { return 'speechSynthesis' in window ? speechSynthesis.getVoices().find(v => /^th/i.test(v.lang)) : null; }
  function speakOnce(text) {
    return new Promise(res => {
      if (!('speechSynthesis' in window)) return res(false);
      const u = new SpeechSynthesisUtterance(text); u.lang = 'th-TH'; u.rate = .9;
      const v = thaiVoice(); if (v) u.voice = v;
      const t = setTimeout(() => res(true), 8000);   // บาง WebView ไม่ยิง onend
      u.onend = u.onerror = () => { clearTimeout(t); res(true); };
      speechSynthesis.speak(u);
    });
  }
  async function speak(text, times) { for (let i = 0; i < (times || 2); i++) await speakOnce(text); }

  /* ---- ไฟล์เสียงจากเซิร์ฟเวอร์ (php yii tts/build): ต่อ "ขอเชิญหมายเลข + อักษร + ตัวเลข + ที่ + ห้อง" ---- */
  const voice = { base: null, m: null, buf: {} };
  async function loadVoice(base) {
    voice.base = base;
    try {
      const r = await fetch(base + '/manifest.json?_=' + Date.now(), { cache: 'no-store' });
      voice.m = r.ok ? await r.json() : null;
    } catch (e) { voice.m = null; }
    if (voice.m && audioCtx) Object.values(voice.m.clips).forEach(f => clip(f).catch(() => {}));   // preload
    return voice.m;
  }
  /** ตัดช่วงเงียบหัว/ท้ายไฟล์ ให้ต่อกันแล้วฟังเป็นประโยคเดียว */
  function trim(b) {
    const d = b.getChannelData(0), th = 0.012, pad = Math.floor(b.sampleRate * 0.03);
    let s = 0, e = d.length - 1;
    while (s < e && Math.abs(d[s]) < th) s++;
    while (e > s && Math.abs(d[e]) < th) e--;
    s = Math.max(0, s - pad); e = Math.min(d.length, e + pad);
    const out = audioCtx.createBuffer(b.numberOfChannels, Math.max(1, e - s), b.sampleRate);
    for (let c = 0; c < b.numberOfChannels; c++) out.copyToChannel(b.getChannelData(c).subarray(s, e), c);
    return out;
  }
  function clip(file) {
    // ไม่ใช้ ||= (ต้องการ Chrome 85) — WebView ของ Android TV บางรุ่นยังเก่ากว่านั้น
    if (!voice.buf[file]) {
      voice.buf[file] = fetch(voice.base + '/' + file).then(r => { if (!r.ok) throw new Error(r.status); return r.arrayBuffer(); })
        .then(a => new Promise((ok, bad) => audioCtx.decodeAudioData(a, ok, bad))).then(trim)
        .catch(e => { delete voice.buf[file]; throw e; });
    }
    return voice.buf[file];
  }
  async function playClips(files) {
    const bufs = await Promise.all(files.map(clip));
    let t = audioCtx.currentTime + 0.05;
    bufs.forEach(b => { const src = audioCtx.createBufferSource(); src.buffer = b; src.connect(audioCtx.destination); src.start(t); t += b.duration + 0.06; });
    await new Promise(r => setTimeout(r, (t - audioCtx.currentTime) * 1000 + 50));
  }
  /** ไฟล์ของเลขคิว (null = ไม่ครบ) และไฟล์ชื่อห้อง (null = ไม่มี) */
  function plan(queueNo) {
    const c = voice.m && voice.m.clips; if (!c || !c.intro) return null;
    const parts = [c.intro];
    for (const ch of String(queueNo)) {
      const f = /\d/.test(ch) ? c['digit-' + ch] : c['letter-' + ch.toUpperCase()];
      if (!f) return null;
      parts.push(f);
    }
    return parts;
  }

  /**
   * โหมดเสียงที่จอนี้ใช้ได้ (รายงานไปหน้าตั้งค่าจอทีวี):
   * clips = ไฟล์ครบ · clips+speech = ไฟล์เลขคิว + ชื่อห้องด้วยเสียงเครื่อง · speech = เสียงพูดของเครื่อง · chime = ดิ๊งด่องอย่างเดียว
   */
  function voiceMode(room) {
    if (!audioCtx) return 'locked';
    if (plan('A1')) return !room || (voice.m.rooms && voice.m.rooms[room]) ? 'clips' : (thaiVoice() ? 'clips+speech' : 'clips-number');
    return thaiVoice() ? 'speech' : 'chime';
  }

  async function announce(queueNo, room, times) {
    await chime();
    const parts = plan(queueNo), roomFile = voice.m && voice.m.rooms ? voice.m.rooms[room] : null;
    for (let i = 0; i < (times || 2); i++) {
      try {
        if (parts && (roomFile || !thaiVoice())) {
          await playClips(roomFile ? parts.concat([voice.m.clips.at, roomFile]) : parts);   // ไม่มีไฟล์ห้อง+ไม่มีเสียงไทย: บอกแค่เลขคิว (จอแสดงห้อง)
        } else if (parts) {
          await playClips(parts.concat(voice.m.clips.at ? [voice.m.clips.at] : []));
          await speakOnce(room);
        } else if (thaiVoice()) {
          await speakOnce('ขอเชิญหมายเลข ' + spellQueue(queueNo) + ' ที่ ' + room);
        } else {
          return 'chime';
        }
      } catch (e) {
        await speakOnce('ขอเชิญหมายเลข ' + spellQueue(queueNo) + ' ที่ ' + room);
      }
      await new Promise(r => setTimeout(r, 500));
    }
    return voiceMode(room);
  }

  async function testVoice() {
    await chime();
    const f = voice.m && voice.m.clips && voice.m.clips.test;
    if (f) { try { await playClips([f]); return; } catch (e) {} }
    await speakOnce('ทดสอบเสียงเรียกคิว');
  }

  return { toast, post, poll, unlockAudio, chime, speak, announce, spellQueue, loadVoice, voiceMode, testVoice, hasThaiVoice: () => !!thaiVoice() };
})();
