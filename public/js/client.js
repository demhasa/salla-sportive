// The member's own area.
import {
  $, api, html, render, icon, badge, money, fmtDate, fmtTime, fmtMinutes, duration, daysText, METHODS, skeleton, empty, pager,
  toast, guard, handleForm, passwordField, setCsrf, startRouter,
} from './core.js';

const view = $('#view');
const client = (resource, options) => api('/api/client', resource, options);

// ---- Overview ------------------------------------------------------------
const RING = 2 * Math.PI * 88;
const statusColor = { active: '#35c67c', expiring: '#ffb020', expired: '#ff6b5a', pending: '#7d828b' };

/** Days left, drawn as a weight plate: the coloured rim is what remains of the plan. */
function plate(m) {
  const kind = m.expiring_soon ? 'expiring' : m.status;
  const total = Math.max(1, (m.duration_months ?? 1) * 30);
  const part = m.status === 'active' ? Math.max(.02, Math.min(1, m.days_left / total)) : 0;
  return html`<div class="plate-g" role="img" aria-label="${m.days_left} ditë të mbetura">
    <svg viewBox="0 0 200 200" fill="none" aria-hidden="true">
      <circle cx="100" cy="100" r="99" fill="#1d1f22"/>
      <circle cx="100" cy="100" r="88" stroke="#2c2f34" stroke-width="12"/>
      <circle class="arc" cx="100" cy="100" r="88" stroke="${statusColor[kind]}" stroke-width="12" stroke-linecap="${part ? 'round' : 'butt'}"
        stroke-dasharray="${RING}" stroke-dashoffset="${RING}" data-to="${RING * (1 - part)}" transform="rotate(-90 100 100)"/>
      <circle cx="100" cy="100" r="72" stroke="#26292d" stroke-width="2"/><circle cx="100" cy="100" r="64" stroke="#26292d" stroke-width="2"/>
    </svg><div><b>${m.days_left}</b><span>${m.days_left === 1 ? 'ditë e mbetur' : 'ditë të mbetura'}</span></div></div>`;
}

const explain = m => ({
  pending: 'Anëtarësimi yt aktivizohet kur të paguash planin në recepsion.',
  expired: `Anëtarësimi ka skaduar më ${fmtDate(m.end_date)}. Paguaj në recepsion për të hyrë përsëri në sallë.`,
  active: m.expiring_soon
    ? `Anëtarësimi ${m.days_left === 0 ? 'skadon sot' : `skadon pas ${m.days_left} ${m.days_left === 1 ? 'dite' : 'ditësh'}`}. Nëse e vazhdon tani, ditët e mbetura nuk humbin.`
    : 'Gjithçka në rregull. Trego kodin te hyrja dhe stërvitje të mbarë.',
}[m.status]);

function compare(now, before) {
  if (now === before) return 'njësoj si javën e kaluar';
  return now > before ? `${now - before} më shumë se javën e kaluar` : `${before - now} më pak se javën e kaluar`;
}

async function overview(v, { signal }) {
  render(v, html`<div class="card">${skeleton(6)}</div>`);
  const [m, s] = await Promise.all([client('me', { signal }), api('/api/qr', 'stats', { signal })]);
  render(v, html`
    <section class="pass">${plate(m)}
      <div>${badge(m)}
        <h1>Përshëndetje, ${m.name.split(' ')[0]}</h1><p>${explain(m)}</p>
        <dl><div><dt>Plani</dt><dd>${m.plan ?? 'Pa plan'}</dd></div><div><dt>Skadon më</dt><dd>${fmtDate(m.end_date)}</dd></div>
          <div><dt>Trajneri</dt><dd>${m.trainer ?? 'Pa trajner'}</dd></div></dl>
        ${m.status === 'active' ? html`<a class="btn primary" href="#qr">${icon('qr')}Hap kodin e hyrjes</a>` : ''}</div></section>
    <section class="card week" aria-label="Java ime">
      <div class="stat"><span>Vizita këtë javë</span><b>${s.visits_this}</b><small>${compare(s.visits_this, s.visits_last)}</small></div>
      <div class="stat"><span>Koha në sallë</span><b>${fmtMinutes(s.minutes_this)}</b><small>javën e kaluar ${fmtMinutes(s.minutes_last)}</small></div>
      <div class="stat"><span>Ditë radhazi</span><b>${s.streak}</b><small>${s.streak ? 'vazhdo serinë' : 'fillo sot një seri'}</small></div>
      <div class="stat"><span>Seanca mesatare</span><b>${s.average_minutes === null ? '–' : fmtMinutes(s.average_minutes)}</b><small>këtë javë</small></div></section>
    <section class="card coach">${icon('flame')}<div><b>${s.ai ? 'Trajneri AI' : 'Për ty'}</b>${s.message}</div></section>`);
  requestAnimationFrame(() => requestAnimationFrame(() => { const a = $('.arc', v); if (a) a.style.strokeDashoffset = a.dataset.to; }));
}

