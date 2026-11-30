<?php

declare(strict_types=1);

/**
 * KuryeGO platform kurye — API + muhasebe.
 *
 * Aynı sunucu, farklı domain örneği (canlı):
 *   HızlıGelio → https://hizligelio.com
 *   KuryeGO    → https://kuryego.net  (API: https://kuryego.net/api/v1/)
 *
 * Yerel MAMP:
 *   HızlıGelio → http://localhost:8888/hizligelio
 *   KuryeGO    → http://localhost:8888/kuryego
 */
return [
    'enabled' => true,
    /** true ise gerçek HTTP atılmaz (geliştirme) */
    'mock' => false,
    /**
     * KuryeGO API kökü (domain farklı olsa da yeterli).
     * Canlı: 'https://kuryego.net/api/v1/'
     */
    'base_url' => 'http://localhost:8888/kuryego/api/v1/',
    'timeout' => 25,
    /** api/kuryego_sync.php için isteğe bağlı anahtar (boşsa yalnızca yönetici oturumu) */
    'sync_key' => '',
    /**
     * KuryeGO config/partner.php anahtarı ile aynı.
     * Yönetim panelindeki «KuryeGO'ya bağla» bu anahtarla hesap açar.
     */
    'partner_key' => 'hg-kuryego-local',
    /**
     * true: HG işletme kaydı sırasında KuryeGO isyeri de açılır.
     * KuryeGO admin onayı (pending→active) sonrası kurye çağırma çalışır.
     */
    'register_on_isletme_kayit' => true,
    /** Platform kuryesinin aktif olduğu iller */
    'hizmet_iller' => [
        'BURSA',
    ],
    'bolge_yok_mesaj' => 'İşletmenizin bulunduğu bölgede şu anlık KuryeGO kuryesi bulunmamaktadır. En kısa sürede kurye tedarik edilerek bölgenizde hizmet verilecektir.',
    /**
     * Muhasebe için KuryeGO DB okuma (aynı MySQL sunucusu, ayrı DB).
     */
    'db' => [
        'enabled' => true,
        'host' => '127.0.0.1',
        'port' => '8889',
        'name' => 'kurye_system',
        'user' => 'root',
        'pass' => 'root',
        'charset' => 'utf8mb4',
    ],
];
