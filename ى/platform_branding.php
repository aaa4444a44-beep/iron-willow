<?php
require_once __DIR__ . '/includes/auth.php';
require_once ROOT_PATH . '/includes/merchant_platform.php';
require_role('admin');

$pageTitle = admin_t('Platform branding', 'هوية المنصة');
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $nameAr = trim((string)($_POST['brand_name_ar'] ?? ''));
    $nameEn = trim((string)($_POST['brand_name_en'] ?? ''));
    $brandUrl = trim((string)($_POST['brand_url'] ?? ''));
    $copyrightAr = trim((string)($_POST['copyright_text_ar'] ?? ''));
    $copyrightEn = trim((string)($_POST['copyright_text_en'] ?? ''));
    $registrationEnabled = isset($_POST['registration_enabled']) ? '1' : '0';

    if ($nameAr === '' || strlen($nameAr) > 180) {
        $error = admin_t('Enter the platform name in Arabic (up to 180 characters).', 'اكتب اسم المنصة بالعربية، بحد أقصى 180 حرفًا.');
    } elseif (strlen($nameEn) > 180) {
        $error = admin_t('The English name must be 180 characters or fewer.', 'يجب ألا يتجاوز الاسم الإنجليزي 180 حرفًا.');
    } elseif (strlen($brandUrl) > 2048 || ($brandUrl !== '' && (!filter_var($brandUrl, FILTER_VALIDATE_URL)
        || !in_array(strtolower((string)(parse_url($brandUrl, PHP_URL_SCHEME) ?: '')), ['http', 'https'], true)
        || !parse_url($brandUrl, PHP_URL_HOST)))) {
        $error = admin_t('Enter a complete link beginning with https://, or leave it blank to link to the home page.', 'أدخل رابطًا كاملًا يبدأ بـ https://، أو اتركه فارغًا للعودة إلى الصفحة الرئيسية.');
    } elseif (strlen($copyrightAr) > 240 || strlen($copyrightEn) > 240) {
        $error = admin_t('Copyright text must be 240 characters or fewer in each language.', 'يجب ألا يتجاوز نص الحقوق 240 حرفًا في كل لغة.');
    }

    $currentLogo = merchant_platform_setting('brand_logo', '');
    $uploadedLogo = '';
    if ($error === '' && isset($_FILES['brand_logo']) && (int)($_FILES['brand_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['brand_logo'];
        if ((int)$file['error'] !== UPLOAD_ERR_OK || empty($file['tmp_name']) || !is_uploaded_file((string)$file['tmp_name'])) {
            $error = admin_t('The logo could not be uploaded. Try a smaller image.', 'تعذر رفع الشعار. جرّب صورة أصغر.');
        } elseif ((int)$file['size'] < 1 || (int)$file['size'] > 4 * 1024 * 1024) {
            $error = admin_t('The logo must be 4 MB or smaller.', 'يجب ألا يتجاوز حجم الشعار 4 ميغابايت.');
        } else {
            $mime = '';
            if (class_exists('finfo')) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = (string)$finfo->file((string)$file['tmp_name']);
            } elseif (function_exists('mime_content_type')) {
                $mime = (string)mime_content_type((string)$file['tmp_name']);
            }
            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
            $imageInfo = function_exists('getimagesize') ? @getimagesize((string)$file['tmp_name']) : false;
            if (!isset($extensions[$mime]) || !is_array($imageInfo)
                || (int)$imageInfo[0] < 1 || (int)$imageInfo[1] < 1
                || (int)$imageInfo[0] > 6000 || (int)$imageInfo[1] > 6000
                || (int)$imageInfo[0] * (int)$imageInfo[1] > 16000000) {
                $error = admin_t('Use a valid JPG, PNG, WEBP or GIF logo image.', 'استخدم صورة شعار صحيحة بصيغة JPG أو PNG أو WEBP أو GIF.');
            } else {
                $directory = UPLOADS_PATH . '/platform';
                if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
                    $error = admin_t('The logo folder could not be prepared on the server.', 'تعذر تجهيز مجلد الشعار على الخادم.');
                } elseif (!is_writable($directory)) {
                    $error = admin_t('The logo folder is not writable. Check the uploads folder permissions.', 'مجلد الشعار غير قابل للكتابة. تحقق من صلاحيات مجلد uploads.');
                } else {
                    try {
                        $uploadedLogo = 'b_' . bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
                        if (!move_uploaded_file((string)$file['tmp_name'], $directory . '/' . $uploadedLogo)) {
                            $uploadedLogo = '';
                            $error = admin_t('The logo could not be saved. Try again.', 'تعذر حفظ الشعار. أعد المحاولة.');
                        } else {
                            @chmod($directory . '/' . $uploadedLogo, 0644);
                        }
                    } catch (Throwable $e) {
                        $error = admin_t('The logo could not be prepared. Try again.', 'تعذر تجهيز الشعار. أعد المحاولة.');
                    }
                }
            }
        }
    }

    if ($error === '') {
        try {
            merchant_platform_save_setting('brand_name_en', $nameEn);
            merchant_platform_save_setting('brand_logo', $uploadedLogo !== '' ? $uploadedLogo : (isset($_POST['remove_logo']) ? '' : $currentLogo));
            merchant_platform_save_setting('brand_url', $brandUrl);
            merchant_platform_save_setting('registration_enabled', $registrationEnabled);
            merchant_platform_save_setting('copyright_text_ar', $copyrightAr !== '' ? $copyrightAr : 'جميع الحقوق محفوظة.');
            merchant_platform_save_setting('copyright_text_en', $copyrightEn !== '' ? $copyrightEn : 'All rights reserved.');
            merchant_platform_save_setting('brand_name_ar', $nameAr);
            if ($uploadedLogo !== '' || isset($_POST['remove_logo'])) {
                $oldLogo = $currentLogo;
                if (preg_match('/^b_[a-f0-9]{24}\.(jpg|png|gif|webp)$/i', $oldLogo)
                    && $oldLogo !== $uploadedLogo && is_file(UPLOADS_PATH . '/platform/' . $oldLogo)) {
                    @unlink(UPLOADS_PATH . '/platform/' . $oldLogo);
                }
            }
            flash('success', admin_t('Platform settings saved.', 'تم حفظ إعدادات المنصة.'));
            admin_redirect('platform_branding.php');
        } catch (Throwable $e) {
            if ($uploadedLogo !== '' && is_file(UPLOADS_PATH . '/platform/' . $uploadedLogo)) @unlink(UPLOADS_PATH . '/platform/' . $uploadedLogo);
            error_log('Platform branding save failed: ' . $e->getMessage());
            $error = admin_t('The settings could not be saved. Apply the merchant platform migration first.', 'تعذر حفظ الإعدادات. طبّق ترحيل منصة التجار أولًا.');
        }
    }
}

