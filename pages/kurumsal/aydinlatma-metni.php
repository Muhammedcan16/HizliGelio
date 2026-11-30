<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

$pageTitle = 'Aydınlatma Metni';
$legalLead = '6698 sayılı Kişisel Verilerin Korunması Kanunu (KVKK) kapsamında aydınlatma metni.';
$legalBody = <<<'HTML'
<h2>Veri sorumlusu</h2>
<p>HızlıGelio markası altında hizmet veren Meridya; kişisel verilerinizin işlenmesinden sorumlu veri sorumlusudur.</p>

<h2>İşlenen kişisel veriler</h2>
<ul>
    <li>Kimlik ve iletişim: ad soyad, e-posta, telefon</li>
    <li>Adres: il, ilçe, mahalle, adres detayı, takma ad</li>
    <li>Sipariş ve işlem: sipariş içeriği, tutar, durum, notlar</li>
    <li>Ödeme: kart sahibi adı, son 4 hane, SKT (CVV saklanmaz)</li>
    <li>Teknik: oturum, IP/cihaz bilgisi (güvenlik amaçlı)</li>
</ul>

<h2>İşleme amaçları</h2>
<ul>
    <li>Siparişin alınması, iletilmesi ve teslimatı</li>
    <li>Hesap yönetimi, adres ve kart tercihleri</li>
    <li>Müşteri destek süreçleri</li>
    <li>Yasal yükümlülüklerin yerine getirilmesi</li>
    <li>Güvenlik ve dolandırıcılık önleme</li>
</ul>

<h2>Hukuki sebepler</h2>
<p>Veriler; sözleşmenin kurulması/ifası, hukuki yükümlülük, meşru menfaat ve gerektiğinde açık rıza hukuki sebeplerine dayanılarak işlenir.</p>

<h2>Aktarım</h2>
<p>Verileriniz; siparişin yerine getirilmesi için ilgili işletmeye, ödeme altyapısı ve yasal mercilere (zorunlu hallerde) aktarılabilir. Yurt dışına aktarım yapılacaksa mevzuata uygun güvenceler sağlanır.</p>

<h2>Haklarınız</h2>
<p>KVKK m.11 kapsamında; verilerinizin işlenip işlenmediğini öğrenme, düzeltme, silme/yok etme talep etme, itiraz etme haklarına sahipsiniz. Başvuru: <a href="mailto:kvkk@hizligelio.test">kvkk@hizligelio.test</a></p>
<p><em>Son güncelleme: 18 Eylül 2026</em></p>
HTML;

require __DIR__ . '/../../includes/legal_layout.php';
