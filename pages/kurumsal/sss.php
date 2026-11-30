<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

$pageTitle = 'S.S.S. ve İşlem Rehberi';
$legalLead = 'Sık sorulan sorular ve adım adım işlem rehberi.';
$legalBody = <<<'HTML'
<h2>Sık sorulan sorular</h2>

<h3>Üye olmadan bakabilir miyim?</h3>
<p>Evet. İşletmeleri ve menüleri misafir olarak inceleyebilirsiniz. Sepete ekleme ve sipariş için giriş gerekir.</p>

<h3>Neden iki işletmeden aynı anda sipariş veremiyorum?</h3>
<p>Teslimat ve ödeme süreçlerini sade tutmak için sepet tek işletmeye bağlıdır. Önce mevcut siparişi tamamlayın veya sepeti temizleyin.</p>

<h3>Yorum ve yıldız ne zaman yazılır?</h3>
<p>Sipariş “Teslim edildi” olduktan sonra Siparişlerim sayfasından 1–5 yıldız ve isteğe bağlı yorum bırakabilirsiniz.</p>

<h3>Kart bilgilerim güvende mi?</h3>
<p>CVV saklanmaz. Kayıtlı kartlarda yalnızca son 4 hane, son kullanma tarihi ve kart sahibi adı tutulur.</p>

<h2>İşlem rehberi</h2>
<ol>
    <li>Ana sayfadan işletme seçin veya kategori/filtre kullanın.</li>
    <li>Menüden ürünü açın, seçenekleri işaretleyin, sepete ekleyin.</li>
    <li>Sepette adres ve ödeme bilgisini girin / seçin.</li>
    <li>Siparişi onaylayın; durumu Siparişlerim’den takip edin.</li>
</ol>

<h2>İşletme paneli (iş ortakları)</h2>
<ol>
    <li>İşletme hesabıyla giriş yapın.</li>
    <li>Menü / Ürünler’den ürün, fiyat, stok, sıra ve görsel yönetin.</li>
    <li>Siparişler sayfasından durumu takip edin; <strong>Yolda</strong> ve <strong>Teslim</strong> kurye işlemleriyle güncellenir.</li>
</ol>
HTML;

require __DIR__ . '/../../includes/legal_layout.php';
