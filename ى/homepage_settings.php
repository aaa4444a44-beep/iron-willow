<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin');

$pageTitle = admin_t('Storefront Homepage Settings', 'إعدادات واجهة المتجر');

$defaultFeatures = [
    ['title' => 'بسعر المصنع', 'description' => 'من المصنع لدارك مباشرة، بلا وسيط.', 'visible' => true, 'icon' => 'bi-cash-coin'],
    ['title' => 'خامات مختارة', 'description' => 'إسفنج عالي الكثافة وأقمشة مختارة بعناية.', 'visible' => true, 'icon' => 'bi-stars'],
    ['title' => 'راحة لكل العائلة', 'description' => 'منتجات نوم للصغار والكبار.', 'visible' => true, 'icon' => 'bi-people'],
    ['title' => 'توصيل لكل الولايات', 'description' => 'للمنزل أو للمكتب، والدفع عند الاستلام.', 'visible' => true, 'icon' => 'bi-truck'],
];
$defaultFaqs = [
    ['question' => 'شحال ثمن التوصيل لولايتي؟', 'answer' => 'سعر التوصيل يختلف حسب الولاية وطريقة التوصيل، ويظهر لك عند اختيار الولاية في نموذج الطلب.'],
    ['question' => 'وقتاش يوصلني الطلب؟', 'answer' => 'نتواصلو معاك بالهاتف لتأكيد الطلب وتحديد تفاصيل التوصيل.'],
    ['question' => 'كيفاش نخلّص؟', 'answer' => 'الدفع عند الاستلام؛ تخلّص كي توصلك السلعة.'],
    ['question' => 'نقدر نشوف السلعة قبل ما نخلّص؟', 'answer' => 'نعم، تقدر تعاين السلعة قبل الدفع.'],
    ['question' => 'توصلو لكل الولايات؟', 'answer' => 'نوصلو إلى الولايات المتاحة في صفحة رسوم التوصيل.'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $primaryColor = trim((string)($_POST['theme_primary_color'] ?? '#4f46e5'));
    $accentColor = trim((string)($_POST['theme_accent_color'] ?? '#16a36a'));
    $backgroundColor = trim((string)($_POST['theme_background_color'] ?? '#ffffff'));
    $cardColor = trim((string)($_POST['theme_card_color'] ?? '#ffffff'));
    $announcementEnabled = (string)($_POST['announcement_enabled'] ?? '0') === '1';
    $announcementMessage = trim((string)($_POST['announcement_message'] ?? ''));
    $announcementBackground = trim((string)($_POST['announcement_background'] ?? '#111827'));
    $announcementTextColor = trim((string)($_POST['announcement_text_color'] ?? '#ffffff'));
    $announcementScroll = (string)($_POST['announcement_scroll'] ?? '0') === '1';
    $announcementSpeed = (string)($_POST['announcement_speed'] ?? 'normal');
    $announcementReverse = (string)($_POST['announcement_reverse'] ?? '0') === '1';
    if (!in_array($announcementSpeed, ['slow', 'normal', 'fast'], true)) $announcementSpeed = 'normal';
    if (!preg_match('/^#[0-9a-fA-F]{6}$/', $primaryColor)
        || !preg_match('/^#[0-9a-fA-F]{6}$/', $accentColor)
        || !preg_match('/^#[0-9a-fA-F]{6}$/', $backgroundColor)
        || !preg_match('/^#[0-9a-fA-F]{6}$/', $cardColor)
        || !preg_match('/^#[0-9a-fA-F]{6}$/', $announcementBackground)
        || !preg_match('/^#[0-9a-fA-F]{6}$/', $announcementTextColor)) {
        flash('danger', admin_t('Choose a valid color with the color picker, then save again.', 'اختر لونًا صحيحًا من أداة الألوان ثم أعد الحفظ.'));
        admin_redirect('homepage_settings.php');
    }
    if (function_exists('mb_strlen')) {
        $announcementLength = mb_strlen($announcementMessage, 'UTF-8');
    } else {
        $announcementLength = preg_match_all('/./us', $announcementMessage, $announcementCharacters) !== false
            ? count($announcementCharacters[0]) : strlen($announcementMessage);
    }
    if ($announcementLength > 300) {
        flash('danger', admin_t('The announcement message can be up to 300 characters.', 'رسالة الإعلان لا يمكن أن تتجاوز 300 حرف.'));
        admin_redirect('homepage_settings.php');
    }
    if ($announcementEnabled && $announcementMessage === '') {
        flash('danger', admin_t('Enter the announcement message before enabling the bar.', 'اكتب رسالة الإعلان قبل تفعيل الشريط.'));
        admin_redirect('homepage_settings.php');
    }

    $imageFields = ['home_hero_image', 'home_about_image'];
    $imageValues = [];
    foreach ($imageFields as $field) {
        $file = trim((string)($_POST[$field] ?? ''));
        if ($file !== '' && (!preg_match('/^h_[a-f0-9]{24}\.(jpg|png|gif|webp)$/i', $file)
            || !is_file(UPLOADS_PATH . '/homepage/' . $file))) {
            flash('danger', admin_t('One of the homepage images could not be verified. Select it again and save.', 'تعذر التحقق من إحدى صور الواجهة. أعد اختيار الصورة ثم احفظ.'));
            admin_redirect('homepage_settings.php');
        }
        $imageValues[$field] = $file;
    }

    $postedTitles = is_array($_POST['feature_title'] ?? null) ? $_POST['feature_title'] : [];
    $postedDescriptions = is_array($_POST['feature_description'] ?? null) ? $_POST['feature_description'] : [];
    $postedVisibility = is_array($_POST['feature_visible'] ?? null) ? $_POST['feature_visible'] : [];
    $features = [];
    foreach ($defaultFeatures as $index => $default) {
        $features[] = [
            'title' => trim((string)($postedTitles[$index] ?? $default['title'])),
            'description' => trim((string)($postedDescriptions[$index] ?? $default['description'])),
            'visible' => (string)($postedVisibility[$index] ?? '0') === '1',
            'icon' => $default['icon'],
        ];
    }

    $questions = is_array($_POST['faq_question'] ?? null) ? $_POST['faq_question'] : [];
    $answers = is_array($_POST['faq_answer'] ?? null) ? $_POST['faq_answer'] : [];
    $faqs = [];
    foreach ($questions as $index => $question) {
        $question = trim((string)$question);
        $answer = trim((string)($answers[$index] ?? ''));
        if ($question === '' && $answer === '') continue;
        if ($question === '' || $answer === '') continue;
        $faqs[] = [
            'question' => $question,
            'answer' => $answer,
        ];
        if (count($faqs) >= 30) break;
    }

    $productCount = (string)($_POST['home_product_count'] ?? '3') === '2' ? '2' : '3';
    $settings = [
        'home_hero_image' => $imageValues['home_hero_image'],
        'home_why_title' => trim((string)($_POST['home_why_title'] ?? 'علاش Matlas؟')),
        'home_why_subtitle' => trim((string)($_POST['home_why_subtitle'] ?? 'جودة تحسّها في كل ليلة')),
        'home_features' => json_encode($features, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'home_product_count' => $productCount,
        'home_about_image' => $imageValues['home_about_image'],
        'home_about_title' => trim((string)($_POST['home_about_title'] ?? 'من المصنع لدارك')),
        'home_about_text' => trim((string)($_POST['home_about_text'] ?? '')),
        'home_about_button' => trim((string)($_POST['home_about_button'] ?? 'اكتشف منتجاتنا')),
        'home_faq_enabled' => isset($_POST['home_faq_enabled']) ? '1' : '0',
        'home_faqs' => json_encode($faqs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'announcement_enabled' => $announcementEnabled ? '1' : '0',
        'announcement_message' => $announcementMessage,
        'announcement_background' => $announcementBackground,
        'announcement_text_color' => $announcementTextColor,
        'announcement_scroll' => $announcementScroll ? '1' : '0',
        'announcement_speed' => $announcementSpeed,
        'announcement_reverse' => $announcementReverse ? '1' : '0',
        'theme_primary_color' => $primaryColor,
        'theme_accent_color' => $accentColor,
        'theme_background_color' => $backgroundColor,
        'theme_card_color' => $cardColor,
    ];

    try {
        foreach ($settings as $key => $value) update_setting($key, $value);
        log_activity('homepage.settings.update', 'Updated storefront homepage settings');
        flash('success', admin_t('Storefront homepage settings saved successfully.', 'تم حفظ إعدادات واجهة المتجر بنجاح.'));
    } catch (Throwable $e) {
        error_log('Homepage settings save failed: ' . $e->getMessage());
        flash('danger', admin_t('Unable to save homepage settings. Please try again.', 'تعذر حفظ إعدادات الواجهة. أعد المحاولة.'));
    }
    admin_redirect('homepage_settings.php');
}

$getValue = static function (string $key, string $default = ''): string {
    return (string)(setting($key, $default) ?? $default);
};
$features = json_decode($getValue('home_features'), true);
if (!is_array($features)) $features = $defaultFeatures;
$faqs = json_decode($getValue('home_faqs'), true);
if (!is_array($faqs)) $faqs = $defaultFaqs;
$faqs = array_values(array_filter($faqs, 'is_array'));
$imageUrl = static function (string $file): string {
    if ($file === '' || !preg_match('/^h_[a-f0-9]{24}\.(jpg|png|gif|webp)$/i', $file)
        || !is_file(UPLOADS_PATH . '/homepage/' . $file)) return '';
    $webpFile = preg_replace('/\.(jpg|png|gif)$/i', '.webp', $file);
    if (is_string($webpFile) && $webpFile !== $file && is_file(UPLOADS_PATH . '/homepage/' . $webpFile)) {
        return UPLOADS_URL . 'homepage/' . rawurlencode($webpFile);
    }
    return UPLOADS_URL . 'homepage/' . rawurlencode($file);
};
$heroFile = $getValue('home_hero_image');
$aboutFile = $getValue('home_about_image');
$announcementEnabledValue = $getValue('announcement_enabled', '0') === '1';
$announcementScrollValue = $getValue('announcement_scroll', '1') === '1';
$announcementReverseValue = $getValue('announcement_reverse', '0') === '1';
$announcementSpeedValue = $getValue('announcement_speed', 'normal');
if (!in_array($announcementSpeedValue, ['slow', 'normal', 'fast'], true)) $announcementSpeedValue = 'normal';
$announcementBackgroundValue = $getValue('announcement_background', '#111827');
$announcementTextColorValue = $getValue('announcement_text_color', '#ffffff');
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $announcementBackgroundValue)) $announcementBackgroundValue = '#111827';
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $announcementTextColorValue)) $announcementTextColorValue = '#ffffff';

