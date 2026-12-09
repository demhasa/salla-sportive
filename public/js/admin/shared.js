// Used by several admin pages: the member search box, payment fields and actions.
import {
  $, api, html, render, icon, badge, money, fmtDate, today, daysText, METHODS, debounce, guard, toast, formDialog, confirmDialog,
} from '../core.js';

export const admin = (resource, options) => api('/api/admin', resource, options);
export const refresh = () => dispatchEvent(new HashChangeEvent('hashchange'));
export const option = (value, label, selected) => html`<option value="${value}" ${String(value) === String(selected ?? '') ? html`selected` : ''}>${label}</option>`;

// ---- Member search (combobox) --------------------------------------------
export const pickerHtml = (label, placeholder = 'Emri, email-i ose telefoni') => html`<div class="picker">
  <label for="member">${label}</label>
  <input id="member" name="member" role="combobox" aria-expanded="false" aria-controls="picker-list" aria-autocomplete="list" autocomplete="off" spellcheck="false" placeholder="${placeholder}">
  <ul class="picker-list" id="picker-list" role="listbox" aria-label="Anëtarët" hidden></ul></div>`;

/** Searches while typing; calls onPick(member) after a click or Enter. */
export function memberPicker(root, onPick, { clear = false } = {}) {
  const input = $('input[role=combobox]', root), list = $('.picker-list', root);
  let items = [], active = 0, asked = 0;

  const close = () => { list.hidden = true; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); };
  const mark = () => {
    list.querySelectorAll('[role=option]').forEach((li, i) => li.setAttribute('aria-selected', i === active));
    if (items.length) input.setAttribute('aria-activedescendant', `opt-${active}`);
    list.querySelector('[aria-selected=true]')?.scrollIntoView({ block: 'nearest' });
  };
  const pick = i => {
    if (!items[i]) return;
    const member = items[i];
    input.value = clear ? '' : member.name;
    items = [];
    close();
    onPick(member);
  };
  const search = debounce(guard(async () => {
    const q = input.value.trim(), turn = ++asked;
    if (q === '') { items = []; close(); return; }
    const r = await admin('members', { query: { q } });
    if (turn !== asked || document.activeElement !== input) return; // a newer search is on its way
    items = r.items.slice(0, 8);
    active = 0;
    render(list, items.length
      ? items.map((m, i) => html`<li role="option" id="opt-${i}" data-i="${i}"><span>${m.name}<small>${m.email}</small></span>${badge(m)}</li>`)
      : html`<li class="none">Asnjë anëtar me “${q}”.</li>`);
    list.hidden = false;
    input.setAttribute('aria-expanded', 'true');
    mark();
  }), 180);

  input.addEventListener('input', () => { onPick(null); search(); });
  input.addEventListener('keydown', e => {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      if (!items.length) return;
      e.preventDefault();
      active = (active + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length;
      mark();
    } else if (e.key === 'Enter' && !list.hidden) { e.preventDefault(); pick(active); }
    else if (e.key === 'Escape' && !list.hidden) { e.preventDefault(); e.stopPropagation(); close(); }
  });
  list.addEventListener('mousedown', e => { e.preventDefault(); const li = e.target.closest('[data-i]'); if (li) pick(Number(li.dataset.i)); });
  input.addEventListener('blur', close);
}

// ---- Payments ------------------------------------------------------------
export const paymentFields = (plans, planId) => html`
  <label class="field"><span>Plani</span><select name="plan_id">${plans.map(p => option(p.id, `${p.name}, ${money(p.price)}`, planId ?? plans[0]?.id))}</select></label>
  <div class="row2"><label class="field"><span>Shuma (€)</span><input name="amount" inputmode="decimal" autocomplete="off"></label>
    <label class="field"><span>Data e pagesës</span><input type="date" name="payment_date" value="${today()}" max="${today()}"></label></div>
  <label class="field"><span>Mënyra e pagesës</span><select name="payment_method">${Object.entries(METHODS).map(([k, v]) => option(k, v))}</select></label>`;

/** The amount follows the plan's price until somebody types another one. */
export function linkAmount(form, plans) {
  const plan = form.elements.plan_id, amount = form.elements.amount;
  const fill = () => { const p = plans.find(x => String(x.id) === plan.value); if (p) amount.value = Number(p.price).toFixed(2); };
  plan.addEventListener('change', fill);
  fill();
}

