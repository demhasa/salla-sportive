import {
  $, html, render, icon, badge, money, fmtDate, fmtTime, daysText, duration, METHODS, skeleton, empty, pager, guard, toast, formDialog, confirmDialog, passwordField,
} from '../core.js';
import { admin, refresh, option, paymentFields, linkAmount, paymentDialog, cancelPayment, enterAndTell, listPage, searchBox } from './shared.js';

const STATUS = { '': 'Të gjithë', active: 'Aktivë', expiring: 'Skadojnë së shpejti', expired: 'Të skaduar', pending: 'Pa pagesë' };

// ---- List ----------------------------------------------------------------
export async function members(view, { query, signal }) {
  const trainers = await admin('trainers', { signal });
  render(view, html`
    <div class="head"><div><h1>Anëtarët</h1></div><button type="button" class="btn primary" id="add">${icon('plus')}Shto anëtar</button></div>
    <div class="filters">${searchBox(query.q ?? '', 'Kërko me emër, email ose telefon')}
      <select data-filter="trainer_id" aria-label="Trajneri">${option('', 'Çdo trajner')}${trainers.map(t => option(t.id, t.name, query.trainer_id))}</select></div>
    <div class="filters"><div class="seg" data-filter="status" role="group" aria-label="Statusi">
      ${Object.entries(STATUS).map(([k, v]) => html`<button type="button" value="${k}" aria-pressed="${(query.status ?? '') === k}">${v}</button>`)}</div></div>
    <div class="card" id="box">${skeleton(7)}</div>`);

  let items = [];
  const list = listPage(view, { name: 'members', query, signal, load: async state => {
    const r = await admin('members', { query: state, signal });
    items = r.items;
    const filtered = state.q || state.status || state.trainer_id;
    render($('#box', view), r.total === 0
      ? (filtered ? empty('search', 'Asnjë anëtar nuk përputhet', 'Ndrysho kërkimin ose filtrat.')
        : empty('users', 'Ende nuk ka anëtarë', 'Shto të parin, ose lëri të regjistrohen vetë nga faqja e kyçjes.', html`<button type="button" class="btn primary" data-add>${icon('plus')}Shto anëtar</button>`))
      : html`<table class="rows members"><thead><tr><th>Anëtari</th><th>Plani</th><th class="roomy">Trajneri</th><th>Skadon</th><th>Statusi</th><th><span class="sr">Veprime</span></th></tr></thead><tbody>
        ${r.items.map(m => html`<tr><td><a href="#member/${m.id}">${m.name}</a><small>${m.email}${m.phone ? html`<span class="roomy"> · ${m.phone}</span>` : ''}</small></td>
          <td data-label="Plani">${m.plan ?? '–'}</td><td data-label="Trajneri" class="roomy">${m.trainer ?? '–'}</td>
          <td data-label="Skadon" class="nowrap">${fmtDate(m.end_date)}</td><td data-label="Statusi">${badge(m)}</td>
          <td class="act"><span class="act-in">${m.status === 'active'
            ? html`<button type="button" class="btn small" data-do="enter" data-id="${m.id}">${icon('door')}Hyrje</button>`
            : html`<button type="button" class="btn small" data-do="pay" data-id="${m.id}">${icon('wallet')}Pagesë</button>`}
            <button type="button" class="icon-btn" data-do="edit" data-id="${m.id}" aria-label="Ndrysho ${m.name}">${icon('edit')}</button>
            <button type="button" class="icon-btn danger" data-do="delete" data-id="${m.id}" aria-label="Fshi ${m.name}">${icon('trash')}</button></span></td></tr>`)}
        </tbody></table><div class="foot"><span><b>${r.total}</b> ${r.total === 1 ? 'anëtar' : 'anëtarë'}</span>${pager(r)}</div>`);
  } });
  await list.update();

  $('#add', view).onclick = () => memberDialog();
  view.addEventListener('click', e => {
    if (e.target.closest('[data-add]')) memberDialog();
    const b = e.target.closest('[data-do]');
    const m = b && items.find(x => String(x.id) === b.dataset.id);
    if (m) ({ enter: enterAndTell, pay: paymentDialog, edit: editMember, delete: deleteMember })[b.dataset.do](m);
  }, { signal });
}