include __DIR__ . '/includes/header.php';
?>
<div dir="<?= $isArabicAdmin ? 'rtl' : 'ltr' ?>" class="text-start homepage-settings-page">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
      <h3 class="mb-1"><?= admin_t('Storefront Homepage Settings', 'إعدادات واجهة المتجر') ?></h3>
      <p class="text-muted mb-0"><?= admin_t('Manage the images and sections shown to customers on the homepage.', 'تحكم في الصور والأقسام التي تظهر للزبائن في الصفحة الرئيسية.') ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-primary" href="<?= e(admin_url('platform_branding.php')) ?>"><i class="bi bi-palette"></i> <?= admin_t('Platform name and logo', 'اسم المنصة والشعار') ?></a>
      <a class="btn btn-outline-secondary" href="<?= e(admin_url('storefront_pages.php')) ?>"><i class="bi bi-file-earmark-richtext"></i> <?= admin_t('My store pages', 'صفحات متجري') ?></a>
      <a class="btn btn-outline-secondary" href="<?= e(admin_url('platform_pages.php')) ?>"><i class="bi bi-people"></i> <?= admin_t('Customer store pages', 'صفحات متجر الزبائن') ?></a>
      <a class="btn btn-outline-secondary" href="<?= e(url('')) ?>" target="_blank" rel="noopener"><?= admin_t('Preview storefront', 'معاينة المتجر') ?> <i class="bi bi-box-arrow-up-left"></i></a>
    </div>
  </div>

  <form method="post" enctype="application/x-www-form-urlencoded" autocomplete="off" id="homepageSettingsForm"
        data-upload-url="<?= e(admin_url('image_save.php')) ?>" data-max-image-bytes="4194304">
    <?= csrf_field() ?>
    <div class="alert alert-info py-2" id="homepageImageStatus" hidden></div>

    <div class="card mb-3">
      <div class="card-body">
        <details class="homepage-settings-accordion">
          <summary><?= admin_t('Hero image', 'الصورة الرئيسية') ?></summary>
          <div class="pt-3">
        <p class="text-muted small"><?= admin_t('Choose a banner image from your phone or computer. It will be uploaded and saved automatically when you save the settings. Supported formats: JPG, PNG, GIF, and WEBP. Maximum size: 4 MB per image.', 'اختر صورة البانر من هاتفك أو جهازك، وستُرفع وتحفظ تلقائيًا عند حفظ الإعدادات. الصيغ المدعومة JPG وPNG وGIF وWEBP، والحد الأقصى 4 ميغابايت للصورة.') ?></p>
        <input type="hidden" name="home_hero_image" id="homeHeroImage" value="<?= e($heroFile) ?>">
        <div class="row g-3 align-items-center">
          <div class="col-md-5">
            <label class="form-label" for="homeHeroUpload"><?= admin_t('Banner image', 'صورة البانر') ?></label>
            <input class="form-control homepage-image-input" type="file" id="homeHeroUpload" accept="image/jpeg,image/png,image/gif,image/webp" data-target="homeHeroImage" data-preview="homeHeroPreview" data-title="<?= e(admin_t('Banner image', 'صورة البانر')) ?>">
          </div>
          <div class="col-md-7">
            <div class="homepage-image-preview" id="homeHeroPreviewWrap" <?= $imageUrl($heroFile) === '' ? 'hidden' : '' ?>>
              <img id="homeHeroPreview" src="<?= e($imageUrl($heroFile)) ?>" alt="<?= e(admin_t('Banner image preview', 'معاينة صورة البانر')) ?>">
              <button class="btn btn-sm btn-outline-danger" type="button" data-clear-image="homeHeroImage" data-wrap="homeHeroPreviewWrap"><?= admin_t('Remove image', 'إزالة الصورة') ?></button>
            </div>
            <div class="text-muted small" id="homeHeroEmpty" <?= $imageUrl($heroFile) !== '' ? 'hidden' : '' ?>><?= admin_t('No banner image has been selected yet.', 'لم يتم اختيار صورة بانر بعد.') ?></div>
          </div>
        </div>
          </div>
        </details>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-body">
        <details class="homepage-settings-accordion">
          <summary><?= admin_t('“Why Matlas?” section', 'قسم «علاش Matlas؟»') ?></summary>
          <div class="pt-3">
        <div class="row g-3 mb-3">
          <div class="col-md-6"><label class="form-label"><?= admin_t('Title', 'العنوان') ?></label><input class="form-control" name="home_why_title" value="<?= e($getValue('home_why_title', admin_t('Why Matlas?', 'علاش Matlas؟'))) ?>"></div>
          <div class="col-md-6"><label class="form-label"><?= admin_t('Subtitle', 'الجملة تحت العنوان') ?></label><input class="form-control" name="home_why_subtitle" value="<?= e($getValue('home_why_subtitle', admin_t('Quality you can feel every night', 'جودة تحسّها في كل ليلة'))) ?>"></div>
        </div>
        <p class="text-muted small"><?= admin_t('Edit the four benefits, or clear “Show” to hide a benefit from the storefront.', 'عدّل المزايا الأربع أو أزل علامة «إظهار» لإخفاء الميزة من واجهة المتجر.') ?></p>
        <?php foreach ($defaultFeatures as $index => $default): $feature = is_array($features[$index] ?? null) ? array_merge($default, $features[$index]) : $default; ?>
          <div class="row g-2 align-items-end border rounded p-2 mb-2">
            <div class="col-md-4"><label class="form-label"><?= admin_t('Benefit title', 'عنوان الميزة') ?></label><input class="form-control" name="feature_title[<?= $index ?>]" value="<?= e((string)$feature['title']) ?>"></div>
            <div class="col-md-6"><label class="form-label"><?= admin_t('Description', 'الشرح') ?></label><input class="form-control" name="feature_description[<?= $index ?>]" value="<?= e((string)$feature['description']) ?>"></div>
            <div class="col-md-2"><input type="hidden" name="feature_visible[<?= $index ?>]" value="0"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="feature_visible[<?= $index ?>]" value="1" id="featureVisible<?= $index ?>" <?= !empty($feature['visible']) ? 'checked' : '' ?>><label class="form-check-label" for="featureVisible<?= $index ?>"><?= admin_t('Show', 'إظهار') ?></label></div></div>
          </div>
        <?php endforeach; ?>
          </div>
        </details>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-body">
        <details class="homepage-settings-accordion">
          <summary><?= admin_t('Products section', 'قسم المنتجات') ?></summary>
          <div class="pt-3">
        <label class="form-label" for="homeProductCount"><?= admin_t('Number of products displayed', 'عدد المنتجات المعروضة') ?></label>
        <select class="form-select" name="home_product_count" id="homeProductCount" style="max-width:220px">
          <option value="2" <?= $getValue('home_product_count', '3') === '2' ? 'selected' : '' ?>><?= admin_t('Two products', 'منتجان') ?></option>
          <option value="3" <?= $getValue('home_product_count', '3') !== '2' ? 'selected' : '' ?>><?= admin_t('3 products', '3 منتجات') ?></option>
        </select>
        <div class="form-text"><?= admin_t('A “View all” button appears below the products and takes customers to the storefront.', 'يظهر زر «عرض الكل» أسفل المنتجات وينقل الزبون إلى صفحة المتجر.') ?></div>
          </div>
        </details>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-body">
        <details class="homepage-settings-accordion">
          <summary><?= admin_t('Secondary image and description', 'الصورة الثانية والشرح') ?></summary>
          <div class="pt-3">
        <input type="hidden" name="home_about_image" id="homeAboutImage" value="<?= e($aboutFile) ?>">
        <div class="row g-3">
          <div class="col-md-5">
            <label class="form-label" for="homeAboutUpload"><?= admin_t('Image', 'الصورة') ?></label>
            <input class="form-control homepage-image-input" type="file" id="homeAboutUpload" accept="image/jpeg,image/png,image/gif,image/webp" data-target="homeAboutImage" data-preview="homeAboutPreview" data-title="<?= e(admin_t('Secondary image', 'الصورة الثانية')) ?>">
            <div class="homepage-image-preview mt-2" id="homeAboutPreviewWrap" <?= $imageUrl($aboutFile) === '' ? 'hidden' : '' ?>>
              <img id="homeAboutPreview" src="<?= e($imageUrl($aboutFile)) ?>" alt="<?= e(admin_t('Secondary image preview', 'معاينة الصورة الثانية')) ?>">
              <button class="btn btn-sm btn-outline-danger" type="button" data-clear-image="homeAboutImage" data-wrap="homeAboutPreviewWrap"><?= admin_t('Remove image', 'إزالة الصورة') ?></button>
            </div>
            <div class="text-muted small mt-2" id="homeAboutEmpty" <?= $imageUrl($aboutFile) !== '' ? 'hidden' : '' ?>><?= admin_t('No secondary image has been selected yet.', 'لم يتم اختيار الصورة الثانية بعد.') ?></div>
          </div>
          <div class="col-md-7">
            <label class="form-label"><?= admin_t('Section title', 'عنوان القسم') ?></label><input class="form-control mb-3" name="home_about_title" value="<?= e($getValue('home_about_title', admin_t('From the factory to your home', 'من المصنع لدارك'))) ?>">
            <label class="form-label"><?= admin_t('Description', 'الشرح') ?></label><textarea class="form-control mb-3" rows="5" name="home_about_text"><?= e($getValue('home_about_text', admin_t('At Matlas, we choose comfortable, high-quality sleep products and deliver them from us to your home.', 'في Matlas نختار منتجات نوم مريحة وجودتها عالية، ونوصلها من عندنا حتى لدارك.'))) ?></textarea>
            <label class="form-label"><?= admin_t('Button text', 'نص الزر') ?></label><input class="form-control" name="home_about_button" value="<?= e($getValue('home_about_button', admin_t('Discover our products', 'اكتشف منتجاتنا'))) ?>">
          </div>
        </div>
          </div>
        </details>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-body">
        <details class="homepage-settings-accordion">
          <summary><?= admin_t('Frequently asked questions', 'الأسئلة الشائعة') ?></summary>
          <div class="pt-3">
        <div class="form-check form-switch mb-3">
          <input type="checkbox" class="form-check-input" role="switch" name="home_faq_enabled" value="1" id="homeFaqEnabled" <?= $getValue('home_faq_enabled', '1') === '1' ? 'checked' : '' ?>>
          <label class="form-check-label" for="homeFaqEnabled"><?= admin_t('Show the FAQ section', 'إظهار قسم الأسئلة الشائعة') ?></label>
        </div>
        <div id="faqRows">
          <?php foreach ($faqs as $faq): ?>
            <div class="faq-admin-row border rounded p-3 mb-2">
              <div class="d-flex align-items-center justify-content-between gap-2 mb-2"><strong><?= admin_t('Question and answer', 'سؤال وجواب') ?></strong><button type="button" class="btn btn-sm btn-outline-danger remove-faq"><?= admin_t('Delete', 'حذف') ?></button></div>
              <label class="form-label"><?= admin_t('Question', 'السؤال') ?></label><input class="form-control mb-2" name="faq_question[]" value="<?= e((string)($faq['question'] ?? '')) ?>">
              <label class="form-label"><?= admin_t('Answer', 'الجواب') ?></label><textarea class="form-control" rows="2" name="faq_answer[]"><?= e((string)($faq['answer'] ?? '')) ?></textarea>
            </div>
          <?php endforeach; ?>
        </div>
        <button type="button" class="btn btn-outline-primary btn-sm" id="addFaq"><?= admin_t('Add question', 'إضافة سؤال') ?></button>
        <template id="faqRowTemplate">
          <div class="faq-admin-row border rounded p-3 mb-2">
            <div class="d-flex align-items-center justify-content-between gap-2 mb-2"><strong><?= admin_t('Question and answer', 'سؤال وجواب') ?></strong><button type="button" class="btn btn-sm btn-outline-danger remove-faq"><?= admin_t('Delete', 'حذف') ?></button></div>
            <label class="form-label"><?= admin_t('Question', 'السؤال') ?></label><input class="form-control mb-2" name="faq_question[]">
            <label class="form-label"><?= admin_t('Answer', 'الجواب') ?></label><textarea class="form-control" rows="2" name="faq_answer[]"></textarea>
          </div>
        </template>
          </div>
        </details>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-body">
        <details class="announcement-settings">
          <summary class="h5 card-title mb-0"><?= admin_t('Announcement bar', 'شريط الإعلان') ?></summary>
          <div class="pt-3">
            <p class="text-muted small"><?= admin_t('Set a short message shown above the storefront header. The bar appears only when enabled and a message is entered.', 'اكتب رسالة قصيرة تظهر فوق ترويسة المتجر. لا يظهر الشريط إلا عند تفعيله وكتابة الرسالة.') ?></p>
            <div class="form-check form-switch mb-3">
              <input type="hidden" name="announcement_enabled" value="0">
              <input type="checkbox" class="form-check-input" role="switch" name="announcement_enabled" value="1" id="announcementEnabled" <?= $announcementEnabledValue ? 'checked' : '' ?>>
              <label class="form-check-label" for="announcementEnabled"><?= admin_t('Enable announcement bar', 'تفعيل شريط الإعلان') ?></label>
            </div>
            <label class="form-label" for="announcementMessage"><?= admin_t('Message', 'الرسالة التي تظهر في الشريط') ?></label>
            <textarea class="form-control mb-3" name="announcement_message" id="announcementMessage" rows="2" maxlength="300" placeholder="<?= e(admin_t('Write your announcement...', 'اكتب رسالة الإعلان...')) ?>"><?= e($getValue('announcement_message')) ?></textarea>

            <h6 class="mt-3"><?= admin_t('Design', 'التصميم') ?></h6>
            <div class="row g-3 mb-3">
              <div class="col-sm-6"><label class="form-label" for="announcementBackground"><?= admin_t('Bar color', 'لون الشريط') ?></label><input type="color" class="form-control form-control-color" name="announcement_background" id="announcementBackground" value="<?= e($announcementBackgroundValue) ?>"></div>
              <div class="col-sm-6"><label class="form-label" for="announcementTextColor"><?= admin_t('Text color', 'لون الكتابة') ?></label><input type="color" class="form-control form-control-color" name="announcement_text_color" id="announcementTextColor" value="<?= e($announcementTextColorValue) ?>"></div>
            </div>

            <h6 class="mt-3"><?= admin_t('Options', 'الخيارات') ?></h6>
            <div class="row g-3 align-items-end">
              <div class="col-md-4">
                <input type="hidden" name="announcement_scroll" value="0">
                <div class="form-check form-switch mb-2">
                  <input type="checkbox" class="form-check-input" role="switch" name="announcement_scroll" value="1" id="announcementScroll" <?= $announcementScrollValue ? 'checked' : '' ?>>
                  <label class="form-check-label" for="announcementScroll"><?= admin_t('Scroll the message', 'تحريك النص') ?></label>
                </div>
              </div>
              <div class="col-md-4">
                <label class="form-label" for="announcementSpeed"><?= admin_t('Scrolling speed', 'سرعة التمرير') ?></label>
                <select class="form-select" name="announcement_speed" id="announcementSpeed">
                  <option value="slow" <?= $announcementSpeedValue === 'slow' ? 'selected' : '' ?>><?= admin_t('Slow', 'بطيئة') ?></option>
                  <option value="normal" <?= $announcementSpeedValue === 'normal' ? 'selected' : '' ?>><?= admin_t('Normal', 'عادية') ?></option>
                  <option value="fast" <?= $announcementSpeedValue === 'fast' ? 'selected' : '' ?>><?= admin_t('Fast', 'سريعة') ?></option>
                </select>
              </div>
              <div class="col-md-4">
                <input type="hidden" name="announcement_reverse" value="0">
                <div class="form-check form-switch mb-2">
                  <input type="checkbox" class="form-check-input" role="switch" name="announcement_reverse" value="1" id="announcementReverse" <?= $announcementReverseValue ? 'checked' : '' ?>>
                  <label class="form-check-label" for="announcementReverse"><?= admin_t('Reverse direction', 'عكس الاتجاه') ?></label>
                </div>
              </div>
            </div>
            <div class="form-text mt-2"><?= admin_t('When scrolling is off, the text remains centered and still.', 'عند إيقاف التحريك، تبقى الرسالة ثابتة في وسط الشريط.') ?></div>
          </div>
        </details>
      </div>
    </div>

    <div class="card mb-3">
      <div class="card-body">
        <details class="homepage-settings-accordion">
          <summary><?= admin_t('Storefront colors', 'ألوان المتجر') ?></summary>
          <div class="pt-3">
        <p class="text-muted small"><?= admin_t('Choose the primary, accent, background, and card colors. Background and card colors are lightly tinted to keep the text readable.', 'اختر اللون الرئيسي ولون التمييز والخلفية ولون بطاقات المتجر. ألوان الخلفية والبطاقات تظهر بدرجة فاتحة حتى يبقى النص واضحًا.') ?></p>
        <div class="row g-3">
          <div class="col-sm-6 col-xl-3"><label class="form-label" for="themePrimaryColor"><?= admin_t('Primary color', 'اللون الرئيسي') ?></label><input type="color" class="form-control form-control-color" id="themePrimaryColor" name="theme_primary_color" value="<?= e($getValue('theme_primary_color', '#4f46e5')) ?>" title="<?= e(admin_t('Choose the primary color', 'اختر اللون الرئيسي')) ?>"></div>
          <div class="col-sm-6 col-xl-3"><label class="form-label" for="themeAccentColor"><?= admin_t('Accent color', 'لون التمييز') ?></label><input type="color" class="form-control form-control-color" id="themeAccentColor" name="theme_accent_color" value="<?= e($getValue('theme_accent_color', '#16a36a')) ?>" title="<?= e(admin_t('Choose the accent color', 'اختر لون التمييز')) ?>"></div>
          <div class="col-sm-6 col-xl-3"><label class="form-label" for="themeBackgroundColor"><?= admin_t('Background color', 'لون الخلفية') ?></label><div class="d-flex align-items-center gap-2"><input type="color" class="form-control form-control-color" id="themeBackgroundColor" name="theme_background_color" value="<?= e($getValue('theme_background_color', '#ffffff')) ?>" title="<?= e(admin_t('Choose the storefront background color', 'اختر لون خلفية المتجر')) ?>"><button type="button" class="btn btn-outline-secondary btn-sm" id="resetBackgroundWhite"><?= admin_t('White', 'أبيض') ?></button></div><div class="form-text"><?= admin_t('The color is applied as a subtle gradient so it does not overpower the page.', 'يُستخدم اللون كتدرّج خفيف حتى لا يطغى على الصفحة.') ?></div></div>
          <div class="col-sm-6 col-xl-3"><label class="form-label" for="themeCardColor"><?= admin_t('Card color', 'لون البطاقات') ?></label><div class="d-flex align-items-center gap-2"><input type="color" class="form-control form-control-color" id="themeCardColor" name="theme_card_color" value="<?= e($getValue('theme_card_color', '#ffffff')) ?>" title="<?= e(admin_t('Choose the card color', 'اختر لون البطاقات')) ?>"><button type="button" class="btn btn-outline-secondary btn-sm" id="resetCardWhite"><?= admin_t('White', 'أبيض') ?></button></div><div class="form-text"><?= admin_t('Applied as a subtle gradient to product, benefit, and FAQ cards.', 'يُطبّق كتدرّج خفيف على بطاقات المنتجات والمزايا والأسئلة.') ?></div></div>
        </div>
          </div>
        </details>
      </div>
    </div>

    <div class="card mb-3"><div class="card-body">
      <h4 class="h6 mb-1"><?= admin_t('Pages', 'الصفحات') ?></h4>
      <p class="text-muted mb-3"><?= admin_t('Manage your store pages and the separate pages shown on the customer-store platform.', 'إدارة صفحات متجرك وصفحات منصة متجر الزبائن بشكل منفصل.') ?></p>
      <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-primary" href="<?= e(admin_url('storefront_pages.php')) ?>"><i class="bi bi-shop"></i> <?= admin_t('My store pages', 'صفحات متجري') ?></a>
        <a class="btn btn-outline-secondary" href="<?= e(admin_url('platform_pages.php')) ?>"><i class="bi bi-people"></i> <?= admin_t('Customer store pages', 'صفحات متجر الزبائن') ?></a>
      </div>
    </div></div>

    <button type="submit" class="btn btn-primary btn-lg"><i class="bi bi-check2-circle"></i> <?= admin_t('Save homepage settings', 'حفظ إعدادات الواجهة') ?></button>
  </form>
