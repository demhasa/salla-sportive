import { $, html, render, icon, money, fmtDate, METHODS, skeleton, empty, pager } from '../core.js';
import { admin, option, paymentDialog, cancelPayment, listPage, searchBox } from './shared.js';

export async function payments(view, { query, signal }) {
  const person = query.user_id ? await admin('members', { query: { id: query.user_id }, signal }) : null;
  render(view, html`
    <div class="head"><div><h1>Pagesat</h1>${person ? html`<p>Vetëm ${person.name}. <a href="#payments">Shfaq të gjitha</a></p>` : ''}</div>
      <button type="button" class="btn primary" id="add">${icon('plus')}Regjistro pagesë</button></div>
    <div class="filters">${person ? '' : searchBox(query.q ?? '', 'Kërko anëtarin')}
      <label class="date">Nga <input type="date" data-filter="from" value="${query.from}"></label>
      <label class="date">Deri <input type="date" data-filter="to" value="${query.to}"></label>
      <select data-filter="payment_method" aria-label="Mënyra e pagesës">${option('', 'Çdo mënyrë')}${Object.entries(METHODS).map(([k, v]) => option(k, v, query.payment_method))}</select></div>
    <div class="card" id="box">${skeleton(7)}</div>`);

  let items = [];
  const list = listPage(view, { name: 'payments', query, signal, load: async state => {
    const r = await admin('payments', { query: state, signal });
    items = r.items;
    render($('#box', view), r.total === 0
      ? (state.q || state.from || state.to || state.payment_method || state.user_id ? empty('search', 'Asnjë pagesë nuk përputhet', 'Ndrysho kërkimin ose datat.')
        : empty('wallet', 'Ende nuk ka pagesa', 'Regjistro të parën dhe anëtarësimi zgjatet vetë.'))
      : html`<table class="rows"><thead><tr><th>Anëtari</th><th>Data</th><th>Plani</th><th>Periudha</th><th>Mënyra</th><th class="num">Shuma</th><th><span class="sr">Veprime</span></th></tr></thead><tbody>
        ${r.items.map(p => html`<tr><td>${p.user_id ? html`<a href="#member/${p.user_id}">${p.name}</a>` : html`<span class="muted">Anëtar i fshirë</span>`}</td>
          <td data-label="Data" class="nowrap">${fmtDate(p.payment_date)}</td><td data-label="Plani">${p.plan}</td>
          <td data-label="Periudha" class="nowrap">${p.period_end ? `${fmtDate(p.period_start)} – ${fmtDate(p.period_end)}` : '–'}</td>
          <td data-label="Mënyra">${METHODS[p.payment_method]}</td><td data-label="Shuma" class="num nowrap"><b>${money(p.amount)}</b></td>
          <td class="act">${p.user_id && p.period_end ? html`<button type="button" class="icon-btn danger" data-undo="${p.id}" aria-label="Anulo pagesën e ${p.name}" title="Anulo pagesën">${icon('undo')}</button>` : ''}</td></tr>`)}
        </tbody></table><div class="foot"><span>Gjithsej <b>${money(r.amount_total)}</b> në ${r.total} ${r.total === 1 ? 'pagesë' : 'pagesa'}</span>${pager(r)}</div>`);
  } });
  await list.update();

  $('#add', view).onclick = () => paymentDialog(person);
  view.addEventListener('click', e => {
    const b = e.target.closest('[data-undo]');
    if (b) cancelPayment(items.find(p => String(p.id) === b.dataset.undo));
  }, { signal });
}
