<?php page_head($title, $csrf) ?>
<body class="client">
<a class="skip" href="#view">Kalo te përmbajtja</a>

<header class="top">
  <a class="brand" href="#overview"><img src="/icons/mark.svg" alt="" width="30" height="30"><span>Salla Sportive</span></a>
  <nav class="top-nav" aria-label="Menuja kryesore">
    <a href="#overview"><?= icon('gauge') ?>Kreu</a>
    <a href="#qr"><?= icon('qr') ?>Kodi im</a>
    <a href="#payments"><?= icon('wallet') ?>Pagesat</a>
    <a href="#visits"><?= icon('door') ?>Vizitat</a>
    <a href="#account"><?= icon('user') ?>Llogaria</a>
  </nav>
  <button type="button" class="top-out" data-logout><?= icon('logout') ?><span>Dil</span></button>
</header>

<main class="client-main" id="view" tabindex="-1"></main>

<noscript>Ky aplikacion ka nevojë për JavaScript.</noscript>
<script src="/vendor/qrcode.js" defer></script>
<script type="module" src="/js/client.js"></script>
</body>
</html>
