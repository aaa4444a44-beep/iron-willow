<?php
require_once __DIR__ . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/merchant_subscription.php';
require_role('admin');

$pageTitle = admin_t('Merchant subscriptions', 'اشتراكات التجار');
$storeFilter = (int)($_GET['store_id'] ?? 0);
$loadError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $storeId = (int)($_POST['store_id'] ?? 0);
    $planId = (int)($_POST['plan_id'] ?? 0);
    $action = (string)($_POST['action'] ?? 'activate');
    $note = trim((string)($_POST['admin_note'] ?? ''));
    try {
        $pdo = db();
        $storeStmt = $pdo->prepare('SELECT id FROM merchant_stores WHERE id=:id');
        $storeStmt->execute([':id' => $storeId]);
        if (!$storeStmt->fetchColumn()) throw new RuntimeException(admin_t('Store not found.', 'المتجر غير موجود.'));

        $latestStmt = $pdo->prepare('SELECT * FROM merchant_subscriptions WHERE store_id=:sid ORDER BY id DESC LIMIT 1');
        $latestStmt->execute([':sid' => $storeId]);
        $existing = $latestStmt->fetch() ?: null;

        if ($action === 'cancel') {
            if ($existing) {
                $pdo->prepare("UPDATE merchant_subscriptions SET status='cancelled',admin_note=:note WHERE id=:id")
                    ->execute([':note' => $note, ':id' => (int)$existing['id']]);
            }
            flash('success', admin_t('Subscription cancelled.', 'تم إلغاء الاشتراك.'));
            admin_redirect('merchant_subscriptions.php');
        }

        if (!in_array($action, ['activate', 'extend'], true)) throw new RuntimeException(admin_t('Invalid subscription action.', 'الإجراء غير صحيح.'));
        $planStmt = $pdo->prepare('SELECT id,duration_days,expiry_mode,expiry_order_limit,is_active FROM merchant_subscription_plans WHERE id=:id');
        $planStmt->execute([':id' => $planId]);
        $plan = $planStmt->fetch();
        if (!$plan || !(int)$plan['is_active']) throw new RuntimeException(admin_t('Choose an available plan.', 'اختر خطة متاحة.'));

        $mode = (string)$plan['expiry_mode'];
        if (!in_array($mode, ['days', 'orders', 'never'], true)) $mode = 'days';
        $duration = max(1, (int)$plan['duration_days']);
        $orderLimit = $mode === 'orders' ? max(1, (int)$plan['expiry_order_limit']) : 0;
        $now = time();
        $startsAt = gmdate('Y-m-d H:i:s', $now);
        $endsAt = null;
        if ($mode === 'days') {
            $base = $now;
            if ($action === 'extend' && $existing && !empty($existing['ends_at'])) {
                $existingEnd = strtotime((string)$existing['ends_at'] . ' UTC');
                if ($existingEnd && $existingEnd > $now) $base = $existingEnd;
            }
            $endsAt = gmdate('Y-m-d H:i:s', $base + $duration * 86400);
        }

        if ($existing) {
            $pdo->prepare(
                "UPDATE merchant_subscriptions
                 SET plan_id=:pid,status='active',starts_at=:starts,ends_at=:ends,
                     expiry_mode=:mode,order_limit_total=:limit,admin_note=:note
                 WHERE id=:id"
            )->execute([
                ':pid' => $planId, ':starts' => $startsAt, ':ends' => $endsAt, ':mode' => $mode,
                ':limit' => $orderLimit, ':note' => $note, ':id' => (int)$existing['id'],
            ]);
        } else {
            $pdo->prepare(
                "INSERT INTO merchant_subscriptions
                 (store_id,plan_id,status,starts_at,ends_at,expiry_mode,order_limit_total,admin_note)
                 VALUES (:sid,:pid,'active',:starts,:ends,:mode,:limit,:note)"
            )->execute([
                ':sid' => $storeId, ':pid' => $planId, ':starts' => $startsAt, ':ends' => $endsAt,
                ':mode' => $mode, ':limit' => $orderLimit, ':note' => $note,
            ]);
        }
        flash('success', $action === 'extend'
            ? admin_t('Subscription extended and activated.', 'تم تمديد الاشتراك وتفعيله.')
            : admin_t('Subscription activated.', 'تم تفعيل الاشتراك.'));
    } catch (Throwable $e) {
        flash('danger', $e instanceof RuntimeException
            ? $e->getMessage()
            : admin_t('Could not update the subscription. Back up the database and apply sql/merchant_subscription_v2_migration.sql.', 'تعذر تحديث الاشتراك. خذ نسخة احتياطية وطبّق ترحيل الاشتراكات V2.'));
    }
    admin_redirect('merchant_subscriptions.php' . ($storeFilter ? '?store_id=' . $storeFilter : ''));
}

