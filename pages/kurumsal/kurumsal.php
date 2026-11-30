<?php

declare(strict_types=1);

require_once __DIR__ . '/../../includes/bootstrap.php';

$pageTitle = 'Kurumsal Site';
$legalLead = 'HızlıGelio; Meridya bünyesinde geliştirilen hızlı teslimat pazaryeridir.';
$isletmeKayitUrl = e(url('/pages/auth/isletme_kayit.php'));
$legalBody = <<<HTML
<h2>Hakkımızda</h2>
<p>HızlıGelio, kullanıcıları mahallesindeki restoran, market ve yerel işletmelerle buluşturan bir sipariş platformudur. Amacımız; güvenli ödeme, şeffaf sipariş takibi ve işletmeler için kolay yönetim paneli sunmaktır.</p>

<h2>Vizyon</h2>
<p>Türkiye’de her mahallede erişilebilir, hızlı ve güvenilir dijital sipariş deneyimi oluşturmak.</p>

<h2>Misyon</h2>
<ul>
    <li>Son kullanıcıya sade arayüz ve net teslimat bilgisi sağlamak</li>
    <li>İşletmelere menü, stok, sipariş ve puan yönetimini tek panelden sunmak</li>
    <li>Veri güvenliği ve gizlilik ilkelerine uygun hizmet vermek</li>
</ul>

<h2>Şirket bilgisi</h2>
<ul>
    <li><strong>Marka:</strong> HızlıGelio</li>
    <li><strong>Sahibi:</strong> Meridya</li>
    <li><strong>Merkez:</strong> Bursa, Türkiye</li>
    <li><strong>E-posta:</strong> <a href="mailto:kurumsal@hizligelio.test">kurumsal@hizligelio.test</a></li>
</ul>

<h2>İş ortaklığı</h2>
<p>İşletmenizi HızlıGelio’ya eklemek için <a href="{$isletmeKayitUrl}">İş Ortağımız Olun</a> sayfasından kayıt oluşturabilirsiniz.</p>
HTML;

require __DIR__ . '/../../includes/legal_layout.php';
