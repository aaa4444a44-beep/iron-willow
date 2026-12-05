<?php
require_once __DIR__ . '/includes/auth.php';
require_once ROOT_PATH . '/includes/google_oauth.php';
require_role('admin');

$pageTitle = admin_t('Google sign-in', 'تسجيل الدخول بجوجل');
$error = '';
$notice = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? 'save');

    if ($action === 'test') {
        $response = google_oauth_http_get(GOOGLE_OAUTH_CERTS_URL);
        if ($response['status'] === 200 && json_decode($response['body'], true)) {
            flash('success', admin_t('The server can reach Google successfully.', 'الخادم يستطيع الاتصال بجوجل بنجاح.'));
        } else {
            flash('warning', admin_t('The server could not reach Google. Ask the host to allow outbound HTTPS (port 443).', 'تعذر وصول الخادم إلى جوجل. اطلب من المستضيف السماح بالاتصالات الصادرة على المنفذ 443.'));
        }
        admin_redirect('google_login.php');
    }

    $clientId = trim((string)($_POST['google_client_id'] ?? ''));
    $clientSecret = trim((string)($_POST['google_client_secret'] ?? ''));
    $redirectUri = trim((string)($_POST['google_redirect_uri'] ?? ''));

    if ($clientId !== '' && !preg_match('/^[0-9A-Za-z\-_]{10,}\.apps\.googleusercontent\.com$/', $clientId)) {
        $error = admin_t('The Client ID must end with .apps.googleusercontent.com', 'يجب أن ينتهي Client ID بـ .apps.googleusercontent.com');
    } elseif ($redirectUri !== '' && !preg_match('#^https://[^/\s]+/\S*$#', $redirectUri)) {
        $error = admin_t('The redirect URI must be a full https:// link.', 'يجب أن يكون رابط الإرجاع رابطًا كاملًا يبدأ بـ https://');
    } else {
        try {
            merchant_platform_save_setting('google_client_id', $clientId);
            if ($clientSecret !== '') {
                merchant_platform_save_setting('google_client_secret', $clientSecret);
            }
            merchant_platform_save_setting('google_redirect_uri', $redirectUri);
            flash('success', admin_t('Google sign-in settings saved.', 'تم حفظ إعدادات تسجيل الدخول بجوجل.'));
            admin_redirect('google_login.php');
        } catch (Throwable $e) {
            $error = admin_t('Could not save. Import sql/merchant_saas_migration.sql first.', 'تعذر الحفظ. استورد sql/merchant_saas_migration.sql أولًا.');
        }
    }
}

$clientId = google_oauth_setting('google_client_id');
$clientSecret = google_oauth_setting('google_client_secret');
$redirectOverride = google_oauth_setting('google_redirect_uri');
$redirectUri = google_oauth_redirect_uri();
$configured = google_oauth_configured();

include __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h2 class="h4 mb-1"><span class="ap-gmark"><span class="b">G</span><span class="r">o</span><span class="y">o</span><span class="b">g</span><span class="g">l</span><span class="r">e</span></span> <?= admin_t('Google sign-in (OAuth 2.0)', 'تسجيل الدخول بجوجل (OAuth 2.0)') ?></h2>
    <p class="text-muted mb-0"><?= admin_t('Same method as the DNSHE client area: the visitor is redirected to Google, then returns to your store.', 'نفس طريقة موقع DNSHE: يُحوَّل الزائر إلى جوجل ثم يعود إلى متجرك.') ?></p>
  </div>
  <span class="badge <?= $configured ? 'text-bg-success' : 'text-bg-secondary' ?> fs-6">
    <?= $configured ? admin_t('Active', 'مُفعّل') : admin_t('Not configured', 'غير مُفعّل') ?>
  </span>
</div>

<?php if ($error): ?><div class="alert alert-warning"><?= e($error) ?></div><?php endif; ?>