// ---- QR code -------------------------------------------------------------
function qrSvg(text) {
  const code = window.qrcode(0, 'M');
  code.addData(text);
  code.make();
  const n = code.getModuleCount();
  let d = '';
  for (let y = 0; y < n; y++) for (let x = 0; x < n; x++) if (code.isDark(y, x)) d += `M${x + 2} ${y + 2}h1v1h-1z`;
  return html`<svg viewBox="0 0 ${n + 4} ${n + 4}" role="img" aria-label="Kodi QR i hyrjes"><rect width="100%" height="100%" fill="#fff"/><path fill="#000" d="${d}"/></svg>`;
}

async function qr(v, { signal }) {
  render(v, html`<section class="card qr-card"><h1>Kodi im i hyrjes</h1><p class="muted">Tregoje te hyrja dhe te dalja.</p>
    <div class="qr-box" id="qr"></div><div class="qr-time"><i id="fill"></i></div>
    <p class="muted" id="qrText">Kodi ndryshon çdo 30 sekonda, prandaj një foto e tij nuk vlen.</p>
    <details><summary>Nuk skanohet?</summary>Jepja këtë kod recepsionit:<code id="tok"></code></details></section>`);
  let until = 0, span = 30, busy = false, lock;

  async function load() {
    if (busy) return;
    busy = true;
    try {
      const t = await api('/api/qr', 'token', { signal });
      render($('#qr', v), qrSvg(`${location.origin}/admin/scanner#t=${t.token}`));
      $('#tok', v).textContent = t.token;
      span = t.window;
      until = Date.now() + t.expires_in * 1000;
    } catch (e) {
      if (e.name === 'AbortError') return;
      render($('#qr', v), empty('alert', 'Kodi nuk u ngarkua', e.message));
      until = Date.now() + 5000;
    } finally { busy = false; }
  }
  await load();
  const timer = setInterval(() => {
    const left = Math.max(0, until - Date.now()) / 1000;
    $('#fill', v).style.transform = `scaleX(${Math.min(1, left / span)})`;
    if (left <= 0 && !document.hidden) load();
  }, 250);
  // Keep the screen on while the code is shown.
  const awake = async () => { if (!document.hidden) try { lock = await navigator.wakeLock?.request('screen'); } catch { /* not supported */ } };
  awake();
  document.addEventListener('visibilitychange', awake, { signal });
  signal.addEventListener('abort', () => { clearInterval(timer); lock?.release(); });
}

// ---- Payments and visits -------------------------------------------------
async function payments(v, { signal }, page = 1) {
  if (page === 1) render(v, html`<div class="head"><div><h1>Pagesat e mia</h1></div></div><div class="card" id="box">${skeleton()}</div>`);
  const r = await client('payments', { query: { page }, signal });
  render($('#box', v), r.total === 0 ? empty('wallet', 'Nuk ka pagesa ende', 'Pagesat që bën në recepsion shfaqen këtu.') : html`
    <table class="rows"><thead><tr><th>Data</th><th>Plani</th><th>Periudha</th><th>Mënyra</th><th class="num">Shuma</th></tr></thead><tbody>
    ${r.items.map(p => html`<tr><td><b>${fmtDate(p.payment_date)}</b></td><td data-label="Plani">${p.plan}</td>
      <td data-label="Periudha" class="nowrap">${p.period_end ? `${fmtDate(p.period_start)} – ${fmtDate(p.period_end)}` : '–'}</td>
      <td data-label="Mënyra">${METHODS[p.payment_method]}</td><td data-label="Shuma" class="num nowrap"><b>${money(p.amount)}</b></td></tr>`)}
    </tbody></table><div class="foot"><span>Gjithsej <b>${money(r.amount_total)}</b> në ${r.total} ${r.total === 1 ? 'pagesë' : 'pagesa'}</span>${pager(r)}</div>`);
  $('#box', v).onclick = e => { const b = e.target.closest('[data-page]'); if (b) guard(payments)(v, { signal }, Number(b.dataset.page)); };
}

