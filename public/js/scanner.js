// Entrance scanner for staff: reads the members' QR codes with the camera.
import { $, api, html, render, icon, fmtMinutes } from './core.js';

const video = $('#video'), result = $('#result'), message = $('#camMsg');
const canvas = document.createElement('canvas');
const ctx = canvas.getContext('2d', { willReadFrequently: true });
let locked = false, last = { text: '', at: 0 }, audio;

function beep(good) {
  try {
    audio ??= new AudioContext();
    const o = audio.createOscillator(), g = audio.createGain();
    o.frequency.value = good ? 880 : 220;
    g.gain.value = .15;
    o.connect(g).connect(audio.destination);
    o.start();
    o.stop(audio.currentTime + (good ? .15 : .45));
  } catch { /* sound is optional */ }
}

function show(good, ic, title, ...lines) {
  result.className = good ? 'cam-result' : 'cam-result bad';
  render(result, html`${icon(ic)}<b>${title}</b>${lines.filter(Boolean).map(l => html`<span>${l}</span>`)}`);
  result.hidden = false;
  beep(good);
  navigator.vibrate?.(good ? 80 : [120, 60, 120]);
  setTimeout(() => { result.hidden = true; locked = false; }, good ? 2200 : 3400);
}

const tokenIn = text => String(text).match(/SALLA\.\d+\.\d+\.[a-f0-9]{16}/)?.[0] ?? String(text).trim();

async function handle(text) {
  if (locked || !text) return;
  locked = true;
  try {
    const r = await api('/api/qr', 'scan', { method: 'POST', body: { token: tokenIn(text) } });
    if (r.action === 'entry') show(true, 'check', 'Hyrje', r.name, r.days_left === 0 ? 'Anëtarësimi skadon sot' : `${r.days_left} ditë të mbetura`);
    else show(true, 'exit', 'Dalje', r.name, `Qëndroi ${fmtMinutes(r.minutes)}`);
    live();
  } catch (e) {
    if (e.name === 'AbortError') return;
    show(false, e.data?.denied ? 'ban' : 'alert', e.data?.denied ? 'Nuk lejohet' : 'Provo përsëri', e.data?.name, e.message.replace('Hyrja nuk lejohet: ', ''));
  }
}

function tick() {
  if (!locked && video.readyState >= 2 && video.videoWidth && window.jsQR) {
    const scale = Math.min(1, 520 / video.videoWidth);
    canvas.width = Math.round(video.videoWidth * scale);
    canvas.height = Math.round(video.videoHeight * scale);
    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
    const image = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const code = window.jsQR(image.data, image.width, image.height, { inversionAttempts: 'dontInvert' });
    if (code?.data && !(code.data === last.text && Date.now() - last.at < 9000)) {
      last = { text: code.data, at: Date.now() };
      handle(code.data);
    }
  }
  setTimeout(tick, 130);
}

async function startCamera() {
  try {
    video.srcObject = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false });
    await video.play();
    message.textContent = 'Vendos kodin brenda kornizës';
    tick();
  } catch (e) {
    message.textContent = e.name === 'NotAllowedError' ? 'Lejo kamerën në cilësimet e shfletuesit, ose shkruaj kodin më poshtë.' : 'Kamera nuk u gjet. Shkruaj kodin më poshtë.';
  }
}

async function live() {
  if (document.hidden) return;
  try {
    const d = await api('/api/qr', 'live');
    $('#count').textContent = d.inside.length;
    $('#today').textContent = d.today;
    render($('#inside'), d.inside.length ? d.inside.map(p => html`<li>${p.name}<span>${fmtMinutes(Number(p.minutes))}</span></li>`) : html`<li><span>Salla është bosh</span></li>`);
  } catch { /* the next refresh tries again */ }
}

$('#manual').addEventListener('submit', e => {
  e.preventDefault();
  handle($('#code').value.trim());
  e.target.reset();
});

live();
setInterval(live, 10000);
startCamera();

// A member's code opened with the phone's own camera app: /admin/scanner#t=...
if (location.hash.startsWith('#t=')) {
  const text = decodeURIComponent(location.hash.slice(3));
  history.replaceState(null, '', location.pathname);
  handle(text);
}
