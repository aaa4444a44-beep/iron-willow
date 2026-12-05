<?php
require_once __DIR__ . '/includes/auth.php';
require_once ROOT_PATH . '/includes/merchant_platform.php';
require_role('admin');

$pageTitle = admin_t('Customer store pages', 'صفحات متجر الزبائن');
$error = '';
$config = merchant_platform_public_pages_config();

$length = static function (string $value): int {
    if (function_exists('mb_strlen')) return mb_strlen($value, 'UTF-8');
    $count = preg_match_all('/./us', $value, $matches);
    return $count === false ? strlen($value) : $count;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $submitted = merchant_platform_public_pages_defaults();
    $supportWhatsapp = trim((string)($_POST['support_whatsapp'] ?? ''));
    if ($supportWhatsapp !== '' && !preg_match('/^[+0-9 ()-]{8,30}$/', $supportWhatsapp)) {
        $error = admin_t('Enter a valid WhatsApp number or leave it empty.', 'أدخل رقم واتساب صحيحًا أو اتركه فارغًا.');
    }
    $groupTitles = is_array($_POST['group_title'] ?? null) ? $_POST['group_title'] : [];
    $groupTitlesEn = is_array($_POST['group_title_en'] ?? null) ? $_POST['group_title_en'] : [];
    foreach ($submitted['groups'] as $key => $group) {
        if ($error !== '') break;
        $title = trim((string)($groupTitles[$key] ?? $group['title']));
        $titleEn = trim((string)($groupTitlesEn[$key] ?? $group['title_en']));
        if ($title === '' || $titleEn === '' || $length($title) > 100 || $length($titleEn) > 100) {
            $error = admin_t('Each footer group needs Arabic and English titles, up to 100 characters.', 'يجب إدخال عنوان المجموعة بالعربية والإنجليزية، بحد أقصى 100 حرف لكل عنوان.');
            break;
        }
        $submitted['groups'][$key] = ['title' => $title, 'title_en' => $titleEn];
    }

    $titles = is_array($_POST['page_title'] ?? null) ? $_POST['page_title'] : [];
    $titlesEn = is_array($_POST['page_title_en'] ?? null) ? $_POST['page_title_en'] : [];
    $contentsAr = is_array($_POST['page_content_ar'] ?? null) ? $_POST['page_content_ar'] : [];
    $contentsEn = is_array($_POST['page_content_en'] ?? null) ? $_POST['page_content_en'] : [];
    $visibility = is_array($_POST['page_visible'] ?? null) ? $_POST['page_visible'] : [];
    foreach ($submitted['pages'] as $key => $page) {
        if ($error !== '') break;
        $title = trim((string)($titles[$key] ?? $page['title']));
        $titleEn = trim((string)($titlesEn[$key] ?? $page['title_en']));
        $contentAr = trim((string)($contentsAr[$key] ?? ''));
        $contentEn = trim((string)($contentsEn[$key] ?? ''));
        if ($title === '' || $titleEn === '' || $length($title) > 180 || $length($titleEn) > 180) {
            $error = admin_t('Each page needs Arabic and English titles, up to 180 characters.', 'يجب إدخال عنوان كل صفحة بالعربية والإنجليزية، بحد أقصى 180 حرفًا لكل عنوان.');
            break;
        }
        if ($length($contentAr) > 100000 || $length($contentEn) > 100000) {
            $error = admin_t('Page content must be 100,000 characters or fewer in each language.', 'يمكن أن يصل محتوى الصفحة إلى 100,000 حرف لكل لغة.');
            break;
        }
        $submitted['pages'][$key] = [
            'group' => $page['group'],
            'title' => $title,
            'title_en' => $titleEn,
            'content_ar' => $contentAr,
            'content_en' => $contentEn,
            'visible' => (string)($visibility[$key] ?? '0') === '1',
        ];
    }

    $config = $submitted;
    if ($error === '') {
        try {
            $json = json_encode($submitted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            merchant_platform_save_setting('public_pages_json', $json);
            merchant_platform_save_setting('support_whatsapp', $supportWhatsapp);
            flash('success', admin_t('Platform pages saved.', 'تم حفظ صفحات متجر الزبائن.'));
            admin_redirect('platform_pages.php');
        } catch (Throwable $e) {
            error_log('Platform pages save failed: ' . $e->getMessage());
            $error = admin_t('Could not save platform pages. Make sure the merchant platform migration has been applied.', 'تعذر حفظ صفحات متجر الزبائن. تأكد من تطبيق ترحيل منصة التجار.');
        }
    }
}

$supportWhatsapp = merchant_platform_setting('support_whatsapp', '');
$groupOrder = ['contact', 'policies', 'store'];
include __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-xxl-10">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
      <div>
        <h2 class="h4 mb-1"><?= admin_t('Customer store pages', 'صفحات متجر الزبائن') ?></h2>
        <p class="text-muted mb-0"><?= admin_t('Edit the footer links and information pages shown on the customer-store sign-in and registration pages.', 'عدّل روابط التذييل ومحتوى الصفحات التي تظهر في تسجيل دخول وإنشاء متجر الزبائن.') ?></p>
      </div>
      <a class="btn btn-outline-primary" href="<?= e(admin_url('platform_branding.php')) ?>"><i class="bi bi-palette"></i> <?= admin_t('Platform identity', 'هوية المنصة') ?></a>
    </div>

    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>

    <form method="post" class="card">
      <div class="card-body p-3 p-lg-4">
        <?= csrf_field() ?>
        <div class="alert alert-info"><i class="bi bi-info-circle"></i> <?= admin_t('These pages belong to the customer-store platform. Merchant-specific pages remain separate in each merchant dashboard.', 'هذه الصفحات تخص منصة متجر الزبائن. صفحات كل تاجر تبقى مستقلة داخل لوحة متجره.') ?></div>
        <section class="border rounded-3 p-3 p-lg-4 mb-4 bg-light-subtle ap-pagebox">
          <h3 class="h6 mb-2"><i class="bi bi-whatsapp text-success me-1"></i><?= admin_t('Platform support on WhatsApp', 'دعم المنصة عبر واتساب') ?></h3>
          <p class="small text-muted mb-3"><?= admin_t('This appears in the public footer as “Need help? Contact us on WhatsApp”. Use an international number, for example +213XXXXXXXXX.', 'سيظهر هذا في التذييل العام بصيغة «تحتاج مساعدة؟ راسلنا على واتساب». اكتب الرقم بصيغة دولية مثل ‎+213XXXXXXXXX.') ?></p>
          <input class="form-control" name="support_whatsapp" dir="ltr" value="<?= e($supportWhatsapp) ?>" placeholder="+213555123456">
        </section>

        <h3 class="h6 mb-3"><?= admin_t('Footer group headings', 'عناوين مجموعات التذييل') ?></h3>
        <div class="row g-3 mb-4">
          <?php foreach ($groupOrder as $groupKey): $group = $config['groups'][$groupKey]; ?>
            <div class="col-md-6">
              <label class="form-label" for="group-<?= e($groupKey) ?>-ar"><?= admin_t('Arabic group title', 'عنوان المجموعة بالعربية') ?></label>
              <input class="form-control" id="group-<?= e($groupKey) ?>-ar" name="group_title[<?= e($groupKey) ?>]" maxlength="100" required value="<?= e((string)$group['title']) ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label" for="group-<?= e($groupKey) ?>-en"><?= admin_t('English group title', 'عنوان المجموعة بالإنجليزية') ?></label>
              <input class="form-control" id="group-<?= e($groupKey) ?>-en" name="group_title_en[<?= e($groupKey) ?>]" maxlength="100" dir="ltr" required value="<?= e((string)$group['title_en']) ?>">
            </div>
          <?php endforeach; ?>
        </div>

        <h3 class="h6 mb-3"><?= admin_t('Public pages', 'صفحات الموقع') ?></h3>
        <?php foreach ($config['pages'] as $pageKey => $page): ?>
          <section class="border rounded-3 p-3 p-lg-4 mb-3 ap-pagebox" id="page-<?= e($pageKey) ?>">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
              <div>
                <h4 class="h6 mb-1"><?= e((string)$page['title']) ?></h4>
                <code dir="ltr"><?= e($pageKey === 'privacy' ? '/privacy-policy' : ($pageKey === 'terms' ? '/terms-of-use' : '/platform_page.php?slug=' . $pageKey)) ?></code>
                <?php if ($pageKey === 'privacy'): ?><a class="small ms-2" href="<?= e(url('privacy-policy')) ?>" target="_blank"><?= admin_t('Open public page', 'فتح الصفحة العامة') ?> <i class="bi bi-box-arrow-up-right"></i></a><?php elseif ($pageKey === 'terms'): ?><a class="small ms-2" href="<?= e(url('terms-of-use')) ?>" target="_blank"><?= admin_t('Open public page', 'فتح الصفحة العامة') ?> <i class="bi bi-box-arrow-up-right"></i></a><?php endif; ?>
              </div>
              <div class="form-check form-switch">
                <input type="hidden" name="page_visible[<?= e($pageKey) ?>]" value="0">
                <input class="form-check-input" type="checkbox" role="switch" id="visible-<?= e($pageKey) ?>" name="page_visible[<?= e($pageKey) ?>]" value="1" <?= !empty($page['visible']) ? 'checked' : '' ?>>
                <label class="form-check-label" for="visible-<?= e($pageKey) ?>"><?= admin_t('Show in footer', 'إظهار في التذييل') ?></label>
              </div>
            </div>
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label" for="title-<?= e($pageKey) ?>-ar"><?= admin_t('Arabic link and page title', 'اسم الرابط وعنوان الصفحة بالعربية') ?></label>
                <input class="form-control" id="title-<?= e($pageKey) ?>-ar" name="page_title[<?= e($pageKey) ?>]" maxlength="180" required value="<?= e((string)$page['title']) ?>">
              </div>
              <div class="col-md-6">
                <label class="form-label" for="title-<?= e($pageKey) ?>-en"><?= admin_t('English link and page title', 'اسم الرابط وعنوان الصفحة بالإنجليزية') ?></label>
                <input class="form-control" id="title-<?= e($pageKey) ?>-en" name="page_title_en[<?= e($pageKey) ?>]" maxlength="180" dir="ltr" required value="<?= e((string)$page['title_en']) ?>">
              </div>
              <div class="col-12">
                <label class="form-label" for="content-<?= e($pageKey) ?>-ar"><?= admin_t('Page content in Arabic', 'محتوى الصفحة بالعربية') ?></label>
                <textarea class="form-control font-monospace" id="content-<?= e($pageKey) ?>-ar" name="page_content_ar[<?= e($pageKey) ?>]" rows="10" maxlength="100000"><?= e((string)$page['content_ar']) ?></textarea>
                <div class="form-text"><?= admin_t('Formatting: start headings with ##, subheadings with ###, and bullet points with - . Leave one empty line between paragraphs.', 'التنسيق: ابدأ العناوين بـ ## والعناوين الفرعية بـ ### والنقاط بـ - . اترك سطرًا فارغًا بين الفقرات.') ?></div>
              </div>
              <div class="col-12">
                <label class="form-label" for="content-<?= e($pageKey) ?>-en"><?= admin_t('Page content in English', 'محتوى الصفحة بالإنجليزية') ?></label>
                <textarea class="form-control font-monospace" id="content-<?= e($pageKey) ?>-en" name="page_content_en[<?= e($pageKey) ?>]" rows="8" maxlength="100000" dir="ltr"><?= e((string)$page['content_en']) ?></textarea>
              </div>
            </div>
          </section>
        <?php endforeach; ?>
        <div class="ap-savebar"><button class="btn btn-primary btn-lg" type="submit"><i class="bi bi-check2-circle"></i> <?= admin_t('Save platform pages', 'حفظ صفحات متجر الزبائن') ?></button><span class="hint"><?= admin_t('The privacy policy page is edited here too and appears in the site footer.', 'صفحة سياسة الخصوصية تُحرَّر من هنا أيضًا وتظهر في تذييل الموقع.') ?></span></div>
      </div>
    </form>
  </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
