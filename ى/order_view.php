<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin', 'editor');

$id = (int)($_GET['id'] ?? 0);

$stmt = db()->prepare('SELECT * FROM orders WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$order = $stmt->fetch();

if (!$order) {
    flash('warning', admin_t('Order not found.', 'الطلب غير موجود.'));
    admin_redirect('orders.php');
}

$pageTitle = admin_t('Order', 'الطلب') . ' ' . $order['order_number'];

$allowedStatuses = ['pending', 'processing', 'shipped', 'completed', 'cancelled'];
$statusLabels = [
    'pending'    => admin_t('Pending', 'قيد الانتظار'),
    'processing' => admin_t('Processing', 'قيد المعالجة'),
    'shipped'    => admin_t('Shipped', 'تم الشحن'),
    'completed'  => admin_t('Completed', 'مكتمل'),
    'cancelled'  => admin_t('Cancelled', 'ملغى'),
];

// ----- Status update -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_status') {
    require_csrf();
    $newStatus = $_POST['status'] ?? '';
    if (!in_array($newStatus, $allowedStatuses, true)) {
        flash('danger', admin_t('Invalid status.', 'الحالة غير صالحة.'));
    } elseif ($newStatus === $order['status']) {
        flash('info', admin_t('Status unchanged.', 'لم تتغير الحالة.'));
    } else {
        db()->prepare('UPDATE orders SET status = :s WHERE id = :id')
            ->execute([':s' => $newStatus, ':id' => $id]);
        log_activity(
            'order.status',
            'Order ' . $order['order_number']
            . ' status: ' . $order['status'] . ' → ' . $newStatus
        );
        flash(
            'success',
            admin_t('Order status updated to ', 'تم تحديث حالة الطلب إلى ')
            . ($statusLabels[$newStatus] ?? ucfirst($newStatus)) . '.'
        );
    }
    admin_redirect('order_view.php?id=' . $id);
}

$stmt = db()->prepare('SELECT * FROM order_items WHERE order_id = :id');
$stmt->execute([':id' => $id]);
$items = $stmt->fetchAll();

$statusBadge = [
    'pending'    => 'text-bg-warning',
    'processing' => 'text-bg-info',
    'shipped'    => 'text-bg-primary',
    'completed'  => 'text-bg-success',
    'cancelled'  => 'text-bg-secondary',
];
$formatAdminDate = static function (string $value, bool $withAt = false): string {
    $timestamp = strtotime($value);
    if (admin_language() !== 'ar') {
        return date($withAt ? 'M j, Y \a\t g:i a' : 'M j, Y g:i a', $timestamp);
    }

    $arabicMonths = [
        1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل',
        5 => 'مايو', 6 => 'يونيو', 7 => 'يوليو', 8 => 'أغسطس',
        9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر',
    ];
    $period = date('a', $timestamp) === 'am' ? 'ص' : 'م';
    return date('j', $timestamp) . ' ' . $arabicMonths[(int)date('n', $timestamp)]
        . ' ' . date('Y', $timestamp)
        . ($withAt ? ' ' . admin_t('at', 'في') : '')
        . ' ' . date('g:i', $timestamp) . ' ' . $period;
};

include __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between flex-wrap align-items-center mb-3 gap-2">
  <div>
    <a href="<?= e(admin_url('orders.php')) ?>" class="text-decoration-none">
      <i class="bi bi-arrow-left"></i> <?= admin_t('Back to orders', 'العودة إلى الطلبات') ?>
    </a>
    <h3 class="mt-1 mb-0">
      <?= admin_t('Order', 'الطلب') ?> <?= e($order['order_number']) ?>
      <span class="badge <?= e($statusBadge[$order['status']] ?? 'text-bg-secondary') ?> align-middle ms-2">
        <?= e($statusLabels[$order['status']] ?? ucfirst($order['status'])) ?>
      </span>
    </h3>
    <div class="text-muted small">
      <?= admin_t('Placed', 'تاريخ الطلب') ?> <?= e($formatAdminDate($order['created_at'], true)) ?>
    </div>
  </div>

  <form method="post" class="d-flex gap-2">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="update_status">
    <select name="status" class="form-select" style="width:auto">
      <?php foreach ($allowedStatuses as $s): ?>
        <option value="<?= $s ?>" <?= $order['status'] === $s ? 'selected' : '' ?>>
          <?= e($statusLabels[$s] ?? ucfirst($s)) ?>
        </option>
      <?php endforeach; ?>
    </select>
    <button class="btn btn-primary"><i class="bi bi-check2"></i> <?= admin_t('Update status', 'تحديث الحالة') ?></button>
  </form>
</div>

