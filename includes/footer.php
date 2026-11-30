</div>
</main>
<footer class="site-footer">
    <div class="container">
        <div class="footer-inner">
            <div class="footer-brand">
                <a class="footer-logo" href="<?= e(url('/')) ?>" aria-label="<?= e(app_config('name')) ?>">
                    <img
                        src="<?= e(url('/assets/img/hizligelio-logo.png')) ?>"
                        alt="<?= e(app_config('name')) ?>"
                        width="150"
                        height="43"
                        loading="lazy"
                    >
                </a>
                <span class="footer-partner">
                    <img src="<?= e(url('/assets/img/meridya.png')) ?>" alt="Meridya" width="140" height="36" loading="lazy">
                </span>
            </div>

            <nav class="footer-links" aria-label="Kurumsal bağlantılar">
                <ul>
                    <li><a href="<?= e(url('/pages/kurumsal/yardim-merkezi.php')) ?>">Yardım Merkezi</a></li>
                    <li><a href="<?= e(url('/pages/kurumsal/cerez-politikasi.php')) ?>">Çerez Politikası</a></li>
                    <li><a href="<?= e(url('/pages/kurumsal/kurumsal.php')) ?>">Kurumsal Site</a></li>
                    <li><a href="<?= e(url('/pages/kurumsal/bilgi-toplumu-hizmetleri.php')) ?>">Bilgi Toplumu Hizmetleri</a></li>
                </ul>
                <ul>
                    <li><a href="<?= e(url('/pages/kurumsal/kullanim-kosullari.php')) ?>">Kullanım Koşulları</a></li>
                    <li><a href="<?= e(url('/pages/kurumsal/iletisim.php')) ?>">İletişim</a></li>
                    <li><a href="<?= e(url('/pages/kurumsal/aydinlatma-metni.php')) ?>">Aydınlatma Metni</a></li>
                    <li><a href="<?= e(url('/pages/kurumsal/uygulama-indir.php')) ?>">HızlıGelio app indir</a></li>
                </ul>
                <ul>
                    <li><a href="<?= e(url('/pages/kurumsal/sss.php')) ?>">S.S.S. ve İşlem Rehberi</a></li>
                    <li><a href="<?= e(url('/pages/auth/isletme_kayit.php')) ?>">İş Ortağımız Olun</a></li>
                    <li><a href="<?= e(url('/pages/kurumsal/gizlilik-politikasi.php')) ?>">Kişisel Verilerin Korunması ve Gizlilik Politikası</a></li>
                    <li><a href="<?= e(url('/pages/kurumsal/sehirler.php')) ?>">Türkiye'deki tüm şehirler</a></li>
                </ul>
            </nav>

            <div class="footer-badges">
                <span class="footer-badges__label">Güvenli ödeme</span>
                <a class="footer-badge footer-badge--paytr" href="https://www.paytr.com" target="_blank" rel="noopener noreferrer" title="PayTR Güvenli Ödeme">
                    <img src="<?= e(url('/assets/img/paytr.png')) ?>" alt="PayTR Güvenli Ödeme" width="140" height="40" loading="lazy">
                </a>
            </div>
        </div>
    </div>
</footer>
<?php require __DIR__ . '/login_modal.php'; ?>
<?php require __DIR__ . '/settings_modal.php'; ?>
<?php require __DIR__ . '/wheel_modal.php'; ?>
<script src="<?= e(url('/assets/js/app.js')) ?>"></script>
</body>
</html>