</div>

<style>
.homepage-image-preview { display:flex; align-items:flex-start; gap:1rem; flex-wrap:wrap; }
.homepage-image-preview img { display:block; width:min(100%, 420px); max-height:220px; object-fit:cover; border:1px solid #dee2e6; border-radius:.65rem; }
.homepage-settings-accordion > summary,
.announcement-settings > summary { display:flex; align-items:center; justify-content:space-between; gap:.75rem; list-style:none; cursor:pointer; padding:.65rem .75rem; border:1px solid var(--bs-border-color); border-radius:.6rem; background:var(--bs-tertiary-bg); font-size:1rem; font-weight:700; }
.homepage-settings-accordion > summary::-webkit-details-marker,
.announcement-settings > summary::-webkit-details-marker { display:none; }
.homepage-settings-accordion > summary::after,
.announcement-settings > summary::after { content:'+'; flex:0 0 auto; color:var(--bs-primary); font-size:1.35rem; line-height:1; }
.homepage-settings-accordion[open] > summary::after,
.announcement-settings[open] > summary::after { content:'−'; }
.homepage-settings-accordion > summary:focus-visible,
.announcement-settings > summary:focus-visible { outline:3px solid rgba(13,110,253,.25); outline-offset:2px; }
.homepage-settings-page textarea { resize:vertical; }
</style>
<script>
(() => {
  const form = document.getElementById('homepageSettingsForm');
  const status = document.getElementById('homepageImageStatus');
  const faqRows = document.getElementById('faqRows');
  const faqTemplate = document.getElementById('faqRowTemplate');
  const copy = {
    unsupported: <?= json_encode(admin_t('This browser does not support image uploads from the admin panel. Try a newer browser.', 'هذا المتصفح لا يدعم رفع الصور من لوحة التحكم. جرّب متصفحًا أحدث.'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    tooLarge: <?= json_encode(admin_t('One of the images is larger than 4 MB. Choose a smaller image.', 'حجم إحدى الصور أكبر من 4 ميغابايت. اختر صورة أصغر.'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    saving: <?= json_encode(admin_t('Saving ', 'جارٍ حفظ '), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    readError: <?= json_encode(admin_t('The image could not be read from the device.', 'تعذرت قراءة الصورة من الجهاز.'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    prepareError: <?= json_encode(admin_t('The image could not be prepared for upload.', 'تعذر تجهيز الصورة للإرسال.'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    saveError: <?= json_encode(admin_t('Unable to save image (HTTP {status}).', 'تعذر حفظ الصورة (HTTP {status}).'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    uploaded: <?= json_encode(admin_t('Images uploaded. Saving homepage settings...', 'تم رفع الصور. جارٍ حفظ إعدادات الواجهة...'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>,
    retry: <?= json_encode(admin_t('Unable to upload images. Please try again.', 'تعذر رفع الصور. أعد المحاولة.'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
  };
  document.getElementById('resetBackgroundWhite')?.addEventListener('click', () => {
    const background = document.getElementById('themeBackgroundColor');
    if (background) background.value = '#ffffff';
  });
  document.getElementById('resetCardWhite')?.addEventListener('click', () => {
    const cardColor = document.getElementById('themeCardColor');
    if (cardColor) cardColor.value = '#ffffff';
  });
  const setStatus = (message, kind = 'info') => {
    status.hidden = false;
    status.className = `alert alert-${kind} py-2`;
    status.textContent = message;
  };

  document.getElementById('addFaq')?.addEventListener('click', () => {
    if (faqTemplate && faqRows) faqRows.appendChild(faqTemplate.content.cloneNode(true));
  });
  faqRows?.addEventListener('click', (event) => {
    const remove = event.target.closest('.remove-faq');
    if (remove) remove.closest('.faq-admin-row')?.remove();
  });
  document.querySelectorAll('[data-clear-image]').forEach((button) => {
    button.addEventListener('click', () => {
      const hidden = document.getElementById(button.dataset.clearImage);
      const wrap = document.getElementById(button.dataset.wrap);
      const input = form.querySelector(`[data-target="${button.dataset.clearImage}"]`);
      if (hidden) hidden.value = '';
      if (wrap) wrap.hidden = true;
      if (input) input.value = '';
      const emptyId = button.dataset.clearImage === 'homeHeroImage' ? 'homeHeroEmpty' : 'homeAboutEmpty';
      const empty = document.getElementById(emptyId);
      if (empty) empty.hidden = false;
    });
  });

  form?.addEventListener('submit', async (event) => {
    const inputs = Array.from(form.querySelectorAll('.homepage-image-input'));
    const selected = inputs.filter((input) => input.files && input.files[0]);
    if (!selected.length) return;
    event.preventDefault();
    if (!window.fetch || !window.URLSearchParams || !window.FileReader) {
      setStatus(copy.unsupported, 'danger');
      return;
    }
    const maxBytes = Number(form.dataset.maxImageBytes || 0);
    if (selected.some((input) => maxBytes > 0 && input.files[0].size > maxBytes)) {
      setStatus(copy.tooLarge, 'danger');
      return;
    }
    const buttons = Array.from(form.querySelectorAll('button[type="submit"]'));
    buttons.forEach((button) => { button.disabled = true; });
    try {
      const csrf = form.querySelector('[name="_csrf"]')?.value || '';
      for (let index = 0; index < selected.length; index++) {
        const input = selected[index];
        const file = input.files[0];
        setStatus(`${copy.saving}${input.dataset.title} (${index + 1}/${selected.length})...`, 'info');
        const dataUrl = await new Promise((resolve, reject) => {
          const reader = new FileReader();
          reader.onload = () => resolve(String(reader.result || ''));
          reader.onerror = () => reject(new Error(copy.readError));
          reader.readAsDataURL(file);
        });
        const comma = dataUrl.indexOf(',');
        if (comma < 0) throw new Error(copy.prepareError);
        const body = new URLSearchParams();
        body.set('_csrf', csrf);
        body.set('kind', 'homepage');
        body.set('image_data', dataUrl.slice(comma + 1));
        const response = await fetch(form.dataset.uploadUrl, {
          method: 'POST', body, credentials: 'same-origin',
          headers: {'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'}
        });
        const text = await response.text();
        let result = null;
        try { result = JSON.parse(text); } catch (_) {}
        if (!response.ok || !result || !result.ok || !result.file) {
          throw new Error((result && result.error) || copy.saveError.replace('{status}', response.status));
        }
        const target = document.getElementById(input.dataset.target);
        if (target) target.value = result.file;
        const preview = document.getElementById(input.dataset.preview);
        const previewWrap = document.getElementById(input.dataset.preview.replace('Preview', 'PreviewWrap'));
        if (preview) preview.src = result.url || preview.src;
        if (previewWrap) previewWrap.hidden = false;
        const empty = document.getElementById(input.id === 'homeHeroUpload' ? 'homeHeroEmpty' : 'homeAboutEmpty');
        if (empty) empty.hidden = true;
      }
      inputs.forEach((input) => { input.value = ''; });
      setStatus(copy.uploaded, 'success');
      window.HTMLFormElement.prototype.submit.call(form);
    } catch (error) {
      setStatus(error instanceof Error ? error.message : copy.retry, 'danger');
      buttons.forEach((button) => { button.disabled = false; });
    }
  });
})();
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