async function visits(v, { signal }, page = 1) {
  if (page === 1) render(v, html`<div class="head"><div><h1>Vizitat e mia</h1></div></div><div class="card" id="box">${skeleton()}</div>`);
  const r = await client('attendance', { query: { page }, signal });
  render($('#box', v), r.total === 0 ? empty('door', 'Nuk ka vizita ende', 'Vizita e parë shfaqet këtu sapo të hysh në sallë.') : html`
    <table class="rows"><thead><tr><th>Data</th><th>Hyrja</th><th>Dalja</th><th>Kohëzgjatja</th></tr></thead><tbody>
    ${r.items.map(a => html`<tr><td><b>${fmtDate(a.entry_time)}</b></td><td data-label="Hyrja">${fmtTime(a.entry_time)}</td>
      <td data-label="Dalja">${fmtTime(a.exit_time)}</td><td data-label="Kohëzgjatja">${duration(a.entry_time, a.exit_time)}</td></tr>`)}
    </tbody></table><div class="foot"><span><b>${r.total}</b> ${r.total === 1 ? 'vizitë' : 'vizita'} gjithsej</span>${pager(r)}</div>`);
  $('#box', v).onclick = e => { const b = e.target.closest('[data-page]'); if (b) guard(visits)(v, { signal }, Number(b.dataset.page)); };
}

// ---- Account -------------------------------------------------------------
async function account(v, { signal }) {
  render(v, html`<div class="card">${skeleton()}</div>`);
  const m = await client('me', { signal });
  render(v, html`<div class="head"><div><h1>Llogaria</h1></div></div><div class="settings">
    <section class="card pad"><h2>Të dhënat e mia</h2><dl class="facts">
      <div><dt>Emri</dt><dd>${m.name}</dd></div><div><dt>Email</dt><dd>${m.email}</dd></div>
      <div><dt>Anëtar që nga</dt><dd>${fmtDate(m.created_at)}</dd></div>
      <div><dt>Anëtarësimi</dt><dd>${m.plan ?? 'Pa plan'}${m.status === 'active' ? `, ${daysText(m.days_left)}` : ''}</dd></div>
      <div><dt>Trajneri</dt><dd>${m.trainer ?? 'Pa trajner'}${m.trainer_specialization ? `, ${m.trainer_specialization}` : ''}${m.trainer_phone ? `, ${m.trainer_phone}` : ''}</dd></div></dl></section>
    <form class="card pad" id="phone" novalidate><h2>Telefoni</h2>
      <div class="field"><label for="ph">Numri i telefonit</label><input id="ph" type="tel" name="phone" autocomplete="tel" maxlength="30" value="${m.phone}" required></div>
      <button class="btn primary">Ruaj numrin</button></form>
    <form class="card pad" id="password" novalidate><h2>Fjalëkalimi</h2>
      <input type="text" name="username" autocomplete="username" value="${m.email}" hidden>
      ${passwordField('current_password', 'Fjalëkalimi aktual', { complete: 'current-password' })}
      ${passwordField('new_password', 'Fjalëkalimi i ri', { hint: 'Të paktën 8 karaktere. Pajisjet e tjera dalin nga llogaria.' })}
      ${passwordField('new_password_confirm', 'Përsërit fjalëkalimin e ri')}
      <button class="btn primary">Ndrysho fjalëkalimin</button></form></div>`);
  handleForm($('#phone', v), async ({ phone }) => { await client('me', { method: 'PUT', body: { phone } }); toast('Numri u ruajt.'); });
  handleForm($('#password', v), async (values, form) => {
    setCsrf((await client('password', { method: 'POST', body: values })).csrf);
    form.reset();
    toast('Fjalëkalimi u ndryshua.');
  });
}

startRouter(view, { overview, qr, payments, visits, account }, 'overview');
