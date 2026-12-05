<?php
require_once __DIR__ . '/includes/auth.php';
require_once ROOT_PATH . '/includes/shop_bootstrap.php';
require_role('admin');

$pageTitle = admin_t('Storefront pages', 'صفحات متجري');
$error = '';
$config = storefront_page_config();

$length = static function (string $value): int {
    if (function_exists('mb_strlen')) return mb_strlen($value, 'UTF-8');
    $count = preg_match_all('/./us', $value, $matches);
    return $count === false ? strlen($value) : $count;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $submitted = storefront_page_defaults();
    $groupTitles = is_array($_POST['group_title'] ?? null) ? $_POST['group_title'] : [];
    $groupTitlesEn = is_array($_POST['group_title_en'] ?? null) ? $_POST['group_title_en'] : [];
    foreach ($submitted['groups'] as $key => $group) {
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
            update_setting('storefront_pages', $json);
            flash('success', admin_t('Storefront pages saved.', 'تم حفظ صفحات متجري.'));
            admin_redirect('storefront_pages.php');
        } catch (Throwable $e) {
            error_log('Storefront pages save failed: ' . $e->getMessage());
            $error = admin_t('Could not save storefront pages. Please try again.', 'تعذر حفظ صفحات متجري. أعد المحاولة.');
        }
    }
}

$groupOrder = ['contact', 'policies', 'store'];
include __DIR__ . '/includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-xxl-10">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
      <div>
        <h2 class="h4 mb-1"><?= admin_t('Storefront pages', 'صفحات متجري') ?></h2>
        <p class="text-muted mb-0"><?= admin_t('Edit the footer links and information pages shown on your storefront.', 'عدّل روابط التذييل ومحتوى الصفحات التي تظهر في متجرك الرئيسي.') ?></p>
      </div>
      <a class="btn btn-outline-primary" href="<?= e(admin_url('homepage_settings.php')) ?>"><i class="bi bi-palette"></i> <?= admin_t('Storefront settings', 'إعدادات واجهة المتجر') ?></a>
    </div>

    <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>

    <form method="post" class="card">
      <div class="card-body p-3 p-lg-4">
        <?= csrf_field() ?>
        <div class="alert alert-info"><i class="bi bi-info-circle"></i> <?= admin_t('These pages belong only to your main storefront.', 'هذه الصفحات تخص متجرك الرئيسي فقط.') ?></div>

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
          <section class="border rounded-3 p-3 p-lg-4 mb-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
              <div>
                <h4 class="h6 mb-1"><?= e((string)$page['title']) ?></h4>
                <code dir="ltr">/page.php?slug=<?= e($pageKey) ?></code>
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
              <div class="col-md-6">
                <label class="form-label" for="content-<?= e($pageKey) ?>-ar"><?= admin_t('Page content in Arabic', 'محتوى الصفحة بالعربية') ?></label>
                <textarea class="form-control" id="content-<?= e($pageKey) ?>-ar" name="page_content_ar[<?= e($pageKey) ?>]" rows="6" maxlength="100000"><?= e((string)$page['content_ar']) ?></textarea>
              </div>
              <div class="col-md-6">
                <label class="form-label" for="content-<?= e($pageKey) ?>-en"><?= admin_t('Page content in English', 'محتوى الصفحة بالإنجليزية') ?></label>
                <textarea class="form-control" id="content-<?= e($pageKey) ?>-en" name="page_content_en[<?= e($pageKey) ?>]" rows="6" maxlength="100000" dir="ltr"><?= e((string)$page['content_en']) ?></textarea>
              </div>
            </div>
          </section>
        <?php endforeach; ?>
        <button class="btn btn-primary btn-lg" type="submit"><i class="bi bi-check2-circle"></i> <?= admin_t('Save storefront pages', 'حفظ صفحات متجري') ?></button>
      </div>
    </form>
  </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
