// Admin panel: navigation. Each page lives in its own module.
import { $, startRouter } from '../core.js';
import { dashboard } from './dashboard.js';
import { members, member } from './members.js';
import { trainers, trainer } from './trainers.js';
import { payments } from './payments.js';
import { attendance } from './attendance.js';
import { plans } from './plans.js';
import { account } from './account.js';

// Phone menu: the sidebar slides in from "Më shumë".
const side = $('#side'), scrim = $('#scrim'), more = $('#more');
function menu(open) {
  side.classList.toggle('open', open);
  scrim.hidden = !open;
  more.setAttribute('aria-expanded', open);
  if (open) $('nav a', side).focus();
}
more.onclick = () => menu(!side.classList.contains('open'));
scrim.onclick = () => menu(false);
side.addEventListener('click', e => { if (e.target.closest('a')) menu(false); });
addEventListener('keydown', e => { if (e.key === 'Escape' && side.classList.contains('open')) { menu(false); more.focus(); } });

startRouter($('#view'), { dashboard, members, member, trainers, trainer, payments, attendance, plans, account }, 'dashboard', { member: 'members', trainer: 'trainers' });
