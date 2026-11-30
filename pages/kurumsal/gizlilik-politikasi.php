<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

$pageTitle = 'Kişisel Verilerin Korunması ve Gizlilik Politikası';
$legalLead = 'Gizlilik taahhüdümüz ve kişisel verilerin korunmasına ilişkin politikamız.';
$legalBody = <<<'HTML'
<h2>Gizlilik ilkesi</h2>
<p>HızlıGelio; kullanıcı verilerini yalnızca hizmetin sunulması, iyileştirilmesi ve yasal yükümlülükler kapsamında işler. Verilerinizi izinsiz üçüncü taraflara satmayız.</p>

<h2>Topladığımız veriler</h2>
<ul>
    <li>Hesap ve iletişim bilgileri</li>
    <li>Teslimat adresleri ve sipariş geçmişi</li>
    <li>Kayıtlı kart maskesi (son 4 hane)</li>
    <li>Destek yazışmaları</li>
</ul>

<h2>Güvenlik önlemleri</h2>
<ul>
    <li>Şifreler hash’lenerek saklanır</li>
    <li>Oturum ve CSRF koruması uygulanır</li>
    <li>Kart CVV bilgisi saklanmaz</li>
    <li>Erişim yetkileri rol bazlıdır (müşteri / işletme)</li>
</ul>

<h2>Saklama süresi</h2>
<p>Veriler; hesabınız aktif olduğu sürece ve ilgili mevzuattaki zamanaşımı süreleri boyunca saklanır. Hesap silme taleplerinde yasal zorunluluklar saklı kalmak kaydıyla silme/anonimleştirme yapılır.</p>

<h2>Çocukların gizliliği</h2>
<p>Hizmet 18 yaş altına yönelik değildir. Yanlışlıkla veri toplandığını düşünüyorsanız bize bildirin.</p>

<h2>Başvuru</h2>
<p>Gizlilik ve KVKK talepleri: <a href="mailto:kvkk@hizligelio.test">kvkk@hizligelio.test</a></p>
<p>Ayrıca <a href="aydinlatma-metni.php">Aydınlatma Metni</a> sayfasını inceleyebilirsiniz.</p>
<p><em>Son güncelleme: 18 Eylül 2026</em></p>
HTML;

require __DIR__ . '/../../includes/legal_layout.php';
