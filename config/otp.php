<?php

/**
 * Doğrulama (OTP) ayarları
 *
 * ÜCRETSİZ / GELİŞTİRME:
 * - email.driver = 'log'  → kod storage/otp.log + ekranda (dev_show_code)
 * - sms.driver   = 'log'  → SMS gerçekten gitmez, kod loglanır
 *
 * ÜCRETSİZ e-posta (günlük limitli):
 * - Brevo / SendGrid / Resend / Gmail App Password → email.driver = 'smtp'
 *
 * SMS ücretsiz gerçek gönderim pratikte yok (Twilio trial kredi biter).
 * Türkiye için Netgsm/İleti Merkezi ücretli; hazır sürücü: 'netgsm'
 */
return [
    // Geliştirme: false → kod istemeden doğrudan giriş/kayıt
    // Canlıda true yapıp e-posta/SMS sürücülerini ayarla
    'enabled' => false,

    'code_length' => 6,
    'ttl_seconds' => 300,
    'resend_seconds' => 60,
    'max_attempts' => 5,
    // Geliştirmede kodu arayüzde göster (production'da false yap)
    'dev_show_code' => true,

    'email' => [
        'driver' => 'log', // log | smtp | mail
        'from_address' => 'noreply@hizligelio.local',
        'from_name' => 'HızlıGelio',
        'subject' => 'Doğrulama kodun',
        'smtp' => [
            'host' => 'smtp.gmail.com',
            'port' => 587,
            'encryption' => 'tls', // tls | ssl | ''
            'username' => '',
            'password' => '',
        ],
    ],

    'sms' => [
        'driver' => 'log', // log | netgsm
        'sender' => 'HIZLIGELIO',
        'netgsm' => [
            'usercode' => '',
            'password' => '',
            'msgheader' => 'HIZLIGELIO',
            'endpoint' => 'https://api.netgsm.com.tr/sms/send/get',
        ],
    ],
];
