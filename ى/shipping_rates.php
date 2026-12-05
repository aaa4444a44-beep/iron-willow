<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin', 'editor');
require_once __DIR__ . '/../includes/direct_order.php';

$pageTitle = admin_t('Delivery & Shipping Settings', 'إعدادات التوصيل والرسوم');
$locations = direct_order_location_data();
$errors = [];
$rates = [];
$deliveryHomeEnabled = setting('direct_delivery_home_enabled', '1') !== '0';
$deliveryOfficeEnabled = setting('direct_delivery_office_enabled', '1') !== '0';
if (empty($locations['wilayas'])) {
    $errors[] = admin_t(
        'The wilaya list could not be loaded. Upload the two files to assets/data/wilayas.json and assets/data/communes.json inside the site directory, then reload this page.',
        'لم يتم تحميل قائمة الولايات. ارفع الملفين إلى المسارين assets/data/wilayas.json و assets/data/communes.json داخل مجلد الموقع، ثم أعد تحميل هذه الصفحة.'
    );
}
try {
    foreach (db()->query('SELECT wilaya_code, delivery_type, fee, is_enabled FROM shipping_rates')->fetchAll() as $row) {
        $rates[(string)$row['wilaya_code']][(string)$row['delivery_type']] = $row;
    }
} catch (Throwable $e) {
    $errors[] = admin_t(
        'Direct-order migration is incomplete. Run admin/migrate.php first.',
        'لم يكتمل ترحيل الطلبات المباشرة. شغّل صفحة admin/migrate.php أولًا.'
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errors) {
    require_csrf();
    $action = (string)($_POST['action'] ?? 'save');
    $deliveryHomeEnabled = isset($_POST['delivery_enabled']['home']);
    $deliveryOfficeEnabled = isset($_POST['delivery_enabled']['office']);
    if (!$deliveryHomeEnabled && !$deliveryOfficeEnabled) {
        $errors[] = admin_t('Enable at least one delivery type: home or office pickup.', 'فعّل نوع توصيل واحدًا على الأقل: المنزل أو المكتب.');
    }
    $fees = $_POST['fees'] ?? [];
    $enabled = $_POST['enabled'] ?? [];
    $saveRows = [];
    if ($action === 'apply_defaults') {
        $defaults = [
            'home' => trim((string)($_POST['default_home'] ?? '')),
            'office' => trim((string)($_POST['default_office'] ?? '')),
        ];
        if ($defaults['home'] === '' && $defaults['office'] === '') {
            $errors[] = admin_t(
                'Enter a home or office pickup fee before applying fees.',
                'أدخل رسوم المنزل أو المكتب على الأقل قبل الضغط على تطبيق الرسوم.'
            );
        }
        foreach ($defaults as $type => $rawFee) {
            if ($rawFee === '') continue;
            if (!is_numeric($rawFee) || (float)$rawFee < 0 || (float)$rawFee > 100000000) {
                $errors[] = $type === 'home'
                    ? admin_t('Enter a valid, non-negative home delivery fee.', 'أدخل رسومًا صحيحة وغير سالبة للتوصيل المنزلي.')
                    : admin_t('Enter a valid, non-negative office pickup fee.', 'أدخل رسومًا صحيحة وغير سالبة للاستلام من المكتب.');
            }
        }
        if (!$errors) {
            foreach ($locations['wilayas'] as $code => $wilaya) {
                foreach ($defaults as $type => $rawFee) {
                    if ($rawFee === '') continue;
                    $saveRows[] = [
                        'code' => (string)$code,
                        'name' => (string)$wilaya['ar_name'],
                        'type' => $type,
                        'fee' => number_format((float)$rawFee, 2, '.', ''),
                        'enabled' => 1,
                    ];
                }
            }
        }
    } else {
        foreach ($locations['wilayas'] as $code => $wilaya) {
            foreach (['home', 'office'] as $type) {
                $rawFee = trim((string)($fees[$code][$type] ?? ''));
                $isEnabled = isset($enabled[$code][$type]) ? 1 : 0;
                if ($rawFee === '' && !$isEnabled) continue;
                if (!is_numeric($rawFee) || (float)$rawFee < 0 || (float)$rawFee > 100000000) {
                    $wilayaName = admin_t((string)$wilaya['name'], (string)$wilaya['ar_name']);
                    $errors[] = admin_t(
                        'Enter a valid, non-negative delivery fee for ' . $wilayaName . '.',
                        'أدخل رسومًا صحيحة وغير سالبة لولاية ' . $wilaya['ar_name'] . '.'
                    );
                    continue;
                }
                $saveRows[] = [
                    'code' => (string)$code,
                    'name' => (string)$wilaya['ar_name'],
                    'type' => $type,
                    'fee' => number_format((float)$rawFee, 2, '.', ''),
                    'enabled' => $isEnabled,
                ];
            }
        }
    }
    if (!$errors) {
        try {
            $pdo = db();
            $pdo->beginTransaction();
            $stmt = $pdo->prepare(
                'INSERT INTO shipping_rates (wilaya_code, wilaya_name, delivery_type, fee, is_enabled)
                 VALUES (:code, :name, :type, :fee, :enabled)
                 ON DUPLICATE KEY UPDATE wilaya_name = VALUES(wilaya_name),
                   fee = VALUES(fee), is_enabled = VALUES(is_enabled)'
            );
            foreach ($saveRows as $row) {
                $stmt->execute([
                    ':code' => $row['code'], ':name' => $row['name'], ':type' => $row['type'],
                    ':fee' => $row['fee'], ':enabled' => $row['enabled'],
                ]);
            }
            update_setting('direct_delivery_home_enabled', $deliveryHomeEnabled ? '1' : '0');
            update_setting('direct_delivery_office_enabled', $deliveryOfficeEnabled ? '1' : '0');
            $pdo->commit();
            log_activity('shipping_rates.update', 'Updated direct-order shipping rates');
            flash('success', $action === 'apply_defaults'
                ? admin_t('Fees and delivery options saved. Refresh the product page to verify.', 'تم حفظ الرسوم وخيارات التوصيل. حدّث صفحة المنتج للتحقق.')
                : admin_t('Delivery and fee settings saved. Enabled options will be shown to customers.', 'تم حفظ إعدادات التوصيل والرسوم. ستظهر الخيارات المفعّلة للزبائن.'));
            admin_redirect('shipping_rates.php');
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            error_log('Shipping rate save failed: ' . $e->getMessage());
            $errors[] = admin_t('Could not save the fees. Check the database and try again.', 'تعذر حفظ الرسوم. تحقق من قاعدة البيانات ثم أعد المحاولة.');
        }
    }
    foreach ($locations['wilayas'] as $code => $_wilaya) {
        foreach (['home', 'office'] as $type) {
            $rates[$code][$type] = [
                'fee' => $fees[$code][$type] ?? '',
                'is_enabled' => isset($enabled[$code][$type]) ? 1 : 0,
            ];
        }
    }
}

include __DIR__ . '/includes/header.php';
?>
<div class="row">
  <div class="col-12">
    <div class="card mb-3">
      <div class="card-body">
        <h5 class="card-title"><?= admin_t('Delivery & Shipping Settings', 'إعدادات التوصيل والرسوم') ?></h5>
        <p class="text-muted mb-0"><?= admin_t('Enable the delivery methods you offer: home delivery, office pickup, or both. Then set the available wilayas and fees for each method. Entering 0 means free delivery when the option is enabled.', 'فعّل طريقة التوصيل التي توفرها: إلى المنزل أو الاستلام من المكتب أو كليهما. بعد ذلك حدّد الولايات والرسوم المتاحة لكل طريقة. إدخال 0 يعني توصيلًا مجانيًا إذا كان الخيار مفعّلًا.') ?></p>
      </div>
    </div>
    <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endforeach; ?>
    <?php if (!$errors || $_SERVER['REQUEST_METHOD'] === 'POST'): ?>
      <form method="post">
        <?= csrf_field() ?>
        <div class="card mb-3">
          <div class="card-body">
            <h6 class="fw-bold"><?= admin_t('Delivery methods available to customers', 'طرق التوصيل المتاحة للزبائن') ?></h6>
            <div class="d-flex flex-wrap gap-4 mb-3">
              <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="delivery_enabled[home]" value="1" id="deliveryHomeEnabled" <?= $deliveryHomeEnabled ? 'checked' : '' ?>><label class="form-check-label" for="deliveryHomeEnabled"><?= admin_t('Home delivery', 'التوصيل إلى المنزل') ?></label></div>
              <div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" name="delivery_enabled[office]" value="1" id="deliveryOfficeEnabled" <?= $deliveryOfficeEnabled ? 'checked' : '' ?>><label class="form-check-label" for="deliveryOfficeEnabled"><?= admin_t('Office pickup', 'الاستلام من المكتب') ?></label></div>
            </div>
            <div class="row g-2 align-items-end">
              <div class="col-sm-4"><label class="form-label"><?= admin_t('Home delivery fee for all wilayas', 'رسوم المنزل لكل الولايات') ?></label><input name="default_home" type="number" step="0.01" min="0" class="form-control" placeholder="<?= e(admin_t('Example: 500', 'مثال: 500')) ?>"></div>
              <div class="col-sm-4"><label class="form-label"><?= admin_t('Office pickup fee for all wilayas', 'رسوم المكتب لكل الولايات') ?></label><input name="default_office" type="number" step="0.01" min="0" class="form-control" placeholder="<?= e(admin_t('Example: 300', 'مثال: 300')) ?>"></div>
              <div class="col-sm-4"><button type="submit" name="action" value="apply_defaults" class="btn btn-outline-primary w-100"><?= admin_t('Apply, save, and enable fees', 'تطبيق وحفظ وتفعيل الرسوم') ?></button></div>
            </div>
            <small class="text-muted d-block mt-2"><?= admin_t('This button saves the fees immediately and enables the delivery type for which you entered a price across all wilayas. Leave a field blank if you do not want to apply that price.', 'هذا الزر يحفظ الرسوم مباشرة ويفعّل نوع التوصيل الذي أدخلت له سعرًا لكل الولايات. اترك الحقل فارغًا إذا لا تريد تطبيق هذا السعر.') ?></small>
          </div>
        </div>
        <div class="card">
          <div class="table-responsive">
            <table class="table table-striped align-middle mb-0">
              <thead><tr><th><?= admin_t('Code', 'الرمز') ?></th><th><?= admin_t('Wilaya', 'الولاية') ?></th><th><?= admin_t('Home fee', 'رسوم المنزل') ?></th><th><?= admin_t('Home enabled', 'إتاحة المنزل') ?></th><th><?= admin_t('Office fee', 'رسوم المكتب') ?></th><th><?= admin_t('Office enabled', 'إتاحة المكتب') ?></th></tr></thead>
              <tbody>
              <?php foreach ($locations['wilayas'] as $code => $wilaya):
                $home = $rates[$code]['home'] ?? [];
                $office = $rates[$code]['office'] ?? [];
              ?>
                <?php $wilayaDisplayName = admin_t((string)$wilaya['name'], (string)$wilaya['ar_name']); ?>
                <tr>
                  <td><?= e((string)$code) ?></td>
                  <td><?= e($wilayaDisplayName) ?></td>
                  <td><input class="form-control form-control-sm home-fee" type="number" step="0.01" min="0" name="fees[<?= e((string)$code) ?>][home]" value="<?= e((string)($home['fee'] ?? '')) ?>"></td>
                  <td class="text-center"><input class="form-check-input" type="checkbox" name="enabled[<?= e((string)$code) ?>][home]" value="1" <?= !empty($home['is_enabled']) ? 'checked' : '' ?>></td>
                  <td><input class="form-control form-control-sm office-fee" type="number" step="0.01" min="0" name="fees[<?= e((string)$code) ?>][office]" value="<?= e((string)($office['fee'] ?? '')) ?>"></td>
                  <td class="text-center"><input class="form-check-input" type="checkbox" name="enabled[<?= e((string)$code) ?>][office]" value="1" <?= !empty($office['is_enabled']) ? 'checked' : '' ?>></td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="card-body"><button class="btn btn-primary" type="submit" name="action" value="save"><i class="bi bi-check2"></i> <?= admin_t('Save delivery and fee settings', 'حفظ الإعدادات والرسوم') ?></button></div>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