<div class="row g-3 mb-3">
  <div class="col-md-4">
    <div class="card h-100">
      <div class="card-body">
        <h6 class="text-muted text-uppercase small"><?= admin_t('Customer', 'العميل') ?></h6>
        <div class="fw-semibold"><?= e($order['customer_name']) ?></div>
        <div>
          <a href="mailto:<?= e($order['customer_email']) ?>"><?= e($order['customer_email']) ?></a>
        </div>
        <?php if (!empty($order['customer_phone'])): ?>
          <div>
            <a href="tel:<?= e($order['customer_phone']) ?>"><?= e($order['customer_phone']) ?></a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="card h-100">
      <div class="card-body">
        <h6 class="text-muted text-uppercase small"><?= admin_t('Shipping', 'الشحن') ?></h6>
        <div><?= nl2br(e($order['shipping_address'])) ?></div>
        <div>
          <?= e(trim(($order['shipping_city'] ?? '') . ' ' . ($order['shipping_zip'] ?? ''))) ?>
        </div>
        <?php if (!empty($order['shipping_country'])): ?>
          <div><?= e($order['shipping_country']) ?></div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-md-4">
    <div class="card h-100">
      <div class="card-body">
        <h6 class="text-muted text-uppercase small"><?= admin_t('Payment', 'الدفع') ?></h6>
        <div class="fw-semibold">
          <?= e($order['payment_method'] === 'cod'
              ? admin_t('Cash on Delivery', 'الدفع عند الاستلام')
              : admin_t('Bank Transfer', 'تحويل بنكي')) ?>
        </div>
        <div class="text-muted small">
          <?= admin_t('Last updated', 'آخر تحديث') ?> <?= e($formatAdminDate($order['updated_at'])) ?>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="card mb-3">
  <div class="card-body">
    <h5 class="card-title"><?= admin_t('Items', 'العناصر') ?></h5>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr>
            <th style="width:60px"></th>
            <th><?= admin_t('Product', 'المنتج') ?></th>
            <th><?= admin_t('SKU', 'رمز المنتج') ?></th>
            <th class="text-end"><?= admin_t('Unit price', 'سعر الوحدة') ?></th>
            <th class="text-center"><?= admin_t('Qty', 'الكمية') ?></th>
            <th class="text-end"><?= admin_t('Subtotal', 'المجموع الفرعي') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $i): ?>
            <tr>
              <td>
                <img src="<?= e(product_image_url($i['product_image'])) ?>"
                     class="rounded" width="44" height="44" style="object-fit:cover"
                     alt="<?= e(admin_t('Product image', 'صورة المنتج')) ?>">
              </td>
              <td>
                <?php if ($i['product_id']): ?>
                  <a href="<?= e(admin_url('product_form.php?id=' . (int)$i['product_id'])) ?>"
                     class="fw-semibold text-reset"><?= e($i['product_name']) ?></a>
                <?php else: ?>
                  <span class="fw-semibold"><?= e($i['product_name']) ?></span>
                  <span class="badge text-bg-secondary ms-1"><?= admin_t('Deleted', 'محذوف') ?></span>
                <?php endif; ?>
              </td>
              <td><code><?= e($i['product_sku'] ?: '—') ?></code></td>
              <td class="text-end"><?= e(price((float)$i['unit_price'])) ?></td>
              <td class="text-center"><?= (int)$i['quantity'] ?></td>
              <td class="text-end fw-semibold"><?= e(price((float)$i['line_total'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr>
            <td colspan="5" class="text-end"><?= admin_t('Subtotal', 'المجموع الفرعي') ?></td>
            <td class="text-end"><?= e(price((float)$order['subtotal'])) ?></td>
          </tr>
          <tr>
            <td colspan="5" class="text-end"><?= admin_t('Shipping', 'الشحن') ?></td>
            <td class="text-end">
              <?= ((float)$order['shipping_fee'] > 0)
                    ? e(price((float)$order['shipping_fee']))
                    : '<span class="text-success">' . admin_t('Free', 'مجانًا') . '</span>' ?>
            </td>
          </tr>
          <tr class="fs-5 fw-bold">
            <td colspan="5" class="text-end"><?= admin_t('Total', 'الإجمالي') ?></td>
            <td class="text-end"><?= e(price((float)$order['total'])) ?></td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>
</div>

<?php if (!empty($order['notes'])): ?>
  <div class="card mb-3">
    <div class="card-body">
      <h6 class="text-muted text-uppercase small"><?= admin_t('Customer note', 'ملاحظة العميل') ?></h6>
      <p class="mb-0"><?= nl2br(e($order['notes'])) ?></p>
    </div>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
