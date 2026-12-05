<?php
require_once __DIR__ . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/merchant_subscription.php';
require_role('admin');

$pageTitle = admin_t('Merchant plans', 'خطط اشتراك التجار');
$errors = [];
$editId = (int)($_GET['id'] ?? 0);
$edit = null;
$loadError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? 'save');
    try {
        if ($action === 'toggle') {
            $id = (int)($_POST['id'] ?? 0);
            $active = (int)($_POST['is_active'] ?? 0) ? 1 : 0;
            $pdo = db();
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE merchant_subscription_plans SET is_active=:active, is_default_free=IF(:active2=1,is_default_free,0) WHERE id=:id')
                ->execute([':active' => $active, ':active2' => $active, ':id' => $id]);
            if (!$active) {
                $hasDefault = (int)$pdo->query('SELECT COUNT(*) FROM merchant_subscription_plans WHERE is_default_free=1 AND is_active=1 AND price=0')->fetchColumn();
                if (!$hasDefault) {
                    $pdo->exec('UPDATE merchant_subscription_plans SET is_default_free=1 WHERE price=0 AND is_active=1 ORDER BY sort_order,id LIMIT 1');
                }
                $hasDefault = (int)$pdo->query('SELECT COUNT(*) FROM merchant_subscription_plans WHERE is_default_free=1 AND is_active=1 AND price=0')->fetchColumn();
                if (!$hasDefault) throw new RuntimeException(admin_t('Keep at least one active free plan as the default for new accounts.', 'أبقِ خطة مجانية نشطة واحدة على الأقل كخطة افتراضية للحسابات الجديدة.'));
            }
            $pdo->commit();
            flash('success', admin_t('Plan status updated.', 'تم تحديث حالة الخطة.'));
            admin_redirect('merchant_plans.php');
        }

        $id = (int)($_POST['id'] ?? 0);
        $name = trim((string)($_POST['name'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $price = trim((string)($_POST['price'] ?? ''));
        $days = (int)($_POST['duration_days'] ?? 30);
        $expiryMode = (string)($_POST['expiry_mode'] ?? 'days');
        $expiryOrders = (int)($_POST['expiry_order_limit'] ?? 0);
        $productLimit = (int)($_POST['product_limit'] ?? 50);
        $monthlyOrderLimit = (int)($_POST['order_limit_month'] ?? 1000);
        $multipleStores = isset($_POST['multiple_stores_enabled']);
        $storeLimit = $multipleStores ? (int)($_POST['store_limit'] ?? 2) : 1;
        $paymentMethods = trim((string)($_POST['payment_methods'] ?? ''));
        $paymentInstructions = trim((string)($_POST['payment_instructions'] ?? ''));
        $active = isset($_POST['is_active']) ? 1 : 0;
        $isDefaultFree = isset($_POST['is_default_free']) ? 1 : 0;
        $aiDescriptionEnabled = isset($_POST['ai_description_enabled']) ? 1 : 0;
        $sort = (int)($_POST['sort_order'] ?? 0);

        if ($name === '') throw new RuntimeException(admin_t('Plan name is required.', 'اسم الخطة مطلوب.'));
        if (!is_numeric($price) || (float)$price < 0 || $days < 1 || $days > 3650
            || !in_array($expiryMode, ['days', 'orders', 'never'], true)
            || $expiryOrders < 0 || $productLimit < 0 || $monthlyOrderLimit < 0 || $storeLimit < 0
            || ($multipleStores && $storeLimit !== 0 && $storeLimit < 2)
            || strlen($paymentMethods) > 255 || (function_exists('mb_strlen') ? mb_strlen($paymentInstructions, 'UTF-8') : strlen($paymentInstructions)) > 4000) {
            throw new RuntimeException(admin_t('Check the price, expiry rule and usage limits.', 'تحقق من السعر وقاعدة الانتهاء وحدود الاستخدام.'));
        }
        if ($expiryMode === 'orders' && $expiryOrders < 1) {
            throw new RuntimeException(admin_t('An order-expiry plan needs an order count greater than zero.', 'خطة الانتهاء بعد الطلبات تحتاج عددًا أكبر من صفر.'));
        }
        if ($isDefaultFree && ((float)$price !== 0.0 || !$active)) {
            throw new RuntimeException(admin_t('The default plan for new accounts must be active and free.', 'يجب أن تكون الخطة الافتراضية للحسابات الجديدة مجانية ونشطة.'));
        }

        $pdo = db();
        $pdo->beginTransaction();
        if ($isDefaultFree) {
            $pdo->exec('UPDATE merchant_subscription_plans SET is_default_free=0');
        }
        $values = [
            ':name' => $name,
            ':description' => $description,
            ':price' => number_format((float)$price, 2, '.', ''),
            ':days' => $days,
            ':mode' => $expiryMode,
            ':expiry_orders' => $expiryOrders,
            ':products' => $productLimit,
            ':orders' => $monthlyOrderLimit,
            ':store_limit' => $storeLimit,
            ':payment_methods' => $paymentMethods,
            ':payment_instructions' => $paymentInstructions !== '' ? $paymentInstructions : null,
            ':active' => $active,
            ':default_free' => $isDefaultFree,
            ':ai_description' => $aiDescriptionEnabled,
            ':sort' => $sort,
        ];
        if ($id) {
            $values[':id'] = $id;
            $pdo->prepare(
                'UPDATE merchant_subscription_plans
                 SET name=:name,description=:description,price=:price,duration_days=:days,
                     expiry_mode=:mode,expiry_order_limit=:expiry_orders,product_limit=:products,
                     order_limit_month=:orders,store_limit=:store_limit,payment_methods=:payment_methods,
                     payment_instructions=:payment_instructions,is_active=:active,is_default_free=:default_free,
                     ai_description_enabled=:ai_description,sort_order=:sort
                 WHERE id=:id'
            )->execute($values);
        } else {
            $pdo->prepare(
                'INSERT INTO merchant_subscription_plans
                 (name,description,price,duration_days,expiry_mode,expiry_order_limit,product_limit,order_limit_month,store_limit,payment_methods,payment_instructions,is_active,is_default_free,ai_description_enabled,sort_order)
                 VALUES (:name,:description,:price,:days,:mode,:expiry_orders,:products,:orders,:store_limit,:payment_methods,:payment_instructions,:active,:default_free,:ai_description,:sort)'
            )->execute($values);
        }
        $hasDefault = (int)$pdo->query('SELECT COUNT(*) FROM merchant_subscription_plans WHERE is_default_free=1 AND is_active=1 AND price=0')->fetchColumn();
        if (!$hasDefault) throw new RuntimeException(admin_t('Keep at least one active free plan as the default for new accounts.', 'أبقِ خطة مجانية نشطة واحدة على الأقل كخطة افتراضية للحسابات الجديدة.'));
        $pdo->commit();
        flash('success', admin_t('Plan saved.', 'تم حفظ الخطة.'));
        admin_redirect('merchant_plans.php');
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
        $errors[] = $e instanceof RuntimeException
            ? $e->getMessage()
            : admin_t('Could not save the plan. Back up the database, then run admin/migrate.php and apply all migrations including V6.', 'تعذر حفظ الخطة. خذ نسخة احتياطية ثم شغّل admin/migrate.php وطبّق كل الترحيلات بما فيها V6.');
    }
}

try {
    if ($editId) {
        $stmt = db()->prepare('SELECT * FROM merchant_subscription_plans WHERE id=:id');
        $stmt->execute([':id' => $editId]);
        $edit = $stmt->fetch() ?: null;
    }
    $plans = db()->query(
        'SELECT p.*,(SELECT COUNT(*) FROM merchant_subscriptions s WHERE s.plan_id=p.id AND s.status=\'active\') AS active_count
         FROM merchant_subscription_plans p ORDER BY p.sort_order,p.price,p.id'
    )->fetchAll();
} catch (Throwable $e) {
    $plans = [];
    $loadError = true;
}
$edit = $edit ?: [
    'id' => 0, 'name' => '', 'description' => '', 'price' => '0', 'duration_days' => 30,
    'expiry_mode' => 'days', 'expiry_order_limit' => 0, 'product_limit' => 50,
    'order_limit_month' => 1000, 'store_limit' => 1, 'payment_methods' => '', 'payment_instructions' => '',
    'is_active' => 1, 'is_default_free' => 0, 'ai_description_enabled' => 0, 'sort_order' => 0,
];

include __DIR__ . '/includes/header.php';
?>
<?php foreach ($errors as $err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endforeach; ?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <div><h2 class="h4 mb-1"><?= admin_t('Subscription plans', 'خطط الاشتراك') ?></h2><p class="text-muted mb-0"><?= admin_t('Manage the plans visible to merchants and choose the automatic free plan for new stores.', 'أدر الخطط التي تظهر للتجار وحدد الخطة المجانية التي تبدأ بها الحسابات الجديدة.') ?></p></div>
  <a href="<?= e(admin_url('merchant_subscriptions.php')) ?>" class="btn btn-outline-primary"><i class="bi bi-people"></i> <?= admin_t('Merchant subscriptions', 'اشتراكات التجار') ?></a>
</div>
<?php if ($loadError): ?>
  <div class="alert alert-warning"><strong><?= admin_t('Database update required.', 'يلزم تحديث قاعدة البيانات.') ?></strong> <?= admin_t('Back up the database, then run admin/migrate.php and choose all migrations, including V6 for store quotas and payment details.', 'خذ نسخة احتياطية من قاعدة البيانات ثم شغّل admin/migrate.php واختر كل الترحيلات، بما فيها V6 لحصص المتاجر وبيانات الدفع.') ?></div>
<?php else: ?>
<div class="alert alert-info d-flex gap-2 align-items-start"><i class="bi bi-info-circle-fill mt-1"></i><div><?= admin_t('New accounts receive the active free plan marked as the default. A store is closed when its plan period ends or its total order allowance is used.', 'تُسند للحساب الجديد الخطة المجانية النشطة المحددة كافتراضية. يُغلق المتجر عند انتهاء مدة الخطة أو استهلاك عدد الطلبات المسموح به.') ?></div></div>
<div class="row g-4 align-items-start">
  <div class="col-xl-5">
    <form method="post" class="card border-0 shadow-sm">
      <div class="card-body p-4">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <h3 class="h5 mb-3"><?= $edit['id'] ? admin_t('Edit plan', 'تعديل الخطة') : admin_t('Create a plan', 'إنشاء خطة') ?></h3>
        <div class="mb-3"><label class="form-label"><?= admin_t('Plan name', 'اسم الخطة') ?></label><input class="form-control" name="name" required maxlength="120" value="<?= e((string)$edit['name']) ?>"></div>
        <div class="mb-3"><label class="form-label"><?= admin_t('Description', 'الوصف') ?></label><textarea class="form-control" name="description" rows="2"><?= e((string)$edit['description']) ?></textarea></div>
        <div class="row g-3">
          <div class="col-sm-6"><label class="form-label"><?= admin_t('Price (DZD)', 'السعر (دج)') ?></label><input class="form-control" type="number" name="price" step="0.01" min="0" required value="<?= e((string)$edit['price']) ?>"></div>
          <div class="col-sm-6"><label class="form-label"><?= admin_t('Expiry rule', 'قاعدة الانتهاء') ?></label><select class="form-select" name="expiry_mode" id="expiryMode"><option value="days" <?= ($edit['expiry_mode'] ?? 'days') === 'days' ? 'selected' : '' ?>><?= admin_t('After a number of days', 'بعد عدد من الأيام') ?></option><option value="orders" <?= ($edit['expiry_mode'] ?? '') === 'orders' ? 'selected' : '' ?>><?= admin_t('After a number of orders', 'بعد عدد من الطلبات') ?></option><option value="never" <?= ($edit['expiry_mode'] ?? '') === 'never' ? 'selected' : '' ?>><?= admin_t('No expiry', 'بدون انتهاء') ?></option></select></div>
          <div class="col-sm-6 expiry-days"><label class="form-label"><?= admin_t('Duration (days)', 'مدة الاشتراك بالأيام') ?></label><input class="form-control" type="number" name="duration_days" min="1" max="3650" value="<?= (int)$edit['duration_days'] ?>"><div class="form-text"><?= admin_t('Used when the expiry rule is by days.', 'تُستخدم عند اختيار الانتهاء بالأيام.') ?></div></div>
          <div class="col-sm-6 expiry-orders"><label class="form-label"><?= admin_t('Total allowed orders', 'إجمالي الطلبات المسموح بها') ?></label><input class="form-control" type="number" name="expiry_order_limit" min="0" value="<?= (int)$edit['expiry_order_limit'] ?>"><div class="form-text"><?= admin_t('Counts all orders created since activation, including cancelled orders.', 'يُحسب كل طلب أُنشئ منذ التفعيل، بما فيه الطلب الملغى.') ?></div></div>
          <div class="col-sm-6"><label class="form-label"><?= admin_t('Product limit (0 = unlimited)', 'حد المنتجات (0 = غير محدود)') ?></label><input class="form-control" type="number" name="product_limit" min="0" value="<?= (int)$edit['product_limit'] ?>"></div>
          <div class="col-sm-6"><label class="form-label"><?= admin_t('Monthly order limit (0 = unlimited)', 'حد الطلبات الشهري (0 = غير محدود)') ?></label><input class="form-control" type="number" name="order_limit_month" min="0" value="<?= (int)$edit['order_limit_month'] ?>"></div>
          <div class="col-sm-6"><label class="form-label"><?= admin_t('Display order', 'ترتيب العرض') ?></label><input class="form-control" type="number" name="sort_order" value="<?= (int)$edit['sort_order'] ?>"></div>
          <div class="col-12"><hr class="my-1"></div>
          <div class="col-12"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" name="multiple_stores_enabled" id="multipleStoresEnabled" value="1" <?= (int)($edit['store_limit'] ?? 1) === 0 || (int)($edit['store_limit'] ?? 1) > 1 ? 'checked' : '' ?>><label class="form-check-label fw-semibold" for="multipleStoresEnabled"><?= admin_t('Allow multiple stores', 'السماح بإنشاء عدة متاجر') ?></label></div></div>
          <div class="col-sm-6"><label class="form-label" for="planStoreLimit"><?= admin_t('Maximum stores per account (0 = unlimited)', 'الحد الأقصى للمتاجر في الحساب (0 = غير محدود)') ?></label><input class="form-control" type="number" name="store_limit" id="planStoreLimit" min="0" value="<?= (int)($edit['store_limit'] ?? 1) ?>"><div class="form-text"><?= admin_t('When multiple stores is off, the account is limited to one store.', 'عند إيقاف الميزة يُسمح بمتجر واحد للحساب.') ?></div></div>
          <div class="col-12"><label class="form-label" for="planPaymentMethods"><?= admin_t('Payment methods', 'طرق الدفع') ?></label><input class="form-control" id="planPaymentMethods" name="payment_methods" maxlength="255" value="<?= e((string)($edit['payment_methods'] ?? '')) ?>" placeholder="<?= e(admin_t('Example: CCP, BaridiMob, bank transfer', 'مثال: CCP، بريدي موب، تحويل بنكي')) ?>"><div class="form-text"><?= admin_t('These details are shown to merchants; no payment is collected automatically.', 'تظهر هذه التفاصيل للتجار؛ لا يتم تحصيل أي مبلغ تلقائيًا.') ?></div></div>
          <div class="col-12"><label class="form-label" for="planPaymentInstructions"><?= admin_t('Payment instructions', 'تعليمات الدفع') ?></label><textarea class="form-control" id="planPaymentInstructions" name="payment_instructions" rows="3" maxlength="4000"><?= e((string)($edit['payment_instructions'] ?? '')) ?></textarea></div>
        </div>
        <div class="form-check form-switch mt-3"><input class="form-check-input" type="checkbox" name="is_active" id="planActive" value="1" <?= !empty($edit['is_active']) ? 'checked' : '' ?>><label class="form-check-label" for="planActive"><?= admin_t('Published and available to merchants', 'منشورة ومتاحة للتجار') ?></label></div>
        <div class="form-check form-switch mt-2 mb-4"><input class="form-check-input" type="checkbox" name="is_default_free" id="defaultFree" value="1" <?= !empty($edit['is_default_free']) ? 'checked' : '' ?>><label class="form-check-label fw-semibold" for="defaultFree"><?= admin_t('Default free plan for new accounts', 'الخطة المجانية الافتراضية للحسابات الجديدة') ?></label><div class="form-text"><?= admin_t('Only one active free plan can be selected.', 'يمكن اختيار خطة مجانية نشطة واحدة فقط.') ?></div></div>
        <div class="form-check form-switch mt-2 mb-4"><input class="form-check-input" type="checkbox" name="ai_description_enabled" id="aiDescriptionEnabled" value="1" <?= !empty($edit['ai_description_enabled']) ? 'checked' : '' ?>><label class="form-check-label fw-semibold" for="aiDescriptionEnabled"><?= admin_t('Smart AI product description', 'وصف AI ذكيّ') ?></label><div class="form-text"><?= admin_t('Merchants on this plan can generate a product description with AI.', 'يستطيع التاجر على هذه الخطة إنشاء وصف المنتج بالذكاء الاصطناعي.') ?></div></div>
        <button class="btn btn-primary"><i class="bi bi-check2-circle"></i> <?= admin_t('Save plan', 'حفظ الخطة') ?></button>
        <?php if ($edit['id']): ?><a class="btn btn-outline-secondary" href="<?= e(admin_url('merchant_plans.php')) ?>"><?= admin_t('Cancel', 'إلغاء') ?></a><?php endif; ?>
      </div>
    </form>
  </div>
  <div class="col-xl-7">
    <div class="row g-3">
      <?php foreach ($plans as $p): $mode = (string)($p['expiry_mode'] ?? 'days'); ?>
      <div class="col-md-6">
        <article class="card h-100 shadow-sm ap-plan <?= !empty($p['is_default_free']) ? 'ap-plan-hot' : '' ?>">
          <div class="card-body p-4">
            <div class="d-flex justify-content-between gap-2"><div><h3 class="h5 mb-1"><?= e((string)$p['name']) ?></h3><p class="text-muted small mb-2"><?= e((string)$p['description']) ?></p></div><span class="badge text-bg-<?= !empty($p['is_active']) ? 'success' : 'secondary' ?> align-self-start"><?= !empty($p['is_active']) ? admin_t('Published', 'منشورة') : admin_t('Hidden', 'مخفية') ?></span></div>
            <?php if (!empty($p['is_default_free'])): ?><span class="badge rounded-pill text-bg-primary mb-2"><?= admin_t('Default for new accounts', 'افتراضية للحسابات الجديدة') ?></span><?php endif; ?>
            <div class="ap-price mb-1"><?= e(number_format((float)$p['price'], 0, '.', ' ')) ?> <small>دج</small></div>
            <div class="small text-muted mb-3"><?php if ($mode === 'orders'): ?><?= (int)$p['expiry_order_limit'] ?> <?= admin_t('orders until expiry', 'طلبًا حتى الانتهاء') ?><?php elseif ($mode === 'never'): ?><?= admin_t('No expiry', 'بدون انتهاء') ?><?php else: ?><?= (int)$p['duration_days'] ?> <?= admin_t('days', 'يومًا') ?><?php endif; ?></div>
            <?php $storeLimit=(int)($p['store_limit']??1); $multiStore=$storeLimit===0||$storeLimit>1; ?>
            <ul class="list-unstyled small d-grid gap-2 mb-3"><li><i class="bi bi-box-seam text-primary"></i> <?= admin_t('Products', 'المنتجات') ?>: <?= (int)$p['product_limit'] ?: '∞' ?></li><li><i class="bi bi-receipt text-primary"></i> <?= admin_t('Orders per month', 'الطلبات شهريًا') ?>: <?= (int)$p['order_limit_month'] ?: '∞' ?></li><li><i class="bi bi-shop text-primary"></i> <?= admin_t('Active subscriptions', 'الاشتراكات النشطة') ?>: <?= (int)$p['active_count'] ?></li><li><i class="bi <?= $multiStore ? 'bi-check-circle-fill text-success' : 'bi-x-circle text-secondary' ?>"></i> <?= admin_t('Multiple stores', 'عدة متاجر') ?> <span class="float-end fw-semibold"><?= $storeLimit===0 ? '∞' : $storeLimit ?></span></li><li><i class="bi <?= !empty($p['ai_description_enabled']) ? 'bi-check-circle-fill text-success' : 'bi-x-circle text-secondary' ?>"></i> <?= admin_t('Smart AI description', 'وصف AI ذكيّ') ?></li></ul>
            <?php if(trim((string)($p['payment_methods']??''))!==''||trim((string)($p['payment_instructions']??''))!==''): ?><div class="small border-top pt-2"><strong><?= admin_t('Payment', 'الدفع') ?>:</strong> <?= e((string)($p['payment_methods']??'')) ?><?php if(trim((string)($p['payment_instructions']??''))!==''): ?><div class="text-muted mt-1"><?= nl2br(e((string)$p['payment_instructions'])) ?></div><?php endif; ?></div><?php endif; ?>
            <div class="d-flex flex-wrap gap-2"><a class="btn btn-sm btn-outline-primary" href="<?= e(admin_url('merchant_plans.php?id=' . (int)$p['id'])) ?>"><i class="bi bi-pencil"></i> <?= admin_t('Edit', 'تعديل') ?></a><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="is_active" value="<?= !empty($p['is_active']) ? 0 : 1 ?>"><button class="btn btn-sm btn-outline-secondary"><?= !empty($p['is_active']) ? admin_t('Hide', 'إخفاء') : admin_t('Publish', 'نشر') ?></button></form></div>
          </div>
        </article>
      </div>
      <?php endforeach; ?>
      <?php if (!$plans): ?><div class="col-12"><div class="card"><div class="card-body text-center text-muted py-5"><?= admin_t('No plans yet. Create your first plan.', 'لا توجد خطط بعد. أنشئ أول خطة.') ?></div></div></div><?php endif; ?>
    </div>
  </div>
</div>
<script>
(() => {
  const mode = document.getElementById('expiryMode');
  const days = document.querySelector('.expiry-days');
  const orders = document.querySelector('.expiry-orders');
  const refresh = () => { if (!mode) return; days.hidden = mode.value !== 'days'; orders.hidden = mode.value !== 'orders'; };
  mode?.addEventListener('change', refresh); refresh();
  const multi = document.getElementById('multipleStoresEnabled');
  const storeLimit = document.getElementById('planStoreLimit');
  const syncStores = () => {
    if (!multi || !storeLimit) return;
    storeLimit.disabled = !multi.checked;
    if (multi.checked && storeLimit.value !== '0' && Number(storeLimit.value) < 2) storeLimit.value = '2';
    if (!multi.checked) storeLimit.value = '1';
  };
  multi?.addEventListener('change', syncStores); syncStores();
})();
</script>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