// ---- Profile -------------------------------------------------------------
export async function member(view, { id, signal }) {
  if (!$(`[data-member="${Number(id)}"]`, view)) render(view, html`<div class="card">${skeleton(8)}</div>`);
  const m = await admin('members', { query: { id }, signal });
  render(view, html`<div data-member="${m.id}"><a class="back" href="#members">${icon('back')}Anëtarët</a>
    <div class="head"><div><h1>${m.name}</h1></div>
      <button type="button" class="btn" data-do="edit">${icon('edit')}Ndrysho</button>
      <button type="button" class="btn" data-do="enter">${icon('door')}Regjistro hyrje</button>
      <button type="button" class="btn primary" data-do="pay">${icon('plus')}Regjistro pagesë</button></div>
    <div class="profile">
      <div class="stack">
        <section class="card pad"><dl class="facts">
          <div><dt>Statusi</dt><dd>${badge(m)}</dd></div>
          <div><dt>Plani</dt><dd>${m.plan ?? 'Pa plan'}</dd></div>
          <div><dt>Fillimi</dt><dd>${fmtDate(m.start_date)}</dd></div>
          <div><dt>Skadimi</dt><dd>${fmtDate(m.end_date)}${m.status === 'active' ? html`<br><span class="muted">${daysText(m.days_left)}</span>` : ''}</dd></div>
          <div><dt>Trajneri</dt><dd>${m.trainer ? html`<a href="#trainer/${m.trainer_id}">${m.trainer}</a>` : 'Pa trajner'}</dd></div></dl></section>
        <section class="card pad"><dl class="facts">
          <div><dt>Email</dt><dd>${m.email}</dd></div><div><dt>Telefoni</dt><dd>${m.phone || '–'}</dd></div>
          <div><dt>Regjistruar</dt><dd>${fmtDate(m.created_at)}</dd></div>
          <div><dt>Qasja në portal</dt><dd>${Number(m.has_login) ? 'Po' : 'Jo, pa fjalëkalim'}</dd></div>
          <div><dt>Vizita gjithsej</dt><dd>${m.visits_total}</dd></div><div><dt>Paguar gjithsej</dt><dd>${money(m.paid_total)}</dd></div></dl>
          <div class="actions-col"><button type="button" class="btn" data-do="delete">${icon('trash')}Fshi anëtarin</button></div></section>
      </div>
      <div class="stack">
        <section class="card"><div class="card-head"><h2>Pagesat</h2>${m.payments.length ? html`<a href="#payments?user_id=${m.id}">Të gjitha</a>` : ''}</div>
          ${m.payments.length === 0 ? empty('wallet', 'Nuk ka pagesa', 'Pagesa e parë e aktivizon anëtarësimin.') : html`
          <table class="rows"><thead><tr><th>Data</th><th>Plani</th><th>Periudha</th><th>Mënyra</th><th class="num">Shuma</th><th><span class="sr">Veprime</span></th></tr></thead><tbody>
          ${m.payments.map((p, i) => html`<tr><td class="nowrap"><b>${fmtDate(p.payment_date)}</b></td><td data-label="Plani">${p.plan}</td>
            <td data-label="Periudha">${p.period_end ? `${fmtDate(p.period_start)} – ${fmtDate(p.period_end)}` : '–'}</td>
            <td data-label="Mënyra">${METHODS[p.payment_method]}</td><td data-label="Shuma" class="num nowrap"><b>${money(p.amount)}</b></td>
            <td class="act">${i === 0 && p.period_end ? html`<button type="button" class="icon-btn danger" data-undo aria-label="Anulo pagesën e fundit" title="Anulo pagesën">${icon('undo')}</button>` : ''}</td></tr>`)}</tbody></table>`}</section>
        <section class="card"><div class="card-head"><h2>Vizitat</h2>${m.visits.length ? html`<a href="#attendance?user_id=${m.id}">Të gjitha</a>` : ''}</div>
          ${m.visits.length === 0 ? empty('door', 'Nuk ka vizita', 'Vizitat shfaqen pas hyrjes së parë.') : html`
          <table class="rows"><thead><tr><th>Data</th><th>Hyrja</th><th>Dalja</th><th>Kohëzgjatja</th></tr></thead><tbody>
          ${m.visits.map(v => html`<tr><td><b>${fmtDate(v.entry_time)}</b></td><td data-label="Hyrja">${fmtTime(v.entry_time)}</td>
            <td data-label="Dalja">${fmtTime(v.exit_time)}</td><td data-label="Kohëzgjatja">${duration(v.entry_time, v.exit_time)}</td></tr>`)}</tbody></table>`}</section>
      </div></div></div>`);
  view.addEventListener('click', e => {
    const b = e.target.closest('[data-do]');
    if (b) ({ enter: enterAndTell, pay: paymentDialog, edit: editMember, delete: deleteMember })[b.dataset.do](m);
    if (e.target.closest('[data-undo]')) cancelPayment({ ...m.payments[0], name: m.name });
  }, { signal });
}

