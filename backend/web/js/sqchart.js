/* SmartQueue charts: แท่งแนวตั้งชุดเดียว (SVG) + tooltip — ไม่พึ่ง CDN ใช้ได้ในเครือข่ายโรงพยาบาลที่ไม่มีอินเทอร์เน็ต
 * spec: แท่งบาง ปลายมน 4px ติดฐาน, ช่องว่างระหว่างแท่ง, grid จาง, ป้ายค่าเฉพาะแท่งสูงสุด, hover = tooltip */
window.SQChart = (function () {
  const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  // ขั้นแกนที่อ่านง่าย (1, 2, 2.5, 5 × 10^k) แล้วให้แกนสูงกว่าค่าสูงสุดเล็กน้อย เพื่อเว้นที่ให้ป้ายค่า
  const step = raw => { const p = Math.pow(10, Math.floor(Math.log10(raw))), f = raw / p; return (f <= 1 ? 1 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 5 ? 5 : 10) * p; };
  const scale = max => { const st = step(Math.max(max, 4) / 4); return { st, top: Math.ceil(max * 1.08 / st) * st || st * 4 }; };

  function tip() {
    let t = document.querySelector('.sqc-tip');
    if (!t) { t = document.createElement('div'); t.className = 'sqc-tip'; t.setAttribute('role', 'tooltip'); document.body.appendChild(t); }
    return t;
  }

  /** bars(el, [{label, value, tip}], {unit, height, color}) */
  function bars(el, data, opt = {}) {
    const W = Math.max(320, el.clientWidth || 600), H = opt.height || 220, padL = 34, padB = 26, padT = 20, padR = 6;
    const sc = scale(Math.max(1, ...data.map(d => d.value || 0))), max = sc.top;
    const iw = W - padL - padR, ih = H - padT - padB, n = data.length, slot = iw / Math.max(1, n);
    const bw = Math.max(4, Math.min(36, slot * 0.62));
    const y = v => padT + ih - (v / max) * ih;
    const peak = data.reduce((m, d, i) => (d.value || 0) > (data[m]?.value || 0) ? i : m, 0);
    let s = `<svg viewBox="0 0 ${W} ${H}" width="100%" height="${H}" role="img" aria-label="${esc(opt.label || '')}">`;
    for (let v = 0; v <= max + 1e-9; v += sc.st) {
      const yy = y(v);
      s += `<line x1="${padL}" x2="${W - padR}" y1="${yy}" y2="${yy}" class="sqc-grid"/>` +
           `<text x="${padL - 6}" y="${yy + 4}" class="sqc-axis" text-anchor="end">${Math.round(v * 10) / 10}</text>`;
    }
    data.forEach((d, i) => {
      const v = d.value || 0, x = padL + slot * i + (slot - bw) / 2, h = Math.max(0, ih - (y(v) - padT)), top = y(v), r = Math.min(4, bw / 2, h);
      if (h > 0) s += `<path class="sqc-bar" style="fill:${opt.color || 'var(--teal)'}" d="M${x},${top + h} V${top + r} Q${x},${top} ${x + r},${top} H${x + bw - r} Q${x + bw},${top} ${x + bw},${top + r} V${top + h} Z"/>`;
      if (i === peak && v > 0) s += `<text x="${x + bw / 2}" y="${top - 5}" class="sqc-val" text-anchor="middle">${esc(v)}</text>`;
      if (n <= 16 || i % Math.ceil(n / 12) === 0) s += `<text x="${x + bw / 2}" y="${H - 8}" class="sqc-axis" text-anchor="middle">${esc(d.label)}</text>`;
      s += `<rect class="sqc-hit" data-i="${i}" x="${padL + slot * i}" y="${padT}" width="${slot}" height="${ih}"/>`;
    });
    el.innerHTML = s + '</svg>';
    const t = tip();
    el.querySelectorAll('.sqc-hit').forEach(h => {
      const d = data[+h.dataset.i];
      const show = e => { t.innerHTML = d.tip || `${esc(d.label)} · <b>${esc(d.value)}</b> ${esc(opt.unit || '')}`; t.style.opacity = 1;
        const r = h.getBoundingClientRect(); t.style.left = (r.left + r.width / 2 + scrollX) + 'px'; t.style.top = (r.top + scrollY + 6) + 'px'; h.classList.add('on'); };
      const hide = () => { t.style.opacity = 0; h.classList.remove('on'); };
      h.addEventListener('mouseenter', show); h.addEventListener('mouseleave', hide);
      h.addEventListener('touchstart', show, { passive: true });
    });
  }
  return { bars, esc };
})();
