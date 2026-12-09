<?php page_head($title, $csrf) ?>
<body class="app">
<a class="skip" href="#view">Kalo te përmbajtja</a>

<aside class="side" id="side">
  <a class="brand" href="#dashboard"><img src="/icons/mark.svg" alt="" width="34" height="34"><span>Salla<br>Sportive</span></a>
  <nav aria-label="Menuja kryesore">
    <a href="#dashboard"><?= icon('gauge') ?>Paneli</a>
    <a href="#members"><?= icon('users') ?>Anëtarët</a>
    <a href="#attendance"><?= icon('door') ?>Hyrjet</a>
    <a href="#payments"><?= icon('wallet') ?>Pagesat</a>
    <a href="#trainers"><?= icon('dumbbell') ?>Trajnerët</a>
    <a href="#plans"><?= icon('tag') ?>Planet</a>
    <a href="/admin/scanner"><?= icon('scan') ?>Skaneri QR</a>
  </nav>
  <div class="side-foot">
    <a href="#account"><?= icon('user') ?><span><?= e($user['name']) ?></span></a>
    <button type="button" data-logout><?= icon('logout') ?>Dil</button>
  </div>
</aside>
<div class="scrim" id="scrim" hidden></div>

<main class="main" id="view" tabindex="-1"></main>

<nav class="tabbar" aria-label="Menuja e shpejtë">
  <a href="#dashboard"><?= icon('gauge') ?>Paneli</a>
  <a href="#members"><?= icon('users') ?>Anëtarët</a>
  <a href="#attendance"><?= icon('door') ?>Hyrjet</a>
  <a href="#payments"><?= icon('wallet') ?>Pagesat</a>
  <button type="button" id="more" aria-expanded="false" aria-controls="side"><?= icon('menu') ?>Më shumë</button>
</nav>

<noscript>Ky aplikacion ka nevojë për JavaScript.</noscript>
<script type="module" src="/js/admin/main.js"></script>
</body>
</html>