$nameArValue = merchant_platform_setting('brand_name_ar', '');
if (trim($nameArValue) === '') $nameArValue = merchant_platform_brand_name('ar');
$nameEnValue = merchant_platform_setting('brand_name_en', '');
$brandUrlValue = merchant_platform_setting('brand_url', '');
$registrationValue = merchant_platform_registration_open();
$copyrightArValue = merchant_platform_setting('copyright_text_ar', 'جميع الحقوق محفوظة.');
$copyrightEnValue = merchant_platform_setting('copyright_text_en', 'All rights reserved.');
$logoUrl = merchant_platform_logo_url();

include __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div><h2 class="h4 mb-1"><?= admin_t('Platform branding', 'هوية المنصة') ?></h2>
    <p class="text-muted mb-0"><?= admin_t('Set the platform identity independently from the main store name in General Settings.', 'اضبط اسم وشعار المنصة بشكل مستقل عن اسم المتجر الرئيسي الموجود في الإعدادات العامة.') ?></p></div>
  <a class="btn btn-outline-secondary" href="<?= e(admin_url('platform_pages.php')) ?>"><i class="bi bi-link-45deg"></i> <?= admin_t('Edit platform pages', 'تعديل صفحات المنصة') ?></a>
</div>
<?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<form method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <div class="row g-3 align-items-start">
    <div class="col-lg-4">
      <div class="card">
        <div class="card-body p-4">
          <h3 class="h6 mb-3"><i class="bi bi-image"></i> <?= admin_t('Platform logo', 'شعار المنصة') ?></h3>
          <div class="ap-logobox">
            <div class="ap-logo-frame">
              <?php if ($logoUrl !== ''): ?><img src="<?= e($logoUrl) ?>" alt="">
              <?php else: ?><span class="ap-vmark"><?= e(mb_substr($nameArValue, 0, 1, 'UTF-8')) ?></span><?php endif; ?>
            </div>
            <p class="fw-bold mb-1"><?= $logoUrl !== '' ? admin_t('Current logo', 'الشعار الحالي') : admin_t('Default brand mark', 'علامة العلامة الافتراضية') ?></p>
            <small class="text-muted"><?= admin_t('Appears in the panel, the sign-in pages and the browser icon.', 'يظهر في اللوحة وصفحات الدخول وأيقونة المتصفح.') ?></small>
          </div>
          <label class="form-label mt-3"><?= admin_t('Upload a new logo', 'رفع شعار جديد') ?></label>
          <input type="file" class="form-control" name="brand_logo" accept="image/jpeg,image/png,image/webp,image/gif">
          <div class="form-text"><?= admin_t('Use a square or horizontal logo. JPG, PNG, WEBP or GIF; up to 4 MB. The logo is fitted without cropping.', 'يمكنك رفع شعار مربع أو أفقي. JPG أو PNG أو WEBP أو GIF، حتى 4 ميغابايت. سيُعرض الشعار كاملًا بدون قص.') ?></div>
          <?php if ($logoUrl !== ''): ?><label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_logo" value="1"><span class="form-check-label"><?= admin_t('Remove current logo', 'حذف الشعار الحالي') ?></span></label><?php endif; ?>
        </div>
      </div>
    </div>
    <div class="col-lg-8">
      <div class="card mb-3">
        <div class="card-body p-4">
          <h3 class="h6 mb-3"><i class="bi bi-building"></i> <?= admin_t('Platform name', 'اسم المنصة') ?></h3>
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label"><?= admin_t('Platform name in Arabic', 'اسم المنصة بالعربية') ?></label><input class="form-control" name="brand_name_ar" maxlength="180" required value="<?= e($nameArValue) ?>"></div>
            <div class="col-md-6"><label class="form-label"><?= admin_t('Platform name in English', 'اسم المنصة بالإنجليزية') ?></label><input class="form-control" name="brand_name_en" maxlength="180" value="<?= e($nameEnValue) ?>"></div>
            <div class="col-12"><label class="form-label"><?= admin_t('Link when the brand is clicked', 'الرابط عند الضغط على الاسم أو الشعار') ?></label><input class="form-control" name="brand_url" type="url" dir="ltr" placeholder="https://example.com" value="<?= e($brandUrlValue) ?>"><div class="form-text"><?= admin_t('Leave blank to return to the main page.', 'اتركه فارغًا للعودة إلى الصفحة الرئيسية.') ?></div></div>
          </div>
        </div>
      </div>
      <div class="card mb-3">
        <div class="card-body p-4">
          <h3 class="h6 mb-3"><i class="bi bi-person-plus"></i> <?= admin_t('Merchant registration', 'تسجيل التجار') ?></h3>
          <div class="ap-toggle-row" style="padding-top:0">
            <span class="tt"><b><?= admin_t('Allow new merchants to create accounts', 'السماح للتجار بإنشاء حسابات جديدة') ?></b><small><?= admin_t('When switched off, the registration page and its links are unavailable. Existing merchants can still sign in and reset their passwords.', 'عند إيقافه، يتوقف إنشاء الحساب وتختفي روابط التسجيل. يبقى دخول التجار الحاليين واستعادة كلمات المرور متاحين.') ?></small></span>
            <span class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="registrationEnabled" name="registration_enabled" value="1" <?= $registrationValue ? 'checked' : '' ?>></span>
          </div>
        </div>
      </div>
      <div class="card mb-3">
        <div class="card-body p-4">
          <h3 class="h6 mb-3"><i class="bi bi-c-circle"></i> <?= admin_t('Copyright text', 'نص حقوق النشر') ?></h3>
          <div class="row g-3">
            <div class="col-md-6"><label class="form-label">العربية</label><input class="form-control" name="copyright_text_ar" maxlength="240" value="<?= e($copyrightArValue) ?>"></div>
            <div class="col-md-6"><label class="form-label">English</label><input class="form-control" name="copyright_text_en" maxlength="240" value="<?= e($copyrightEnValue) ?>"></div>
          </div>
        </div>
      </div>
      <div class="alert alert-info"><i class="bi bi-info-circle"></i> <?= admin_t('This platform name and logo are independent from the main store name. They appear on platform and merchant sign-in pages and are not copied into merchant storefronts.', 'اسم المنصة وشعارها مستقلان عن اسم المتجر الرئيسي. يظهران في صفحات المنصة ودخول التجار، ولا يُستبدلان بهوية المتاجر.') ?></div>
      <div class="ap-savebar"><button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> <?= admin_t('Save platform settings', 'حفظ إعدادات المنصة') ?></button><span class="hint"><?= admin_t('The identity is reflected immediately in the panel and the sign-in pages.', 'تنعكس الهوية فورًا على اللوحة وصفحات الدخول.') ?></span></div>
    </div>
  </div>
</form>
<?php include __DIR__ . '/includes/footer.php'; ?>