/** New payment. `member` is optional; without it the dialog starts with a search. */
export const paymentDialog = guard(async (member = null) => {
  const plans = await admin('plans');
  const requestId = crypto.randomUUID?.() ?? '10000000-1000-4000-8000-100000000000'.replace(/[018]/g, c => (c ^ crypto.getRandomValues(new Uint8Array(1))[0] & 15 >> c / 4).toString(16));
  let chosen = member;
  formDialog({
    title: 'Regjistro pagesë',
    submit: 'Regjistro pagesën',
    body: html`${member ? html`<p class="note">${icon('user')}<span><b>${member.name}</b></span></p>` : html`<div class="field">${pickerHtml('Anëtari')}</div>`}
      ${paymentFields(plans, member?.plan_id)}<p class="note" data-preview aria-live="polite"></p>`,
    ready: form => {
      linkAmount(form, plans);
      const box = $('[data-preview]', form);
      let turn = 0;
      const preview = async () => {
        const mine = ++turn;
        if (!chosen) { render(box, html`${icon('calendar')}<span>Zgjidh anëtarin për të parë datën e re të skadimit.</span>`); box.className = 'note'; return; }
        try {
          const r = await admin('payment_preview', { query: { user_id: chosen.id, plan_id: form.elements.plan_id.value, payment_date: form.elements.payment_date.value } });
          if (mine !== turn) return;
          const why = r.current_status === 'pending' ? 'Pagesa e parë, fillon nga data e pagesës.'
            : r.period_start === r.current_end ? `Vazhdon nga skadimi aktual, ${fmtDate(r.current_end)}.`
            : `Kishte skaduar më ${fmtDate(r.current_end)}, prandaj fillon nga data e pagesës.`;
          render(box, html`${icon('calendar')}<span><b>Vlen deri më ${fmtDate(r.end_date)}.</b> ${why}</span>`);
          box.className = 'note good';
        } catch (e) { if (mine === turn) { render(box, html`${icon('alert')}<span>${e.message}</span>`); box.className = 'note bad'; } }
      };
      form.elements.plan_id.addEventListener('change', preview);
      form.elements.payment_date.addEventListener('change', preview);
      if (!member) memberPicker(form, m => {
        chosen = m;
        if (m?.plan_id) { form.elements.plan_id.value = m.plan_id; form.elements.plan_id.dispatchEvent(new Event('change')); } else preview();
      });
      preview();
    },
    send: async values => {
      const r = await admin('payments', { method: 'POST', body: { ...values, user_id: chosen?.id ?? '', request_id: requestId } });
      toast(`Pagesa u regjistrua. ${r.name}: vlen deri më ${fmtDate(r.end_date)}.`);
      refresh();
    },
  });
});

export const cancelPayment = guard(async payment => {
  const yes = await confirmDialog({
    title: 'Të anulohet kjo pagesë?',
    text: `${money(payment.amount)}${payment.name ? ` nga ${payment.name}` : ''}, ${fmtDate(payment.payment_date)}. Pagesa fshihet dhe anëtarësimi kthehet në datën që kishte më parë.`,
    action: 'Anulo pagesën',
  });
  if (!yes) return;
  await admin('payments', { method: 'DELETE', query: { id: payment.id } });
  toast('Pagesa u anulua.');
  refresh();
});

// ---- Attendance ----------------------------------------------------------
export const enter = member => admin('attendance', { method: 'POST', body: { user_id: member.id } });
export const entryText = r => `${r.name} hyri në sallë, ${daysText(r.days_left)}.`;
export const enterAndTell = guard(async member => { toast(entryText(await enter(member))); refresh(); });
export const markExit = guard(async id => { await admin('attendance', { method: 'PUT', query: { id } }); toast('Dalja u regjistrua.'); refresh(); });

// ---- Filtered lists ------------------------------------------------------
/** Keeps filters in the address bar, so "back" and reload keep the list as it was. */
export function listPage(root, { name, query, signal, load }) {
  const state = { ...query };
  const update = guard(async () => {
    const search = new URLSearchParams(Object.entries(state).filter(([, v]) => v)).toString();
    history.replaceState(null, '', `#${name}${search ? `?${search}` : ''}`);
    await load(state);
  });
  const change = (key, value) => { state[key] = value; state.page = ''; return update(); };
  const typed = debounce(change);
  root.querySelectorAll('[data-filter]').forEach(el => {
    if (el.matches('.seg')) el.addEventListener('click', e => {
      const b = e.target.closest('button');
      if (!b) return;
      el.querySelectorAll('button').forEach(x => x.setAttribute('aria-pressed', x === b));
      change(el.dataset.filter, b.value);
    }, { signal });
    else if (el.type === 'search') el.addEventListener('input', () => typed(el.dataset.filter, el.value.trim()), { signal });
    else el.addEventListener('change', () => change(el.dataset.filter, el.value), { signal });
  });
  root.addEventListener('click', e => { const b = e.target.closest('[data-page]'); if (b) { state.page = b.dataset.page; update(); } }, { signal });
  return { update, change };
}

export const searchBox = (value, label) => html`<div class="search">${icon('search')}<input type="search" data-filter="q" value="${value}" placeholder="${label}" aria-label="${label}"></div>`;