// ---- Add, edit, delete ---------------------------------------------------
const editMember = guard(async m => memberDialog(await admin('members', { query: { id: m.id } })));

const memberDialog = guard(async (m = null) => {
  const [plans, trainers] = await Promise.all([admin('plans'), admin('trainers')]);
  formDialog({
    title: m ? 'Ndrysho anëtarin' : 'Shto anëtar',
    submit: m ? 'Ruaj ndryshimet' : 'Shto anëtarin',
    body: html`
      <label class="field"><span>Emri dhe mbiemri</span><input name="name" maxlength="120" autocomplete="off" value="${m?.name}"></label>
      <label class="field"><span>Email</span><input type="email" name="email" maxlength="190" autocomplete="off" value="${m?.email}"></label>
      <div class="row2"><label class="field"><span>Telefoni</span><input type="tel" name="phone" maxlength="30" autocomplete="off" value="${m?.phone}"></label>
        <label class="field"><span>Trajneri</span><select name="trainer_id">${option('', 'Pa trajner')}${trainers.map(t => option(t.id, t.name, m?.trainer_id))}</select></label></div>
      ${passwordField('password', m && Number(m.has_login) ? 'Fjalëkalim i ri (opsional)' : 'Fjalëkalimi për portalin (opsional)', { required: false, hint: m && Number(m.has_login) ? 'Lëre bosh për të mbajtur fjalëkalimin aktual.' : 'Me të, anëtari kyçet dhe sheh të dhënat e veta.' })}
      ${m ? html`<label class="field"><span>Plani</span><select name="plan_id">${option('', 'Pa plan')}${plans.map(p => option(p.id, p.name, m.plan_id))}</select></label>
        <div class="row2"><label class="field"><span>Fillimi</span><input type="date" name="start_date" value="${m.start_date}"></label>
          <label class="field"><span>Skadimi</span><input type="date" name="end_date" value="${m.end_date}"></label></div>
        <p class="note">${icon('calendar')}<span>Ndrysho datat vetëm për korrigjime. Pagesat e zgjasin anëtarësimin vetë.</span></p>`
      : html`<label class="check"><input type="checkbox" name="with_payment" value="1" checked><span>Regjistro edhe pagesën e parë<small>Anëtarësimi aktivizohet menjëherë.</small></span></label>
        <div data-pay>${paymentFields(plans)}</div>`}`,
    ready: form => {
      if (m) return;
      linkAmount(form, plans);
      const box = form.elements.with_payment;
      box.onchange = () => { $('[data-pay]', form).hidden = !box.checked; };
    },
    send: async values => {
      if (m) await admin('members', { method: 'PUT', query: { id: m.id }, body: values });
      else {
        if (!values.with_payment) delete values.plan_id;
        location.hash = `member/${(await admin('members', { method: 'POST', body: values })).id}`;
      }
      toast(m ? 'Ndryshimet u ruajtën.' : 'Anëtari u shtua.');
      if (m) refresh();
    },
  });
});

const deleteMember = guard(async m => {
  const yes = await confirmDialog({
    title: `Të fshihet ${m.name}?`,
    text: 'Llogaria, anëtarësimi dhe vizitat fshihen përgjithmonë. Pagesat mbeten në arkë pa emër, që të ardhurat të jenë të sakta.',
    action: 'Fshi anëtarin',
  });
  if (!yes) return;
  await admin('members', { method: 'DELETE', query: { id: m.id } });
  toast('Anëtari u fshi.');
  if (location.hash.startsWith('#member/')) location.hash = 'members'; else refresh();
});
