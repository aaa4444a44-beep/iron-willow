<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin');
$pageTitle = admin_t('Merchant consent records', 'ملخص موافقات التجار');
$q = trim((string)($_GET['q'] ?? ''));
$where = '';
$params = [];
if ($q !== '') {
    $where = ' WHERE c.email LIKE :q OR c.full_name LIKE :q OR CAST(c.merchant_id AS CHAR) LIKE :q';
    $params[':q'] = '%' . $q . '%';
}
$rows = [];
$error = '';
try {
    $stmt = db()->prepare("SELECT c.*, a.deletion_scheduled_at FROM merchant_consent_records c LEFT JOIN merchant_accounts a ON a.id=c.merchant_id {$where} ORDER BY c.recorded_at DESC, c.id DESC LIMIT 500");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} catch (Throwable $e) {
    $error = admin_t('Apply the phase-two migration first.', 'طبّق ترحيل المرحلة الثانية أولًا.');
}
include __DIR__ . '/includes/header.php';
?>
<style>@media print{.app-sidebar,.topbar,.no-print{display:none!important}.app-main{margin:0!important}.app-content{padding:0!important}.consent-print-card{box-shadow:none!important;border:1px solid #ddd!important}}</style>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 no-print">
  <div><h2 class="h4 mb-1"><?= e($pageTitle) ?></h2><p class="text-muted mb-0"><?= admin_t('A durable summary of the terms and privacy acceptance captured from each merchant.', 'ملخص محفوظ لموافقة كل تاجر على الشروط وسياسة الخصوصية.') ?></p></div>
  <button type="button" class="btn btn-outline-primary" onclick="window.print()"><i class="bi bi-printer"></i> <?= admin_t('Print summary', 'طباعة الملخص') ?></button>
</div>
<?php if ($error !== ''): ?><div class="alert alert-warning no-print"><?= e($error) ?></div><?php endif; ?>
<div class="card consent-print-card mb-3 no-print"><div class="card-body"><form method="get" class="row g-2"><div class="col-md-10"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="<?= e(admin_t('Search by name, email or merchant ID', 'البحث بالاسم أو البريد أو معرف التاجر')) ?>"></div><div class="col-md-2"><button class="btn btn-primary w-100"><?= admin_t('Search', 'بحث') ?></button></div></form></div></div>
<div class="card consent-print-card"><div class="card-body"><div class="d-flex justify-content-between mb-3"><strong><?= admin_t('VEXOO legal consent register', 'سجل الموافقات القانونية لـ VEXOO') ?></strong><span class="text-muted small"><?= e(gmdate('Y-m-d H:i')) ?> UTC</span></div><div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th><?= admin_t('Merchant', 'التاجر') ?></th><th><?= admin_t('Terms accepted', 'قبول الشروط') ?></th><th><?= admin_t('Privacy accepted', 'قبول الخصوصية') ?></th><th><?= admin_t('Version / IP', 'الإصدار / IP') ?></th><th><?= admin_t('Status', 'الحالة') ?></th></tr></thead><tbody>
<?php $apPalette = ['#5b4bff', '#0ea5e9', '#f59e0b', '#10b981', '#7c3aed', '#0891b2']; ?><?php foreach ($rows as $ri => $row): ?><tr><td><div class="ap-storecell"><span class="ap-avatar sm" style="background:<?= $apPalette[$ri % count($apPalette)] ?>"><?= e(mb_substr((string)$row['full_name'], 0, 1, 'UTF-8')) ?></span><span class="ap-storecell-main"><strong><?= e((string)$row['full_name']) ?></strong><div class="small text-muted"><?= e((string)$row['email']) ?></div><div class="small text-muted">ID #<?= (int)$row['merchant_id'] ?></div></span></div></td><td><?= e(format_date((string)$row['terms_accepted_at'], 'Y/m/d H:i')) ?> UTC</td><td><?= e(format_date((string)$row['privacy_accepted_at'], 'Y/m/d H:i')) ?> UTC</td><td><div><?= e((string)($row['legal_version'] ?: '—')) ?></div><div class="small text-muted"><?= e((string)($row['consent_ip'] ?: '—')) ?></div></td><td><?php if (!empty($row['deleted_at'])): ?><span class="badge text-bg-danger"><?= admin_t('Deleted', 'محذوف') ?></span><?php elseif (!empty($row['deletion_scheduled_at'])): ?><span class="badge text-bg-warning"><?= admin_t('Deletion scheduled', 'الحذف مجدول') ?></span><?php else: ?><span class="badge text-bg-success"><?= admin_t('Active record', 'سجل نشط') ?></span><?php endif; ?></td></tr><?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="5" class="text-center text-muted py-4"><?= admin_t('No consent records found.', 'لا توجد سجلات موافقة.') ?></td></tr><?php endif; ?></tbody></table></div></div></div>
<?php include __DIR__ . '/includes/footer.php'; ?>
