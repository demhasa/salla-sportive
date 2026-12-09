import { $, html, render, icon, fmtDate, fmtTime, duration, today, skeleton, empty, pager, formDialog, toast, ApiError } from '../core.js';
import { admin, refresh, enter, entryText, markExit, memberPicker, pickerHtml, listPage, searchBox } from './shared.js';

export async function attendance(view, { query, signal }) {
  const person = query.user_id ? await admin('members', { query: { id: query.user_id }, signal }) : null;
  // Opens on today; a member's own list opens on the full history.
  if (!person && !('from' in query) && !('to' in query) && !('all' in query)) { query.from = today(); query.to = today(); }
  if (!person) query.all = 1; // keeps cleared dates cleared after a reload
  render(view, html`
    <div class="head"><div><h1>Hyrjet</h1>${person ? html`<p>Vetëm ${person.name}. <a href="#attendance">Shfaq të gjithë</a></p>` : ''}</div>
      <a class="btn" href="/admin/scanner">${icon('scan')}Skaneri QR</a>
      <button type="button" class="btn primary" id="add">${icon('plus')}Regjistro hyrje</button></div>
    <div class="filters">${person ? '' : searchBox(query.q ?? '', 'Kërko anëtarin')}
      <label class="date">Nga <input type="date" data-filter="from" value="${query.from}"></label>
      <label class="date">Deri <input type="date" data-filter="to" value="${query.to}"></label>
      ${person ? '' : html`<a class="btn" href="#attendance">Sot</a><a class="btn" href="#attendance?all=1">Historia</a>`}</div>
    <div class="card" id="box">${skeleton(7)}</div>`);

  const list = listPage(view, { name: 'attendance', query, signal, load: async state => {
    const onlyToday = state.from === today() && state.to === today();
    const r = await admin('attendance', { query: state, signal });
    render($('#box', view), r.total === 0
      ? (onlyToday && !state.q ? empty('door', 'Ende asnjë hyrje sot', 'Regjistro një hyrje ose hap skanerin QR.') : empty('search', 'Asnjë hyrje nuk përputhet', 'Ndrysho kërkimin ose datat.'))
      : html`<table class="rows"><thead><tr><th>Anëtari</th><th>Data</th><th>Hyrja</th><th>Dalja</th><th>Kohëzgjatja</th><th><span class="sr">Veprime</span></th></tr></thead><tbody>
        ${r.items.map(a => html`<tr><td><a href="#member/${a.user_id}">${a.name}</a></td><td data-label="Data">${fmtDate(a.entry_time)}</td>
          <td data-label="Hyrja">${fmtTime(a.entry_time)}</td><td data-label="Dalja">${Number(a.inside) ? html`<span class="badge active">${icon('check')}Brenda</span>` : fmtTime(a.exit_time)}</td>
          <td data-label="Kohëzgjatja">${duration(a.entry_time, a.exit_time)}</td>
          <td class="act">${Number(a.inside) ? html`<span class="act-in"><button type="button" class="btn small" data-exit="${a.id}">Regjistro dalje</button></span>` : ''}</td></tr>`)}
        </tbody></table><div class="foot"><span><b>${r.total}</b> hyrje${onlyToday ? ' sot' : ''}</span>${pager(r)}</div>`);
  } });
  await list.update();

  $('#add', view).onclick = () => entryDialog(person);
  view.addEventListener('click', e => { const b = e.target.closest('[data-exit]'); if (b) markExit(b.dataset.exit); }, { signal });
}

function entryDialog(person) {
  let chosen = person;
  formDialog({
    title: 'Regjistro hyrje',
    submit: 'Regjistro hyrjen',
    body: html`${person ? html`<p class="note">${icon('user')}<b>${person.name}</b></p>` : html`<div class="field">${pickerHtml('Anëtari')}</div>`}
      <p class="muted">Hyrja lejohet vetëm me anëtarësim aktiv.</p><br>`,
    ready: form => { if (!person) memberPicker(form, m => { chosen = m; }); },
    send: async () => {
      if (!chosen) throw new ApiError('Kërko dhe zgjidh një anëtar nga lista.', 422, { field: 'user_id' });
      try { toast(entryText(await enter(chosen))); }
      catch (e) { if (e instanceof ApiError && !person) e.data.field = 'user_id'; throw e; }
      refresh();
    },
  });
}
