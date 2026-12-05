<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin');
require_once dirname(__DIR__) . '/includes/storefront_builder.php';

$pageTitle = admin_t('Storefront design system', 'نظام تصميم المتاجر');
$config = storefront_builder_platform_config();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $posted = [
        'primary_color' => trim((string)($_POST['primary_color'] ?? '')),
        'accent_color' => trim((string)($_POST['accent_color'] ?? '')),
        'background_color' => trim((string)($_POST['background_color'] ?? '')),
        'card_color' => trim((string)($_POST['card_color'] ?? '')),
        'font_family' => (string)($_POST['font_family'] ?? 'system'),
        'button_radius' => (string)($_POST['button_radius'] ?? '12'),
        'content_width' => (string)($_POST['content_width'] ?? '1200'),
        'product_columns' => (string)($_POST['product_columns'] ?? '3'),
        'mobile_columns' => (string)($_POST['mobile_columns'] ?? '2'),
        'allow_merchant_customization' => isset($_POST['allow_merchant_customization']) ? '1' : '0',
    ];
    $valid = true;
    foreach (['primary_color','accent_color','background_color','card_color'] as $key) $valid = $valid && (bool)preg_match('/^#[0-9a-fA-F]{6}$/', $posted[$key]);
    $valid = $valid && in_array($posted['font_family'], ['system','cairo','inter','tajawal'], true)
        && in_array($posted['button_radius'], ['6','10','12','18','24'], true)
        && in_array($posted['content_width'], ['1100','1200','1320','1440'], true)
        && in_array($posted['product_columns'], ['2','3','4','5'], true)
        && in_array($posted['mobile_columns'], ['1','2'], true);
    if (!$valid) {
        $error = admin_t('Some design settings are invalid. Please review them.', 'بعض إعدادات التصميم غير صالحة. راجع الاختيارات.');
        $config = array_replace($config, $posted);
    } else {
        update_setting('platform_storefront_builder', json_encode($posted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        log_activity('platform.storefront_builder.update', 'Updated platform storefront design defaults');
        flash('success', admin_t('Platform storefront design defaults saved.', 'تم حفظ إعدادات التصميم الافتراضية للمتاجر.'));
        admin_redirect('storefront_builder.php');
    }
}
require_once __DIR__ . '/includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4"><div><h2 class="h4 mb-1"><?= admin_t('Storefront design system', 'نظام تصميم المتاجر') ?></h2><p class="text-muted mb-0"><?= admin_t('Set the default design language for new stores and decide whether merchants can customize their own storefront.', 'حدد هوية التصميم الافتراضية للمتاجر الجديدة، وتحكم في السماح لأصحاب المتاجر بتخصيص واجهاتهم.') ?></p></div><a class="btn btn-outline-primary" href="<?= e(admin_url('dashboard.php')) ?>"><?= admin_t('Back to dashboard', 'العودة للوحة التحكم') ?></a></div>
<?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="card border-0 shadow-sm"><div class="card-body p-3 p-lg-4"><?= csrf_field() ?>
  <h3 class="h6 fw-bold mb-3"><i class="bi bi-palette me-1"></i><?= admin_t('Default color palette', 'لوحة الألوان الافتراضية') ?></h3>
  <div class="row g-3 mb-4"><?php foreach ([['primary_color','Primary color','اللون الرئيسي'],['accent_color','Accent color','لون التمييز'],['background_color','Page background','خلفية الصفحة'],['card_color','Card background','خلفية البطاقات']] as [$key,$en,$ar]): ?><div class="col-6 col-lg-3"><label class="form-label" for="<?= e($key) ?>"><?= admin_t($en,$ar) ?></label><input class="form-control form-control-color w-100" type="color" id="<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e((string)$config[$key]) ?>"></div><?php endforeach; ?></div>
  <h3 class="h6 fw-bold mb-3"><i class="bi bi-type me-1"></i><?= admin_t('Typography and layout', 'الخطوط والتخطيط') ?></h3>
  <div class="row g-3 mb-4">
    <div class="col-md-4"><label class="form-label"><?= admin_t('Default font','الخط الافتراضي') ?></label><select class="form-select" name="font_family"><option value="system" <?= $config['font_family']==='system'?'selected':'' ?>>System</option><option value="cairo" <?= $config['font_family']==='cairo'?'selected':'' ?>>Cairo</option><option value="inter" <?= $config['font_family']==='inter'?'selected':'' ?>>Inter</option><option value="tajawal" <?= $config['font_family']==='tajawal'?'selected':'' ?>>Tajawal</option></select></div>
    <div class="col-md-4"><label class="form-label"><?= admin_t('Button corners','استدارة الأزرار') ?></label><select class="form-select" name="button_radius"><?php foreach(['6','10','12','18','24'] as $v): ?><option value="<?= $v ?>" <?= $config['button_radius']===$v?'selected':'' ?>><?= $v ?> px</option><?php endforeach; ?></select></div>
    <div class="col-md-4"><label class="form-label"><?= admin_t('Content width','عرض المحتوى') ?></label><select class="form-select" name="content_width"><?php foreach(['1100','1200','1320','1440'] as $v): ?><option value="<?= $v ?>" <?= $config['content_width']===$v?'selected':'' ?>><?= $v ?> px</option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label"><?= admin_t('Product columns on desktop','أعمدة المنتجات على الحاسوب') ?></label><select class="form-select" name="product_columns"><?php foreach(['2','3','4','5'] as $v): ?><option value="<?= $v ?>" <?= $config['product_columns']===$v?'selected':'' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label"><?= admin_t('Product columns on mobile','أعمدة المنتجات على الهاتف') ?></label><select class="form-select" name="mobile_columns"><?php foreach(['1','2'] as $v): ?><option value="<?= $v ?>" <?= $config['mobile_columns']===$v?'selected':'' ?>><?= $v ?></option><?php endforeach; ?></select></div>
  </div>
  <div class="form-check form-switch p-3 rounded bg-light"><input class="form-check-input" type="checkbox" role="switch" id="allowMerchant" name="allow_merchant_customization" value="1" <?= $config['allow_merchant_customization']==='1'?'checked':'' ?>><label class="form-check-label fw-semibold" for="allowMerchant"><?= admin_t('Allow merchants to customize their own storefront design','السماح لأصحاب المتاجر بتخصيص تصميم واجهاتهم') ?></label><div class="small text-muted mt-1"><?= admin_t('When disabled, merchant visual settings are locked. Existing store data is preserved.', 'عند التعطيل تُقفل إعدادات التصميم المرئية للتاجر، مع الاحتفاظ بإعداداته الحالية دون حذفها.') ?></div></div>
  <div class="d-flex justify-content-end mt-4"><button class="btn btn-primary px-4" type="submit"><i class="bi bi-check2-circle me-1"></i><?= admin_t('Save platform defaults','حفظ إعدادات المنصة') ?></button></div>
</div></form>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
