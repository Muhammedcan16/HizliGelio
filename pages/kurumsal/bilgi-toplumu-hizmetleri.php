<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

$pageTitle = 'Bilgi Toplumu Hizmetleri';
$legalLead = '5651 sayılı Kanun ve ilgili mevzuat kapsamında bilgilendirme.';
$legalBody = <<<'HTML'
<h2>Hizmet sağlayıcı</h2>
<ul>
    <li><strong>Ticari unvan:</strong> Meridya (HızlıGelio markası)</li>
    <li><strong>Merkez adres:</strong> Bursa / Türkiye</li>
    <li><strong>E-posta:</strong> <a href="mailto:info@hizligelio.test">info@hizligelio.test</a></li>
    <li><strong>Telefon:</strong> 0850 000 00 00</li>
</ul>

<h2>Hizmetin konusu</h2>
<p>HızlıGelio; gıda ve market ürünlerinin çevrim içi sipariş edilmesi, ödeme alınması ve teslimat sürecinin dijital olarak yönetilmesine aracılık eden bir bilgi toplumu hizmetidir.</p>

<h2>Kullanıcı yükümlülükleri</h2>
<ul>
    <li>Doğru ve güncel hesap bilgisi sağlamak</li>
    <li>Platformu yasalara aykırı amaçlarla kullanmamak</li>
    <li>Başkalarının haklarına zarar verecek içerik ve işlemlerden kaçınmak</li>
</ul>

<h2>Bildirim ve şikâyet</h2>
<p>Yasadışı içerik veya hizmete ilişkin şikâyetlerinizi <a href="mailto:hukuk@hizligelio.test">hukuk@hizligelio.test</a> adresine iletebilirsiniz. Başvurular makul sürede incelenir.</p>
HTML;

require __DIR__ . '/../../includes/legal_layout.php';
