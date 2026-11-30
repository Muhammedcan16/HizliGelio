<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

$pageTitle = 'HızlıGelio App İndir';
$legalLead = 'Mobil uygulamamız yakında. Şimdilik web üzerinden sipariş verebilirsiniz.';
$legalBody = <<<'HTML'
<h2>Web’den hemen sipariş ver</h2>
<p>HızlıGelio mobil uygulaması geliştirme aşamasındadır. Tüm özellikler tarayıcı üzerinden kullanılabilir: işletme keşfi, menü, sepet, ödeme ve sipariş takibi.</p>

<h2>Yakında gelecek</h2>
<ul>
    <li>iOS App Store sürümü</li>
    <li>Android Google Play sürümü</li>
    <li>Anlık sipariş bildirimi ve kurye konumu</li>
</ul>

<h2>Ön kayıt</h2>
<p>Uygulama yayınlandığında haber almak için e-posta bırakın: <a href="mailto:app@hizligelio.test">app@hizligelio.test</a></p>

<h2>Telefonunuza kısayol ekleyin</h2>
<ol>
    <li>Tarayıcıda HızlıGelio’yu açın</li>
    <li>Paylaş / Menü → <em>Ana Ekrana Ekle</em></li>
    <li>Uygulama benzeri hızlı erişim kazanın</li>
</ol>
HTML;

require __DIR__ . '/../../includes/legal_layout.php';
