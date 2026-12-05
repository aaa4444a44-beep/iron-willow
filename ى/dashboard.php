<?php
require_once __DIR__ . '/includes/auth.php';
require_login();

$pageTitle = admin_t('Dashboard', 'لوحة التحكم');

// Platform (multi-store SaaS) stats. This panel is platform-level, so every
// figure below comes from the merchant_* tables — the old single-store
// products/orders figures that used to live here were leftovers.
$merchantSaasReady = false;
$merchantCount = $activeMerchantCount = $pendingSubscriptionCount = $activeSubscriptionCount = 0;
$totalMerchants = $suspendedAccountCount = 0;
$storesThisMonth = $inactiveStoreCount = 0;
$planCount = $activePlanCount = 0;
$totalSubscriptions = $subscriptionsThisMonth = $expiringSubscriptionCount = $expiredSubscriptionCount = 0;
$recentMerchants = [];
$recentSubscriptions = [];
$labels = $values = [];

if (has_role('admin')) {
    try {
        $merchantCount = (int) db()->query('SELECT COUNT(*) FROM merchant_stores')->fetchColumn();
        $activeMerchantCount = (int) db()->query("SELECT COUNT(*) FROM merchant_stores WHERE status='active'")->fetchColumn();
        $pendingSubscriptionCount = (int) db()->query("SELECT COUNT(*) FROM merchant_subscriptions WHERE status='pending'")->fetchColumn();
        $activeSubscriptionCount = (int) db()->query("SELECT COUNT(*) FROM merchant_subscriptions WHERE status='active' AND ends_at>UTC_TIMESTAMP()")->fetchColumn();

        $totalMerchants = (int) db()->query('SELECT COUNT(*) FROM merchant_accounts')->fetchColumn();
        $suspendedAccountCount = (int) db()->query("SELECT COUNT(*) FROM merchant_accounts WHERE status='suspended'")->fetchColumn();
        $storesThisMonth = (int) db()->query(
            "SELECT COUNT(*) FROM merchant_stores WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"
        )->fetchColumn();
        $inactiveStoreCount = $merchantCount - $activeMerchantCount;
        $planCount = (int) db()->query('SELECT COUNT(*) FROM merchant_subscription_plans')->fetchColumn();
        $activePlanCount = (int) db()->query('SELECT COUNT(*) FROM merchant_subscription_plans WHERE is_active = 1')->fetchColumn();
        $totalSubscriptions = (int) db()->query('SELECT COUNT(*) FROM merchant_subscriptions')->fetchColumn();
        $subscriptionsThisMonth = (int) db()->query(
            "SELECT COUNT(*) FROM merchant_subscriptions WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"
        )->fetchColumn();
        $expiringSubscriptionCount = (int) db()->query(
            "SELECT COUNT(*) FROM merchant_subscriptions
             WHERE status='active' AND ends_at IS NOT NULL
               AND ends_at > UTC_TIMESTAMP()
               AND ends_at <= DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 DAY)"
        )->fetchColumn();
        $expiredSubscriptionCount = (int) db()->query("SELECT COUNT(*) FROM merchant_subscriptions WHERE status='expired'")->fetchColumn();

        $recentMerchants = db()->query(
            "SELECT a.full_name, a.email, a.created_at,
                    s.name AS store_name, s.slug,
                    (SELECT mp.name FROM merchant_subscriptions ms
                     LEFT JOIN merchant_subscription_plans mp ON mp.id = ms.plan_id
                     WHERE ms.store_id = s.id ORDER BY ms.id DESC LIMIT 1) AS plan_name
             FROM merchant_accounts a
             JOIN merchant_stores s ON s.merchant_id = a.id
             ORDER BY a.created_at DESC LIMIT 5"
        )->fetchAll();

        $recentSubscriptions = db()->query(
            "SELECT sub.id, sub.status, sub.ends_at, sub.created_at,
                    s.id AS store_id, s.name AS store_name, mp.name AS plan_name
             FROM merchant_subscriptions sub
             JOIN merchant_stores s ON s.id = sub.store_id
             LEFT JOIN merchant_subscription_plans mp ON mp.id = sub.plan_id
             ORDER BY sub.created_at DESC LIMIT 6"
        )->fetchAll();

        // Chart: merchant stores registered per day (last 7 days)
        $rows = db()->query(
            "SELECT DATE(created_at) AS d, COUNT(*) AS c
             FROM merchant_stores
             WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
             GROUP BY DATE(created_at)"
        )->fetchAll();
        $byDate = [];
        foreach ($rows as $r) $byDate[$r['d']] = (int)$r['c'];
        $chartArabicMonths = [
            'Jan' => 'يناير', 'Feb' => 'فبراير', 'Mar' => 'مارس', 'Apr' => 'أبريل',
            'May' => 'مايو', 'Jun' => 'يونيو', 'Jul' => 'يوليو', 'Aug' => 'أغسطس',
            'Sep' => 'سبتمبر', 'Oct' => 'أكتوبر', 'Nov' => 'نوفمبر', 'Dec' => 'ديسمبر',
        ];
        for ($i = 6; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i day"));
            $chartTimestamp = strtotime($d);
            $chartMonth = date('M', $chartTimestamp);
            $labels[] = admin_language() === 'ar'
                ? ($chartArabicMonths[$chartMonth] . ' ' . date('j', $chartTimestamp))
                : date('M j', $chartTimestamp);
            $values[] = $byDate[$d] ?? 0;
        }

        $merchantSaasReady = true;
    } catch (Throwable $e) {
        // Merchant migration has not been imported yet.
    }
}

