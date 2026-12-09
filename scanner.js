const $ = s => document.querySelector(s);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let locked = false, lastText = '', lastAt = 0, audio;

function beep(ok) {
  try {
    audio = audio || new (window.AudioContext || window.webkitAudioContext)();
    const o = audio.createOscillator(), g = audio.createGain();
    o.frequency.value = ok ? 880 : 220; o.connect(g); g.connect(audio.destination);
    g.gain.value = 0.15; o.start(); o.stop(audio.currentTime + (ok ? 0.15 : 0.45));
  } catch (e) {}
}
function show(kind, html) {
  const r = $('#result');
  r.className = kind; r.innerHTML = html; r.style.display = 'flex';
  beep(kind === 'ok'); if (navigator.vibrate) navigator.vibrate(kind === 'ok' ? 80 : [120, 60, 120]);
  setTimeout(() => { r.style.display = 'none'; locked = false; }, 2600);
}
function needLogin() { $('#need').hidden = false; $('#main').hidden = true; }

async function handle(text) {
  locked = true;
  try {
    const res = await fetch('qr_api.php?resource=scan', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({token: text})});
    if (res.status === 401) { needLogin(); return; }
    const d = await res.json();
    const who = d.emri ? `<div class="nm">${esc(d.emri)}</div>` : '';
    if (d.ok && d.veprimi === 'hyrje') show('ok', `<div class="big">HYRJE ✓</div>${who}<div class="sm">${esc(d.plani)} · ${d.ditet} ditë të mbetura</div>`);
    else if (d.ok && d.veprimi === 'dalje') show('ok', `<div class="big">DALJE</div>${who}<div class="sm">Qëndroi ${d.minuta} minuta. Mirupafshim!</div>`);
    else show('bad', `<div class="big">${d.veprimi === 'refuzuar' ? 'REFUZUAR' : 'GABIM'}</div>${who}<div class="sm">${esc(d.mesazh || d.error || 'Provo përsëri')}</div>`);
    loadLive();
  } catch (e) { show('bad', '<div class="big">GABIM</div><div class="sm">Lidhja me serverin dështoi.</div>'); }
}
// QR mund të jetë link (nga kamera e telefonit) ose kod i thjeshtë
const extractToken = t => { const m = String(t).match(/SALLA\.\d+\.\d+\.[a-f0-9]{16}/); return m ? m[0] : String(t).trim(); };
function onDetect(text) {
  text = extractToken(text);
  if (locked) return;
  if (text === lastText && Date.now() - lastAt < 6000) return;
  lastText = text; lastAt = Date.now(); handle(text);
}
$('#manualBtn').onclick = () => { const v = $('#manual').value.trim(); if (v) { lastText = ''; onDetect(v); $('#manual').value = ''; } };
$('#manual').onkeydown = e => { if (e.key === 'Enter') $('#manualBtn').click(); };

// Kamera + jsQR
const video = $('#video'), canvas = document.createElement('canvas'), ctx = canvas.getContext('2d', {willReadFrequently: true});
async function startCam() {
  try {
    video.srcObject = await navigator.mediaDevices.getUserMedia({video: {facingMode: {ideal: 'environment'}}, audio: false});
    await video.play(); requestAnimationFrame(tick);
  } catch (e) { $('#camMsg').textContent = 'Kamera nuk u hap (' + (e.name || 'gabim') + '). Përdor fushën manuale ose lejo kamerën.'; }
}
function tick() {
  if (video.readyState >= 2 && !locked && video.videoWidth && window.jsQR) {
    const sc = Math.min(1, 480 / video.videoWidth);
    canvas.width = Math.round(video.videoWidth * sc); canvas.height = Math.round(video.videoHeight * sc);
    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
    const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
    const code = jsQR(img.data, img.width, img.height, {inversionAttempts: 'dontInvert'});
    if (code && code.data) onDetect(code.data);
  }
  setTimeout(() => requestAnimationFrame(tick), 120);
}

// Tani në sallë
async function loadLive() {
  try {
    const res = await fetch('qr_api.php?resource=live');
    if (res.status === 401) { needLogin(); return; }
    const d = await res.json();
    $('#count').textContent = d.brenda.length; $('#sot').textContent = d.sot;
    $('#inside').innerHTML = d.brenda.length ? d.brenda.map(x => `<li>${esc(x.emri)}<span>${x.min} min</span></li>`).join('') : '<li><span>Askush brenda tani</span></li>';
  } catch (e) {}
}
loadLive(); setInterval(loadLive, 4000); startCam();
// Hapur nga linku i QR (p.sh. nga kamera e telefonit): skano menjëherë
if (location.hash.startsWith('#t=')) {
  const t = extractToken(decodeURIComponent(location.hash.slice(3)));
  history.replaceState(null, '', location.pathname + location.search);
  setTimeout(() => onDetect(t), 700);
}