try {
    $plans = db()->query('SELECT id,name,price,duration_days,expiry_mode,expiry_order_limit,is_active FROM merchant_subscription_plans ORDER BY sort_order,price,id')->fetchAll();
    $where = $storeFilter ? 'WHERE s.id=:sid' : '';
    $stmt = db()->prepare(
        "SELECT s.id AS store_id,s.name AS store_name,s.slug,a.full_name,a.email,
                sub.id AS subscription_id,sub.status AS subscription_status,sub.starts_at,sub.ends_at,
                sub.admin_note,sub.plan_id,sub.expiry_mode,sub.order_limit_total,
                p.name AS plan_name,p.price,p.duration_days,p.expiry_mode AS plan_expiry_mode,
                p.expiry_order_limit AS plan_expiry_order_limit
         FROM merchant_stores s
         JOIN merchant_accounts a ON a.id=s.merchant_id
         LEFT JOIN (SELECT ms1.* FROM merchant_subscriptions ms1
                    JOIN (SELECT store_id,MAX(id) AS max_id FROM merchant_subscriptions GROUP BY store_id) latest
                      ON latest.max_id=ms1.id) sub ON sub.store_id=s.id
         LEFT JOIN merchant_subscription_plans p ON p.id=sub.plan_id
         $where
         ORDER BY (sub.status='pending') DESC,s.created_at DESC"
    );
    if ($storeFilter) $stmt->execute([':sid' => $storeFilter]); else $stmt->execute();
    $rows = $stmt->fetchAll();
} catch (Throwable $e) {
    $rows = [];
    $plans = [];
    $loadError = true;
}

include __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <div><h2 class="h4 mb-1"><?= admin_t('Merchant subscriptions', 'اشتراكات التجار') ?></h2><p class="text-muted mb-0"><?= admin_t('Review plan requests, assign plans, activate, renew or cancel merchant stores.', 'راجع طلبات الخطط وعيّن الخطط وفعّل اشتراكات المتاجر أو جددها أو ألغها.') ?></p></div>
  <a class="btn btn-outline-primary" href="<?= e(admin_url('merchant_plans.php')) ?>"><i class="bi bi-card-list"></i> <?= admin_t('Manage plans', 'إدارة الخطط') ?></a>
</div>
<?php if ($loadError): ?>
<div class="alert alert-warning"><?= admin_t('Back up the database and run sql/merchant_subscription_v2_migration.sql once.', 'خذ نسخة احتياطية من قاعدة البيانات وشغّل ملف sql/merchant_subscription_v2_migration.sql مرة واحدة.') ?></div>
<?php else: ?>
<div class="alert alert-info"><i class="bi bi-info-circle"></i> <?= admin_t('Merchants contact you on WhatsApp to request any plan. Choose their requested plan below and activate or extend it after confirming payment manually; payments are never collected automatically.', 'يتواصل التجار معك عبر واتساب لطلب أي خطة. اختر الخطة المطلوبة أدناه ثم فعّل الاشتراك أو مدّده بعد التحقق اليدوي من الدفع؛ لا تُحصّل المدفوعات تلقائيًا.') ?></div>
<div class="card shadow-sm"><div class="ap-chips-row" id="apSubChips" style="padding-bottom:.8rem"><button type="button" class="ap-chip on" data-filter=""><?= admin_t('All', 'الكل') ?></button><button type="button" class="ap-chip" data-filter="active"><?= admin_t('Active', 'فعّال') ?></button><button type="button" class="ap-chip" data-filter="pending"><?= admin_t('Pending', 'بانتظار التفعيل') ?></button><button type="button" class="ap-chip" data-filter="expired"><?= admin_t('Expired', 'منتهي') ?></button><button type="button" class="ap-chip" data-filter="cancelled"><?= admin_t('Cancelled', 'ملغي') ?></button></div><div class="table-responsive"><table class="table align-middle mb-0" id="apSubTable">
<thead><tr><th><?= admin_t('Store / merchant', 'المتجر / التاجر') ?></th><th><?= admin_t('Current plan', 'الخطة الحالية') ?></th><th><?= admin_t('Status / allowance', 'الحالة / الاستحقاق') ?></th><th><?= admin_t('Admin note', 'ملاحظة المسؤول') ?></th><th><?= admin_t('Manage', 'الإدارة') ?></th></tr></thead>
<tbody>
<?php $apPalette = ['#5b4bff', '#0ea5e9', '#f59e0b', '#10b981', '#7c3aed', '#0891b2']; ?>
<?php foreach ($rows as $ri => $r):
    $state = merchant_subscription_state((int)$r['store_id']);
    $rawStatus = (string)($r['subscription_status'] ?? 'none');
    $displayStatus = $rawStatus;
    if ($rawStatus === 'active' && !$state['allowed']) $displayStatus = 'expired';
    $badge = $displayStatus === 'active' ? 'success' : ($displayStatus === 'pending' ? 'warning' : 'secondary');