include __DIR__ . '/includes/header.php';
?>

<?php if (has_role('admin')): ?>
  <?php if ($merchantSaasReady): ?>
    <div class="ap-hello">
      <div>
        <h2><?= admin_t('Welcome back', 'مرحبًا بعودتك') ?><?php if (!empty($me['name'])): ?>, <?= e($me['name']) ?><?php endif; ?> 👋</h2>
        <p><?= admin_t('An overview of the VEXOO platform — stores and subscriptions today.', 'نظرة عامة على منصة VEXOO — المتاجر والاشتراكات اليوم.') ?></p>
      </div>
      <a class="btn btn-primary" href="<?= e(url('')) ?>" target="_blank"><i class="bi bi-box-arrow-up-right"></i> <?= admin_t('View site', 'عرض الموقع') ?></a>
    </div>
    <div class="d-flex justify-content-between align-items-center mb-2"><h2 class="h5 mb-0"><?= admin_t('Multi-store platform', 'منصة المتاجر') ?></h2><a class="btn btn-sm btn-outline-primary" href="<?= e(admin_url('merchant_accounts.php')) ?>"><?= admin_t('Manage merchants', 'إدارة التجار') ?></a></div>
    <div class="row g-3 mb-4">
      <div class="col-sm-6 col-xl-3"><a href="<?= e(admin_url('merchant_accounts.php')) ?>" class="text-decoration-none text-reset"><div class="card stat-card"><div class="stat-icon bg-indigo"><i class="bi bi-shop-window"></i></div><div><p class="stat-label"><?= admin_t('Merchant stores', 'متاجر التجار') ?></p><p class="stat-value"><?= number_format($merchantCount) ?></p><p class="stat-note up">▲ <?= number_format($activeMerchantCount) ?> <?= admin_t('of them active now', 'منها نشطة الآن') ?></p></div></div></a></div>
      <div class="col-sm-6 col-xl-3"><a href="<?= e(admin_url('merchant_accounts.php?status=active')) ?>" class="text-decoration-none text-reset"><div class="card stat-card"><div class="stat-icon bg-emerald"><i class="bi bi-check-circle"></i></div><div><p class="stat-label"><?= admin_t('Active stores', 'متاجر نشطة') ?></p><p class="stat-value"><?= number_format($activeMerchantCount) ?></p><p class="stat-note flat"><?= number_format($inactiveStoreCount) ?> <?= admin_t('inactive', 'غير نشطة') ?></p></div></div></a></div>
      <div class="col-sm-6 col-xl-3"><a href="<?= e(admin_url('merchant_subscriptions.php')) ?>" class="text-decoration-none text-reset"><div class="card stat-card"><div class="stat-icon bg-amber"><i class="bi bi-hourglass-split"></i></div><div><p class="stat-label"><?= admin_t('Pending subscriptions', 'اشتراكات معلقة') ?></p><p class="stat-value"><?= number_format($pendingSubscriptionCount) ?></p><p class="stat-note flat"><?= number_format($activeSubscriptionCount) ?> <?= admin_t('active subscriptions', 'اشتراكات فعالة') ?></p></div></div></a></div>
      <div class="col-sm-6 col-xl-3"><a href="<?= e(admin_url('merchant_subscriptions.php')) ?>" class="text-decoration-none text-reset"><div class="card stat-card"><div class="stat-icon bg-rose"><i class="bi bi-credit-card"></i></div><div><p class="stat-label"><?= admin_t('Active subscriptions', 'اشتراكات فعالة') ?></p><p class="stat-value"><?= number_format($activeSubscriptionCount) ?></p><p class="stat-note warn"><?= number_format($expiringSubscriptionCount) ?> <?= admin_t('expire within 30 days', 'تنتهي خلال 30 يومًا') ?></p></div></div></a></div>
    </div>

    <!-- Merchants & plans -->
    <div class="row g-3 mb-4">
      <div class="col-sm-6 col-xl-3">
        <a href="<?= e(admin_url('merchant_accounts.php')) ?>" class="text-decoration-none text-reset">
          <div class="card stat-card">
            <div class="stat-icon bg-indigo"><i class="bi bi-people"></i></div>
            <div>
              <p class="stat-label"><?= admin_t('Total merchants', 'إجمالي التجار') ?></p>
              <p class="stat-value"><?= number_format($totalMerchants) ?></p>
            </div>
          </div>
        </a>
      </div>
      <div class="col-sm-6 col-xl-3">
        <a href="<?= e(admin_url('merchant_accounts.php')) ?>" class="text-decoration-none text-reset">
          <div class="card stat-card">
            <div class="stat-icon bg-emerald"><i class="bi bi-shop"></i></div>
            <div>
              <p class="stat-label"><?= admin_t('New stores this month', 'متاجر جديدة هذا الشهر') ?></p>
              <p class="stat-value"><?= number_format($storesThisMonth) ?></p>
            </div>
          </div>
        </a>
      </div>
      <div class="col-sm-6 col-xl-3">
        <a href="<?= e(admin_url('merchant_plans.php')) ?>" class="text-decoration-none text-reset">
          <div class="card stat-card">
            <div class="stat-icon bg-amber"><i class="bi bi-layers"></i></div>
            <div>
              <p class="stat-label"><?= admin_t('Subscription plans', 'خطط الاشتراك') ?></p>
              <p class="stat-value"><?= number_format($planCount) ?></p>
            </div>
          </div>
        </a>
      </div>
      <div class="col-sm-6 col-xl-3">
        <a href="<?= e(admin_url('merchant_accounts.php')) ?>" class="text-decoration-none text-reset">
          <div class="card stat-card">
            <div class="stat-icon bg-rose"><i class="bi bi-pause-circle"></i></div>
            <div>
              <p class="stat-label"><?= admin_t('Inactive stores', 'متاجر غير نشطة') ?></p>
              <p class="stat-value"><?= number_format($inactiveStoreCount) ?></p>
            </div>
          </div>
        </a>
      </div>
    </div>

    <!-- Subscription stats -->
    <div class="row g-3 mb-4">
      <div class="col-sm-6 col-xl-3">
        <a href="<?= e(admin_url('merchant_subscriptions.php')) ?>" class="text-decoration-none text-reset">
          <div class="card stat-card">
            <div class="stat-icon bg-indigo"><i class="bi bi-collection"></i></div>
            <div>
              <p class="stat-label"><?= admin_t('Total subscriptions', 'إجمالي الاشتراكات') ?></p>
              <p class="stat-value"><?= number_format($totalSubscriptions) ?></p>
            </div>
          </div>
        </a>
      </div>
      <div class="col-sm-6 col-xl-3">
        <a href="<?= e(admin_url('merchant_subscriptions.php')) ?>" class="text-decoration-none text-reset">
          <div class="card stat-card">
            <div class="stat-icon bg-emerald"><i class="bi bi-calendar-plus"></i></div>
            <div>
              <p class="stat-label"><?= admin_t('Subscriptions this month', 'اشتراكات هذا الشهر') ?></p>
              <p class="stat-value"><?= number_format($subscriptionsThisMonth) ?></p>
            </div>
          </div>
        </a>
      </div>
      <div class="col-sm-6 col-xl-3">
        <a href="<?= e(admin_url('merchant_subscriptions.php')) ?>" class="text-decoration-none text-reset">
          <div class="card stat-card">
            <div class="stat-icon bg-amber"><i class="bi bi-alarm"></i></div>
            <div>
              <p class="stat-label"><?= admin_t('Expiring within 30 days', 'تنتهي خلال 30 يومًا') ?></p>
              <p class="stat-value"><?= number_format($expiringSubscriptionCount) ?></p>
            </div>
          </div>
        </a>
      </div>
      <div class="col-sm-6 col-xl-3">
        <a href="<?= e(admin_url('merchant_subscriptions.php')) ?>" class="text-decoration-none text-reset">
          <div class="card stat-card">
            <div class="stat-icon bg-rose"><i class="bi bi-x-circle"></i></div>
            <div>
              <p class="stat-label"><?= admin_t('Expired subscriptions', 'اشتراكات منتهية') ?></p>
              <p class="stat-value"><?= number_format($expiredSubscriptionCount) ?></p>
            </div>
          </div>
        </a>
      </div>
    </div>

    <!-- Secondary stats -->
    <div class="row g-3 mb-4">
      <div class="col-sm-6">
        <div class="card stat-card">
          <div class="stat-icon bg-indigo"><i class="bi bi-check2-circle"></i></div>
          <div>
            <p class="stat-label"><?= admin_t('Active plans', 'الخطط المفعّلة') ?></p>
            <p class="stat-value"><?= number_format($activePlanCount) ?></p>
          </div>
        </div>
      </div>
      <div class="col-sm-6">
        <div class="card stat-card">
          <div class="stat-icon bg-rose"><i class="bi bi-person-slash"></i></div>
          <div>
            <p class="stat-label"><?= admin_t('Suspended merchant accounts', 'حسابات تجار موقوفة') ?></p>
            <p class="stat-value"><?= number_format($suspendedAccountCount) ?></p>
          </div>
        </div>
      </div>
    </div>

    <div class="row g-3">
      <!-- Chart -->
      <div class="col-xl-8">
        <div class="card">
          <div class="card-body">
            <div class="d-flex align-items-center justify-content-between mb-3">
              <h5 class="card-title mb-0"><?= admin_t('Stores registered (last 7 days)', 'المتاجر المسجلة (آخر 7 أيام)') ?></h5>
              <span class="badge text-bg-light"><?= array_sum($values) ?> <?= admin_t('total', 'الإجمالي') ?></span>
            </div>
            <canvas id="storesChart" height="110"></canvas>
          </div>
        </div>
      </div>

      <!-- Recent merchants -->
      <div class="col-xl-4">
        <div class="card h-100">
          <div class="card-body">
            <div class="d-flex align-items-center justify-content-between mb-2">
              <h5 class="card-title mb-0"><?= admin_t('Recent merchants', 'أحدث التجار') ?></h5>
              <a href="<?= e(admin_url('merchant_accounts.php')) ?>" class="btn btn-sm btn-light"><?= admin_t('View all', 'عرض الكل') ?></a>
            </div>
            <ul class="list-unstyled mb-0">
              <?php $apPalette = ['#5b4bff', '#0ea5e9', '#f59e0b', '#10b981', '#7c3aed', '#0891b2']; ?>
              <?php foreach ($recentMerchants as $mi => $m): ?>
                <li class="d-flex align-items-center gap-3 py-2 border-bottom">
                  <span class="ap-avatar" style="background:<?= $apPalette[$mi % count($apPalette)] ?>"><?= e(mb_substr((string)$m['store_name'], 0, 1, 'UTF-8')) ?></span>
                  <div class="flex-grow-1 min-w-0">
                    <a href="<?= e(admin_url('merchant_accounts.php')) ?>"
                       class="fw-semibold text-truncate text-decoration-none d-block">
                      <?= e($m['store_name']) ?>
                    </a>
                    <small class="text-muted text-truncate d-block"><?= e($m['full_name']) ?><?php if (!empty($m['plan_name'])): ?> · <?= e($m['plan_name']) ?><?php endif; ?></small>
                  </div>
                  <div class="text-end">
                    <small class="text-muted"><?= e(format_date((string)$m['created_at'], 'Y/m/d')) ?></small>
                  </div>
                </li>
              <?php endforeach; ?>
              <?php if (!$recentMerchants): ?>
                <li class="text-muted small py-3">
                  <?= admin_t('No merchants yet.', 'لا توجد متاجر بعد.') ?>
                </li>
              <?php endif; ?>
            </ul>
          </div>
        </div>
      </div>

      <!-- Recent subscriptions -->
      <div class="col-12">
        <div class="card">
          <div class="card-body">
            <div class="d-flex align-items-center justify-content-between mb-3">
              <h5 class="card-title mb-0"><i class="bi bi-credit-card"></i> <?= admin_t('Recent subscriptions', 'أحدث الاشتراكات') ?></h5>
              <a href="<?= e(admin_url('merchant_subscriptions.php')) ?>" class="btn btn-sm btn-light"><?= admin_t('View all', 'عرض الكل') ?></a>
            </div>
            <div class="table-responsive">
              <table class="table align-middle">
                <thead>
                  <tr>
                    <th><?= admin_t('Store', 'المتجر') ?></th><th><?= admin_t('Plan', 'الخطة') ?></th><th><?= admin_t('Status', 'الحالة') ?></th><th><?= admin_t('Ends', 'ينتهي في') ?></th><th><?= admin_t('Created', 'أُنشئ في') ?></th><th></th>
                  </tr>
                </thead>
                <tbody>
                  <?php
                  $subBadge = [
                      'pending'   => 'text-bg-warning',
                      'active'    => 'text-bg-success',
                      'expired'   => 'text-bg-secondary',
                      'cancelled' => 'text-bg-dark',
                  ];
                  $subLabels = [
                      'pending'   => admin_t('Pending', 'قيد الانتظار'),
                      'active'    => admin_t('Active', 'فعال'),
                      'expired'   => admin_t('Expired', 'منتهٍ'),
                      'cancelled' => admin_t('Cancelled', 'ملغي'),
                  ];
                  ?>
                  <?php foreach ($recentSubscriptions as $si => $s): ?>
                    <tr>
                      <td>
                        <div class="ap-storecell">
                          <span class="ap-avatar sm" style="background:<?= $apPalette[$si % count($apPalette)] ?>"><?= e(mb_substr((string)$s['store_name'], 0, 1, 'UTF-8')) ?></span>
                          <a href="<?= e(admin_url('merchant_subscriptions.php?store_id=' . (int)$s['store_id'])) ?>"
                             class="fw-semibold"><?= e($s['store_name']) ?></a>
                        </div>
                      </td>
                      <td><?= e((string)($s['plan_name'] ?? '—')) ?></td>
                      <td>
                        <span class="badge <?= e($subBadge[$s['status']] ?? 'text-bg-secondary') ?>">
                          <?= e($subLabels[$s['status']] ?? $s['status']) ?>
                        </span>
                      </td>
                      <td class="text-muted">
                        <small><?= !empty($s['ends_at']) ? e(format_date((string)$s['ends_at'], 'Y/m/d')) : '—' ?></small>
                      </td>
                      <td class="text-muted">
                        <small><?= e(format_date((string)$s['created_at'], 'Y/m/d')) ?></small>
                      </td>
                      <td class="text-end">
                        <a class="btn btn-sm btn-light"
                           href="<?= e(admin_url('merchant_subscriptions.php?store_id=' . (int)$s['store_id'])) ?>">
                          <i class="bi bi-eye"></i>
                        </a>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                  <?php if (!$recentSubscriptions): ?>
                    <tr><td colspan="6" class="text-center text-muted py-3">
                      <?= admin_t('No subscriptions yet.', 'لا توجد اشتراكات بعد.') ?>
                    </td></tr>
                  <?php endif; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="alert alert-info d-flex gap-2 align-items-start mt-3 mb-0">
      <i class="bi bi-info-circle-fill mt-1"></i>
      <span><?= admin_t('Every edit in “Landing page” and “Platform branding” appears immediately on the platform homepage.', 'كل تعديل في «الصفحة التعريفية» و«هوية المنصة» يظهر مباشرة على الصفحة الرئيسية للمنصة.') ?></span>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const ctx = document.getElementById('storesChart');
        if (!ctx) return;
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: <?= json_encode($labels) ?>,
                datasets: [{
                    label: <?= json_encode(admin_t('Stores', 'المتاجر'), JSON_UNESCAPED_UNICODE) ?>,
                    data:  <?= json_encode($values) ?>,
                    borderColor: '#5b4bff',
                    backgroundColor: 'rgba(91,75,255,.12)',
                    fill: true, tension: .35, borderWidth: 2,
                    pointBackgroundColor: '#5b4bff'
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
            }
        });
    });
    </script>
  <?php else: ?>
    <div class="alert alert-info d-flex justify-content-between align-items-center flex-wrap gap-2"><span><?= admin_t('The merchant control center is ready after the SaaS database migration is imported.', 'يصبح مركز إدارة التجار جاهزًا بعد استيراد ترحيل قاعدة بيانات SaaS.') ?></span><code>sql/merchant_saas_migration.sql</code></div>
  <?php endif; ?>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
