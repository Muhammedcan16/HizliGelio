<?php

return [
    'name' => 'HızlıGelio',
    'tagline' => 'Kapına hızlı gelsin',
    'base_url' => '/hizligelio',
    'timezone' => 'Europe/Istanbul',
    'currency' => 'TRY',
    // İşletme muhasebe otomatik kesintileri (teslim siparişler)
    'muhasebe' => [
        'komisyon_orani' => 0.10,      // HızlıGelio sistem komisyonu %10
        'odeme_kesinti_orani' => 0.025, // Ödeme altyapısı kesintisi %2.5
        'kurye_ucreti' => 29.90,        // Sipariş başına kurye ücreti (₺)
        // Platform borç ödemesi (işletme → HızlıGelio)
        'odeme_iban' => 'TR00 0000 0000 0000 0000 0000 00',
        'odeme_alici' => 'HızlıGelio Yazılım',
        'odeme_banka' => 'Örnek Bankası',
        'odeme_aciklama_ornek' => 'HG-{ISLETME_ID} borç ödemesi',
    ],
];