?>
<tr data-status="<?= e($displayStatus) ?>">
  <td><div class="ap-storecell"><span class="ap-avatar" style="background:<?= $apPalette[$ri % count($apPalette)] ?>"><?= e(mb_substr((string)$r['store_name'], 0, 1, 'UTF-8')) ?></span><span class="ap-storecell-main"><strong><?= e((string)$r['store_name']) ?></strong><div><a target="_blank" rel="noopener" href="<?= e(url('store/' . rawurlencode((string)$r['slug']) . '/')) ?>" dir="ltr"><?= e(url('store/' . rawurlencode((string)$r['slug']) . '/')) ?></a></div><small class="text-muted"><?= e((string)$r['full_name']) ?> · <?= e((string)$r['email']) ?></small></span></div></td>
  <td><?= e((string)($r['plan_name'] ?? admin_t('No plan', 'بلا خطة'))) ?><div class="small text-muted"><?= e(number_format((float)($r['price'] ?? 0), 0, '.', ' ')) ?> دج</div></td>
  <td><span class="badge text-bg-<?= e($badge) ?>"><?= e($displayStatus === 'none' ? admin_t('Unassigned', 'غير معيّن') : admin_t(ucfirst($displayStatus), $displayStatus === 'active' ? 'فعّال' : ($displayStatus === 'expired' ? 'منتهي / مغلق' : ($displayStatus === 'pending' ? 'بانتظار التفعيل' : $displayStatus)))) ?></span>
    <?php if ($state['reason'] === 'orders_exhausted'): ?><div class="small text-danger mt-1"><?= (int)$state['orders_used'] ?> / <?= (int)$state['order_limit_total'] ?> <?= admin_t('orders used', 'طلبًا مستهلكًا') ?></div>
    <?php elseif (!empty($r['ends_at'])): ?><div class="small text-muted mt-1"><?= admin_t('Until', 'حتى') ?> <?= e(format_date((string)$r['ends_at'], 'Y/m/d')) ?></div>
    <?php elseif ($state['expiry_mode'] === 'never' && $rawStatus === 'active'): ?><div class="small text-muted mt-1"><?= admin_t('No expiry', 'بدون انتهاء') ?></div><?php endif; ?>
    <?php if ($displayStatus === 'expired'): ?><div class="small text-danger"><?= e(merchant_subscription_closed_message((string)$state['reason'], admin_language())) ?></div><?php endif; ?>
  </td>
  <td><?= e((string)($r['admin_note'] ?? '')) ?></td>
  <td><form method="post" class="d-grid gap-2" style="min-width:210px"><?= csrf_field() ?><input type="hidden" name="store_id" value="<?= (int)$r['store_id'] ?>">
    <select class="form-select form-select-sm" name="plan_id"><option value=""><?= admin_t('Select a plan', 'اختر خطة') ?></option><?php foreach ($plans as $p): ?><option value="<?= (int)$p['id'] ?>" <?= ((int)($r['plan_id'] ?? 0) === (int)$p['id'] ? 'selected' : '') ?> <?= !(int)$p['is_active'] ? 'disabled' : '' ?>><?= e((string)$p['name']) ?> · <?= e(number_format((float)$p['price'], 0, '.', ' ')) ?> دج</option><?php endforeach; ?></select>
    <input class="form-control form-control-sm" name="admin_note" maxlength="500" placeholder="<?= e(admin_t('Optional note', 'ملاحظة اختيارية')) ?>" value="<?= e((string)($r['admin_note'] ?? '')) ?>">
    <div class="d-flex gap-1"><button class="btn btn-sm btn-primary flex-fill" name="action" value="activate"><?= admin_t('Activate', 'تفعيل') ?></button><button class="btn btn-sm btn-outline-success flex-fill" name="action" value="extend"><?= admin_t('Extend', 'تمديد') ?></button></div>
    <?php if (!empty($r['subscription_id'])): ?><button class="btn btn-sm btn-outline-danger" name="action" value="cancel" data-confirm="<?= e(admin_t('Cancel this subscription?', 'إلغاء هذا الاشتراك؟')) ?>"><?= admin_t('Cancel', 'إلغاء') ?></button><?php endif; ?>
  </form></td>
</tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="5" class="text-center text-muted py-5"><?= admin_t('No merchant stores yet.', 'لا توجد متاجر تجار بعد.') ?></td></tr><?php endif; ?>
</tbody></table></div></div>
<script>
/* Client-side status filter over the already-rendered rows only (preview behaviour). */
(function(){var chips=document.querySelectorAll('#apSubChips .ap-chip');var rows=document.querySelectorAll('#apSubTable tbody tr[data-status]');chips.forEach(function(c){c.addEventListener('click',function(){chips.forEach(function(x){x.classList.remove('on');});c.classList.add('on');var f=c.getAttribute('data-filter')||'';rows.forEach(function(tr){tr.style.display=(!f||tr.getAttribute('data-status')===f)?'':'none';});});});})();
</script>
<?php endif; ?>
<?php include __DIR__ . '/includes/footer.php'; ?>
