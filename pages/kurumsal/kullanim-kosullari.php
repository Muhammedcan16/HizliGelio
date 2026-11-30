<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

$pageTitle = 'Kullanım Koşulları';
$legalLead = 'HızlıGelio platformunu kullanarak aşağıdaki koşulları kabul etmiş sayılırsınız.';
$legalBody = <<<'HTML'
<h2>1. Taraflar</h2>
<p>Bu koşullar; HızlıGelio’yu işleten Meridya ile platformu kullanan müşteri veya işletme arasında geçerlidir.</p>

<h2>2. Hizmetin kapsamı</h2>
<p>Platform; işletmelerin menülerini listelemesine, kullanıcıların sipariş vermesine ve sipariş durumunu takip etmesine olanak sağlar. Teslimat fiilen işletme veya anlaşmalı kurye tarafından gerçekleştirilir.</p>

<h2>3. Hesap sorumluluğu</h2>
<ul>
    <li>Hesap bilgilerinizin gizliliğinden siz sorumlusunuz.</li>
    <li>18 yaşından küçükler veli/vasi onayı olmadan sipariş veremez.</li>
    <li>Sahte bilgi, kötüye kullanım veya dolandırıcılık şüphesinde hesap askıya alınabilir.</li>
</ul>

<h2>4. Sipariş ve ödeme</h2>
<p>Sipariş, ödeme onayı sonrası işletmeye iletilir. Fiyatlar işletme paneli üzerinden belirlenir. Aynı anda yalnızca bir işletmeden sepet oluşturulabilir.</p>

<h2>5. İptal ve iade</h2>
<p>Hazırlık başlamadan önce iptal talepleri destek üzerinden değerlendirilir. Gıda ürünlerinde iade, ürünün niteliğine ve mevzuata göre sınırlı olabilir.</p>

<h2>6. Fikri mülkiyet</h2>
<p>HızlıGelio markası, arayüz ve içerikler Meridya’ya aittir. İzinsiz kopyalama ve ticari kullanım yasaktır.</p>

<h2>7. Sorumluluk sınırı</h2>
<p>Platform; işletmenin ürün kalitesi, alerjen bilgisi ve gecikmelerinden doğan dolaylı zararlardan, kanunen zorunlu haller dışında sorumlu tutulamaz.</p>

<h2>8. Değişiklikler</h2>
<p>Koşullar güncellenebilir. Güncel metin bu sayfada yayınlanır.</p>
<p><em>Son güncelleme: 18 Eylül 2026</em></p>
HTML;

require __DIR__ . '/../../includes/legal_layout.php';
