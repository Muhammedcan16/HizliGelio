<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

if (isset($_GET['sayac'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'isletme' => (int) $pdo->query('SELECT COUNT(*) FROM isletmeler')->fetchColumn(),
        'musteri' => (int) $pdo->query("SELECT COUNT(*) FROM kullanicilar WHERE rol = 'musteri'")->fetchColumn(),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (is_logged_in()) {
    $u = current_user();
    if (($u['rol'] ?? '') === 'yonetici') {
        redirect('/pages/yonetim/index.php');
    }
    redirect(role_home((string) ($u['rol'] ?? 'musteri')));
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $login = trim((string) ($_POST['login'] ?? ''));
    $sifre = (string) ($_POST['sifre'] ?? '');

    $stmt = $pdo->prepare(
        'SELECT * FROM kullanicilar WHERE (email = ? OR telefon = ?) AND rol = ? LIMIT 1'
    );
    $stmt->execute([$login, $login, 'yonetici']);
    $user = $stmt->fetch();

    if ($user && password_verify($sifre, $user['sifre'])) {
        login_user($user);
        flash('success', 'Yönetim paneline hoş geldin.');
        redirect('/pages/yonetim/index.php');
    }
    $error = 'E-posta/telefon veya şifre hatalı.';
}

$isletmeSayisi = (int) $pdo->query('SELECT COUNT(*) FROM isletmeler')->fetchColumn();
$musteriSayisi = (int) $pdo->query("SELECT COUNT(*) FROM kullanicilar WHERE rol = 'musteri'")->fetchColumn();
$logoRows = $pdo->query('SELECT id, isletme_adi, logo FROM isletmeler ORDER BY id ASC')->fetchAll();
$girisLogolari = [];
foreach ($logoRows as $row) {
    $girisLogolari[] = [
        'ad' => (string) $row['isletme_adi'],
        'src' => isletme_logo_url((int) $row['id'], $row['logo'] ?? null),
    ];
}
$girisLogoJson = json_encode(
    $girisLogolari,
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
);

$pageTitle = 'Yönetim Girişi';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> · <?= e(app_config('name')) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(url('/assets/css/style.css')) ?>">
</head>
<body class="layout-yonetim-login">
<div class="adm-login">
    <aside class="adm-login__hero">
        <div class="adm-login__floats" id="admFloats" aria-hidden="true"></div>
        <div class="adm-login__hero-inner">
            <img
                class="adm-login__logo"
                src="<?= e(url('/assets/img/hizligelio-logo.png')) ?>"
                alt="<?= e(app_config('name')) ?>"
                width="240"
                height="56"
            >
            <h1 class="adm-login__title">
                <span><em>Yönetim</em></span>
                <span><em>Paneli</em></span>
            </h1>
        </div>
        <div class="adm-login__stage">
            <div class="adm-login__stats">
                <p><strong data-sayac="isletme"><?= $isletmeSayisi ?></strong><span>işletme</span></p>
                <p><strong data-sayac="musteri"><?= $musteriSayisi ?></strong><span>müşteri</span></p>
            </div>
        </div>
    </aside>

    <main class="adm-login__panel">
        <div class="adm-login__card">
            <header class="adm-login__card-head">
                <strong>Yönetim Paneli</strong>
                <p>Devam etmek için giriş yap</p>
            </header>

            <?php if ($error): ?>
                <div class="alert alert-error adm-login__error"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="post" class="adm-login__form">
                <?= csrf_field() ?>
                <div class="form-group">
                    <label for="login">E-posta veya telefon</label>
                    <input
                        class="crm-input"
                        type="text"
                        id="login"
                        name="login"
                        required
                        autocomplete="username"
                        placeholder="yonetici@hizligelio.test"
                        value="<?= e((string) ($_POST['login'] ?? '')) ?>"
                    >
                </div>
                <div class="form-group">
                    <label for="sifre">Şifre</label>
                    <input
                        class="crm-input"
                        type="password"
                        id="sifre"
                        name="sifre"
                        required
                        autocomplete="current-password"
                        placeholder="••••••••"
                    >
                </div>
                <button class="btn btn-primary btn-block adm-login__submit" type="submit">Panele gir</button>
            </form>

            <p class="adm-login__demo">Demo · yonetici@hizligelio.test · 123456</p>
        </div>
    </main>
</div>
<script>
(function () {
  var logos = <?= $girisLogoJson ?: '[]' ?>;
  var layer = document.getElementById('admFloats');

  function spawn() {
    if (!layer || !logos.length) return;
    var logo = logos[Math.floor(Math.random() * logos.length)];
    var el = document.createElement('img');
    el.className = 'adm-login__float';
    el.src = logo.src;
    el.alt = '';
    el.style.left = (6 + Math.random() * 78) + '%';
    el.style.top = (38 + Math.random() * 50) + '%';
    layer.appendChild(el);
    requestAnimationFrame(function () {
      el.classList.add('is-in');
    });
    window.setTimeout(function () {
      el.classList.add('is-out');
      window.setTimeout(function () {
        el.remove();
      }, 450);
    }, 3000);
  }

  if (logos.length) {
    spawn();
    window.setInterval(spawn, 1100);
  }

  function sayaciYaz(node, to) {
    var from = parseInt(node.textContent, 10);
    if (!isFinite(from)) from = 0;
    to = parseInt(to, 10) || 0;
    if (from === to) return;
    var start = performance.now();
    function tick(now) {
      var t = Math.min(1, (now - start) / 700);
      var eased = 1 - Math.pow(1 - t, 3);
      node.textContent = String(Math.round(from + (to - from) * eased));
      if (t < 1) requestAnimationFrame(tick);
    }
    requestAnimationFrame(tick);
    node.classList.remove('is-tick');
    void node.offsetWidth;
    node.classList.add('is-tick');
  }

  document.querySelectorAll('[data-sayac]').forEach(function (node) {
    var hedef = node.textContent;
    node.textContent = '0';
    sayaciYaz(node, hedef);
  });

  function sayaclariGuncelle() {
    fetch(location.pathname + '?sayac=1', { headers: { 'Accept': 'application/json' } })
      .then(function (res) { return res.ok ? res.json() : null; })
      .then(function (data) {
        if (!data) return;
        document.querySelectorAll('[data-sayac]').forEach(function (node) {
          var key = node.getAttribute('data-sayac');
          if (data[key] === undefined) return;
          sayaciYaz(node, data[key]);
        });
      })
      .catch(function () {});
  }

  window.setInterval(sayaclariGuncelle, 8000);
})();
</script>
</body>
</html>
