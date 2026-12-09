<?php page_head($title, $csrf) ?>
<body class="scanner">
<header class="top">
  <a class="brand" href="/admin/dashboard"><img src="/icons/mark.svg" alt="" width="30" height="30"><span>Skaneri QR</span></a>
  <a class="btn on-dark" href="/admin/dashboard"><?= icon('back') ?>Paneli</a>
</header>

<main class="scan-grid">
  <section aria-label="Kamera">
    <div class="cam">
      <video id="video" autoplay muted playsinline></video>
      <div class="cam-frame" aria-hidden="true"></div>
      <p class="cam-msg" id="camMsg">Duke hapur kamerën…</p>
      <div class="cam-result" id="result" role="status" aria-live="assertive" hidden></div>
    </div>
    <form class="scan-manual" id="manual">
      <label for="code">Nuk lexohet? Shkruaj kodin me dorë</label>
      <div><input id="code" name="code" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="SALLA.…"><button class="btn primary">Dërgo</button></div>
    </form>
  </section>
  <section class="scan-live" aria-label="Tani në sallë">
    <p class="scan-count"><b id="count">–</b> tani në sallë</p>
    <p class="scan-today"><span id="today">–</span> hyrje sot</p>
    <ul id="inside"></ul>
  </section>
</main>

<script src="/vendor/jsQR.js" defer></script>
<script type="module" src="/js/scanner.js"></script>
</body>
</html>
