<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

$pageTitle = 'Yardım Merkezi';
$legalLead = 'Sipariş, ödeme, teslimat ve hesap konularında hızlı destek.';
$legalBody = <<<'HTML'
<h2>Nasıl yardımcı olabiliriz?</h2>
<p>HızlıGelio Yardım Merkezi; sipariş takibi, adres ve ödeme sorunları, iade/iptal ve hesap güvenliği konularında rehberlik sunar.</p>

<h2>Sık kullanılan işlemler</h2>
<ul>
    <li><strong>Siparişimi nereden görürüm?</strong> Giriş yaptıktan sonra profil menüsünden <em>Siparişlerim</em> sayfasına gidin.</li>
    <li><strong>Adresimi nasıl güncellerim?</strong> Profil → Ayarlar → Adresler sekmesinden yeni adres ekleyebilir veya varsayılan adresi değiştirebilirsiniz.</li>
    <li><strong>Kartımı nasıl silerim?</strong> Ayarlar → Kartlar sekmesinden kayıtlı kartı silebilirsiniz. CVV bilgisi sistemde saklanmaz.</li>
    <li><strong>Başka işletmeden ürün ekleyemiyorum.</strong> Aynı anda yalnızca bir işletmeden sipariş verilebilir. Mevcut sepeti tamamlayın veya temizleyin.</li>
</ul>

<h2>Destek kanalları</h2>
<p>Çalışma saatleri: Hafta içi 09:00–22:00, hafta sonu 10:00–20:00.</p>
<ul>
    <li>E-posta: <a href="mailto:destek@hizligelio.test">destek@hizligelio.test</a></li>
    <li>Telefon: 0850 000 00 00</li>
    <li>Uygulama içi: Ayarlar → Destek talebi oluştur</li>
</ul>

<h2>Acil teslimat sorunları</h2>
<p>Siparişiniz “Yolda” durumundayken gecikme yaşıyorsanız Siparişlerim sayfasındaki sipariş numarasını destek ekibine iletin. İşletme ve kurye tarafı birlikte kontrol edilir.</p>
HTML;

require __DIR__ . '/../../includes/legal_layout.php';
