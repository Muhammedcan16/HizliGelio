<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

$pageTitle = 'Çerez Politikası';
$legalLead = 'Sitemizde kullanılan çerezler, amaçları ve tercihlerinizi nasıl yönetebileceğiniz hakkında bilgi.';
$legalBody = <<<'HTML'
<h2>Çerez nedir?</h2>
<p>Çerezler, web sitesini ziyaret ettiğinizde cihazınıza kaydedilen küçük metin dosyalarıdır. Oturumunuzu sürdürmek, tercihlerinizi hatırlamak ve hizmet kalitesini artırmak için kullanılır.</p>

<h2>HızlıGelio’da kullandığımız çerez türleri</h2>
<ul>
    <li><strong>Zorunlu çerezler:</strong> Giriş oturumu, sepet ve güvenlik (CSRF) için gereklidir. Kapatılamaz.</li>
    <li><strong>İşlevsel çerezler:</strong> Teslimat adresi tercihi, teşvik bandının kapatılması gibi deneyim ayarlarını saklar.</li>
    <li><strong>Analitik çerezler:</strong> Sayfa performansını ve kullanım istatistiklerini anonim olarak ölçmek için kullanılabilir.</li>
</ul>

<h2>Saklama süresi</h2>
<p>Oturum çerezleri tarayıcı kapanınca silinir. Tercih çerezleri en fazla 12 ay saklanır. Analitik çerezlerin süresi sağlayıcı politikasına göre değişebilir.</p>

<h2>Çerezleri yönetme</h2>
<p>Tarayıcı ayarlarından çerezleri silebilir veya engelleyebilirsiniz. Zorunlu çerezler engellenirse sepet, giriş ve sipariş işlemleri çalışmayabilir.</p>

<h2>İletişim</h2>
<p>Çerez politikası hakkında sorularınız için: <a href="mailto:kvkk@hizligelio.test">kvkk@hizligelio.test</a></p>
<p><em>Son güncelleme: 18 Eylül 2026</em></p>
HTML;

require __DIR__ . '/../../includes/legal_layout.php';
