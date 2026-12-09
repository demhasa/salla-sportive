import { $, html, render, icon, money, fmtDate, fmtTime, daysText, monthName, longDate, skeleton, empty } from '../core.js';
import { admin, enter, entryText, markExit, memberPicker, paymentDialog, pickerHtml } from './shared.js';

const capital = s => s[0].toUpperCase() + s.slice(1);

export async function dashboard(view, { signal }) {
  if (!$('.door', view)) render(view, html`<div class="card">${skeleton(8)}</div>`);
  let s = await admin('stats', { signal });

  render(view, html`
    <div class="head"><div><h1>Paneli</h1><p>${capital(longDate())}</p></div>
      <a class="btn" href="/admin/scanner">${icon('scan')}Skaneri QR</a>
      <button type="button" class="btn primary" id="pay">${icon('plus')}Regjistro pagesë</button></div>

    <div class="desk">
      <section class="door"><div class="door-plate"></div><h2>Hyrje sot</h2>
        <div class="door-n"><b id="visits"></b><span id="inside"></span></div>
        ${pickerHtml('Kush po hyn?')}
        <p class="door-out" id="out" role="status"></p></section>
      <section class="stats" id="stats" aria-label="Statistikat"></section>
    </div>
    <div class="two">
      <section class="card"><div class="card-head"><h2>Skadojnë brenda 7 ditëve</h2></div><div id="expiring"></div></section>
      <section class="card"><div class="card-head"><h2>Hyrjet e fundit sot</h2><a href="#attendance">Të gjitha</a></div><div id="recent"></div></section>
    </div>`);

  function fill() {
    $('#visits', view).textContent = s.visits_today;
    $('#inside', view).textContent = s.inside_now === 0 ? 'askush brenda tani' : `${s.inside_now} brenda tani`;
    render($('#stats', view), html`
      <a class="card stat" href="#members?status=active"><span>Anëtarë aktivë</span><b>${s.active}</b><small>${s.pending ? `${s.pending} të tjerë pa pagesë` : ''}</small></a>
      <a class="card stat" href="#members?status=expired"><span>Anëtarësime të skaduara</span><b>${s.expired}</b><small></small></a>
      <a class="card stat" href="#members?status=expiring"><span>Skadojnë së shpejti</span><b>${s.expiring}</b><small>brenda 7 ditëve</small></a>
      <a class="card stat" href="#payments"><span>Të ardhurat në ${monthName()}</span><b>${money(s.revenue_month)}</b><small>${s.payments_month} ${s.payments_month === 1 ? 'pagesë' : 'pagesa'}</small></a>`);
    render($('#expiring', view), s.expiring_list.length === 0
      ? empty('check', 'Asnjë skadim këtë javë', 'Anëtarët që duhet të paguajnë së shpejti shfaqen këtu.')
      : html`<ul class="list">${s.expiring_list.map(m => html`<li><div class="grow"><a class="name" href="#member/${m.id}">${m.name}</a>
          <small>${fmtDate(m.end_date)}, ${daysText(Number(m.days_left))}${m.phone ? html` · <span class="nowrap">${m.phone}</span>` : ''}</small></div>
          <button type="button" class="btn small" data-renew="${m.id}">Vazhdo</button></li>`)}</ul>`);
    render($('#recent', view), s.recent_visits.length === 0
      ? empty('door', 'Ende asnjë hyrje sot', 'Kërko një anëtar më sipër ose hap skanerin.')
      : html`<ul class="list">${s.recent_visits.map(v => html`<li><div class="grow"><a class="name" href="#member/${v.user_id}">${v.name}</a>
          <small>${fmtTime(v.entry_time)}${v.exit_time ? ` – ${fmtTime(v.exit_time)}` : ''}</small></div>
          ${v.exit_time ? '' : html`<button type="button" class="btn small" data-exit="${v.id}">Dalje</button>`}</li>`)}</ul>`);
  }
  fill();

  const out = $('#out', view);
  memberPicker($('.door', view), async m => {
    if (!m) return;
    out.className = 'door-out';
    out.textContent = 'Duke kontrolluar…';
    try {
      const r = await enter(m);
      out.className = 'door-out good';
      render(out, html`${icon('check')}<span>${entryText(r)}</span>`);
      s = await admin('stats', { signal });
      fill();
    } catch (e) {
      if (e.name === 'AbortError') return;
      out.className = 'door-out bad';
      render(out, html`${icon('ban')}<span>${e.data?.denied ? `${m.name}. ` : ''}${e.message} ${e.data?.denied ? html`<a href="#member/${m.id}">Hap profilin</a>` : ''}</span>`);
    }
  }, { clear: true });

  $('#pay', view).onclick = () => paymentDialog();
  view.addEventListener('click', e => {
    const renew = e.target.closest('[data-renew]'), exit = e.target.closest('[data-exit]');
    if (renew) admin('members', { query: { id: renew.dataset.renew } }).then(paymentDialog, () => {});
    if (exit) markExit(exit.dataset.exit);
  }, { signal });
}
