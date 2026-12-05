<?php
require_once __DIR__ . '/includes/shop_bootstrap.php';

$footerPageConfig = storefront_page_config();
$contactPage = $footerPageConfig['pages']['contact'];
$pageTitle = (string)$contactPage['title'];
$siteName = (string)setting('site_name', 'متجرنا');
$aboutText = trim((string)setting('site_about', ''));
if (in_array($aboutText, ['لوحة إدارة PHP حديثة.', 'Quality products, delivered to your door.'], true)) {
    $aboutText = '';
}
if ($aboutText === '') {
    $aboutText = 'مرحبا بكم في ' . $siteName . '، يسعدنا مساعدتكم والإجابة عن استفساراتكم حول منتجاتنا وطلباتكم.';
}
$contactText = trim((string)$contactPage['content']);
if ($contactText !== '') $aboutText = $contactText;

$phoneDigits = preg_replace('/\D+/', '', (string)setting('whatsapp_number', '')) ?? '';
if (str_starts_with($phoneDigits, '00')) $phoneDigits = substr($phoneDigits, 2);
if (str_starts_with($phoneDigits, '0')) $phoneDigits = '213' . substr($phoneDigits, 1);
elseif (preg_match('/^\d{9}$/', $phoneDigits)) $phoneDigits = '213' . $phoneDigits;
$whatsappUrl = preg_match('/^213\d{9}$/', $phoneDigits)
    ? 'https://wa.me/' . $phoneDigits . '?text=' . rawurlencode('السلام عليكم، أريد الاستفسار عن منتجاتكم.')
    : '';

$facebookUrl = trim((string)setting('facebook_url', ''));
$instagramUrl = trim((string)setting('instagram_url', ''));
$email = trim((string)setting('site_email', ''));
if (in_array(strtolower($email), ['admin@example.com', 'hello@bilalstore.com'], true)) $email = '';
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $email = '';
$hasContact = $whatsappUrl !== '' || $facebookUrl !== '' || $instagramUrl !== '' || $email !== '';

include __DIR__ . '/includes/shop_header.php';
?>
<section class="contact-page section">
  <div class="container">
    <header class="home-section-heading text-center">
      <span class="home-kicker">متجر <?= e($siteName) ?></span>
      <h1><?= e($pageTitle) ?></h1>
      <p><?= e($aboutText) ?></p>
    </header>

    <div class="contact-panel">
      <h2>تواصل معنا</h2>
      <p class="contact-intro">اختر الطريقة المناسبة، وسنسعد بالتواصل معك.</p>

      <?php if (!$hasContact): ?>
        <div class="contact-empty">معلومات التواصل غير متاحة حاليًا.</div>
      <?php else: ?>
        <div class="contact-methods">
          <?php if ($whatsappUrl !== ''): ?>
            <a class="contact-method contact-whatsapp" href="<?= e($whatsappUrl) ?>" target="_blank" rel="noopener noreferrer">
              <span class="contact-method-icon"><i class="bi bi-whatsapp" aria-hidden="true"></i></span>
              <span><strong>الواتساب</strong><small>راسلنا مباشرة عبر واتساب</small></span>
              <i class="bi bi-arrow-up-left contact-arrow" aria-hidden="true"></i>
            </a>
          <?php endif; ?>
          <?php if ($email !== ''): ?>
            <a class="contact-method" href="mailto:<?= e($email) ?>">
              <span class="contact-method-icon"><i class="bi bi-envelope" aria-hidden="true"></i></span>
              <span><strong>البريد الإلكتروني</strong><small dir="ltr"><?= e($email) ?></small></span>
              <i class="bi bi-arrow-up-left contact-arrow" aria-hidden="true"></i>
            </a>
          <?php endif; ?>
        </div>

        <?php if ($facebookUrl !== '' || $instagramUrl !== ''): ?>
          <div class="contact-socials">
            <h3>مواقع التواصل الاجتماعي</h3>
            <div class="contact-social-links">
              <?php if ($facebookUrl !== ''): ?>
                <a class="contact-social contact-facebook" href="<?= e($facebookUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="صفحتنا على فيسبوك">
                  <i class="bi bi-facebook" aria-hidden="true"></i><span>فيسبوك</span>
                </a>
              <?php endif; ?>
              <?php if ($instagramUrl !== ''): ?>
                <a class="contact-social contact-instagram" href="<?= e($instagramUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="صفحتنا على إنستغرام">
                  <i class="bi bi-instagram" aria-hidden="true"></i><span>إنستغرام</span>
                </a>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      <?php endif; ?>

      <a class="btn btn-primary contact-shop-button" href="<?= e(shop_url('shop.php')) ?>">تصفح منتجاتنا</a>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/shop_footer.php'; ?>