<div class="card mb-3">
  <div class="card-body">
    <h3 class="h6"><?= admin_t('1. Add this exact redirect URI in Google Cloud console', '1. أضف رابط الإرجاع هذا بالضبط في Google Cloud') ?></h3>
    <p class="text-muted small mb-2"><?= admin_t('Google Cloud console > Google Auth Platform > Clients > your Web client > Authorized redirect URIs', 'Google Cloud console > Google Auth Platform > Clients > Web client > Authorized redirect URIs') ?></p>
    <div class="ap-copybox">
      <code id="googleRedirectUri"><?= e($redirectUri) ?></code>
      <button class="ap-copy-btn" type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('googleRedirectUri').textContent);this.textContent='<?= e(admin_t('Copied', 'تم النسخ')) ?>'"><?= admin_t('Copy', 'نسخ') ?></button>
    </div>
  </div>
</div>

<form method="post" class="card mb-3" autocomplete="off">
  <div class="card-body">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <h3 class="h6 mb-3"><?= admin_t('2. OAuth client credentials', '2. بيانات OAuth Client') ?></h3>

    <div class="row g-3 mb-3">
      <div class="col-md-6">
        <label class="form-label" for="googleClientId">Client ID</label>
        <input class="form-control font-monospace" id="googleClientId" name="google_client_id" dir="ltr" placeholder="1234567890-xxxxxxxx.apps.googleusercontent.com" value="<?= e($clientId) ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label" for="googleClientSecret">Client secret</label>
        <input class="form-control font-monospace" id="googleClientSecret" name="google_client_secret" type="password" dir="ltr" placeholder="<?= $clientSecret !== '' ? '••••••••••••••••' : 'GOCSPX-...' ?>">
        <div class="form-text"><?= $clientSecret !== ''
          ? admin_t('A secret is already saved. Leave the field empty to keep it.', 'يوجد سر محفوظ بالفعل. اتركه فارغًا للإبقاء عليه.')
          : admin_t('Paste the client secret from Google Cloud console.', 'الصق السر من Google Cloud.') ?></div>
      </div>
    </div>

    <div class="mb-3">
      <label class="form-label" for="googleRedirectOverride"><?= admin_t('Redirect URI override (optional)', 'تجاوز رابط الإرجاع (اختياري)') ?></label>
      <input class="form-control font-monospace" id="googleRedirectOverride" name="google_redirect_uri" dir="ltr" placeholder="<?= e($redirectUri) ?>" value="<?= e($redirectOverride) ?>">
      <div class="form-text"><?= admin_t('Leave empty to use the automatic value shown above.', 'اتركه فارغًا لاستخدام الرابط التلقائي أعلاه.') ?></div>
    </div>

    <div class="d-flex flex-wrap gap-2">
      <button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> <?= admin_t('Save', 'حفظ') ?></button>
      <a class="btn btn-outline-secondary" href="<?= e(url('login')) ?>" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> <?= admin_t('Open the sign-in page', 'فتح صفحة الدخول') ?></a>
    </div>
  </div>
</form>

<form method="post" class="mb-3">
  <?= csrf_field() ?>
  <input type="hidden" name="action" value="test">
  <button class="btn btn-outline-primary btn-sm" type="submit"><i class="bi bi-plug"></i> <?= admin_t('Test the server connection to Google', 'اختبار اتصال الخادم بجوجل') ?></button>
</form>

<div class="card">
  <div class="card-body">
    <h3 class="h6"><?= admin_t('Where does the name "to continue to ..." come from?', 'من أين يأتي الاسم «to continue to ...»؟') ?></h3>
    <p class="small text-muted mb-2"><?= admin_t('It is Google branding, not code. In Google Cloud console:', 'هذا اسم العلامة في جوجل وليس في الكود. في Google Cloud:') ?></p>
    <ol class="small mb-0">
      <li><?= admin_t('Google Auth Platform > Branding > App name = vexoo', 'Google Auth Platform > Branding > App name = vexoo') ?></li>
      <li><?= admin_t('Branding > Authorized domains: vexoo.de5.net (verify it in Google Search Console)', 'Branding > Authorized domains: vexoo.de5.net (وثّقه في Google Search Console)') ?></li>
      <li><?= admin_t('Audience > Publish app, then submit the brand for verification', 'Audience > Publish app ثم أرسل العلامة للتحقق') ?></li>
      <li><?= admin_t('Until Google approves the brand, Google shows your domain (vexoo.de5.net) instead of the name.', 'إلى أن توافق جوجل على العلامة، تعرض جوجل نطاقك (vexoo.de5.net) بدل الاسم.') ?></li>
    </ol>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
