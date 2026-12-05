<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin', 'editor');

$productId = (int)($_GET['product_id'] ?? $_POST['product_id'] ?? 0);
$productStmt = db()->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
$productStmt->execute([':id' => $productId]);
$product = $productStmt->fetch();
if (!$product) {
    flash('warning', admin_t('Product not found.', 'المنتج غير موجود.'));
    admin_redirect('products.php');
}
$pageTitle = admin_t('Product options', 'خيارات المنتج');
$errors = [];
$rows = [];

$loadRows = db()->prepare('SELECT * FROM product_variants WHERE product_id = :id ORDER BY sort_order, id');
$loadRows->execute([':id' => $productId]);
$rows = $loadRows->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $labels = $_POST['option_label'] ?? [];
    $prices = $_POST['option_price'] ?? [];
    $stocks = $_POST['option_stock'] ?? [];
    $enabled = $_POST['option_enabled'] ?? [];
    $rows = [];
    $seen = [];

    if (!is_array($labels) || !is_array($prices) || !is_array($stocks) || !is_array($enabled)) {
        $errors[] = admin_t('Invalid option data.', 'بيانات الخيارات غير صالحة.');
    } else {
        foreach ($labels as $index => $rawLabel) {
            $label = trim((string)$rawLabel);
            $rawPrice = trim((string)($prices[$index] ?? ''));
            $rawStock = trim((string)($stocks[$index] ?? '0'));
            $isActive = (string)($enabled[$index] ?? '0') === '1' ? 1 : 0;
            if ($label === '' && $rawPrice === '' && $rawStock === '') continue;
            if ($label === '') $errors[] = admin_t('Every configured option needs a name (for example 160 × 200 cm).', 'كل خيار مُعدّ يحتاج إلى اسم (مثل 160 × 200 سم).');
            if (!is_numeric($rawPrice) || (float)$rawPrice < 0) $errors[] = admin_t('Each option price must be a non-negative number.', 'يجب أن يكون سعر كل خيار رقمًا غير سالب.');
            if (!preg_match('/^\d+$/', $rawStock)) $errors[] = admin_t('Option stock must be a whole number of zero or more.', 'يجب أن يكون مخزون الخيار عددًا صحيحًا يساوي صفرًا أو أكثر.');
            $normalized = function_exists('mb_strtolower') ? mb_strtolower($label, 'UTF-8') : strtolower($label);
            if ($label !== '' && isset($seen[$normalized])) $errors[] = admin_t('Option names must be unique.', 'يجب أن تكون أسماء الخيارات فريدة.');
            $seen[$normalized] = true;
            $rows[] = [
                'option_label' => $label,
                'price' => is_numeric($rawPrice) ? number_format((float)$rawPrice, 2, '.', '') : '0.00',
                'stock' => ctype_digit($rawStock) ? (int)$rawStock : 0,
                'is_active' => $isActive,
            ];
        }
    }

    if (!$rows) $errors[] = admin_t('Add at least one option. You can leave stock at zero to mark an option unavailable.', 'أضف خيارًا واحدًا على الأقل. يمكنك ترك المخزون صفرًا لوضع الخيار كغير متاح.');
    if (!array_filter($rows, static fn($row) => $row['is_active'] === 1)) {
        $errors[] = admin_t('At least one option must be active.', 'يجب أن يكون خيار واحد على الأقل نشطًا.');
    }

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $pdo->prepare('SELECT id FROM products WHERE id = :id FOR UPDATE')->execute([':id' => $productId]);
            $pdo->prepare('DELETE FROM product_variants WHERE product_id = :id')->execute([':id' => $productId]);
            $insert = $pdo->prepare(
                'INSERT INTO product_variants (product_id, option_label, price, stock, is_active, sort_order)
                 VALUES (:product_id, :label, :price, :stock, :active, :sort_order)'
            );
            $activePrices = [];
            $totalStock = 0;
            foreach ($rows as $index => $row) {
                $insert->execute([
                    ':product_id' => $productId,
                    ':label' => $row['option_label'],
                    ':price' => $row['price'],
                    ':stock' => $row['stock'],
                    ':active' => $row['is_active'],
                    ':sort_order' => $index,
                ]);
                if ($row['is_active']) {
                    $activePrices[] = (float)$row['price'];
                    $totalStock += (int)$row['stock'];
                }
            }
            $minimumPrice = min($activePrices);
            $pdo->prepare('UPDATE products SET price = :price, sale_price = NULL, stock = :stock WHERE id = :id')
                ->execute([
                    ':price' => number_format($minimumPrice, 2, '.', ''),
                    ':stock' => $totalStock,
                    ':id' => $productId,
                ]);
            $pdo->commit();
            log_activity('product.variants.update', 'Updated options for ' . $product['name']);
            flash('success', admin_t('Product options saved. The product card now uses the lowest active option price.', 'تم حفظ خيارات المنتج. تستخدم بطاقة المنتج الآن أقل سعر لخيار نشط.'));
            admin_redirect('product_variants.php?product_id=' . $productId);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $errors[] = admin_t('Could not save options. Check that the direct-order database migration has been applied.', 'تعذر حفظ الخيارات. تحقق من تطبيق ترحيل قاعدة بيانات الطلب المباشر.');
            error_log('Variant save failed: ' . $e->getMessage());
        }
    }
}

if (!$rows) $rows = [['option_label' => '', 'price' => '', 'stock' => 0, 'is_active' => 1]];
include __DIR__ . '/includes/header.php';
?>
<div class="row">
  <div class="col-xl-10">
    <div class="card">
      <div class="card-body">
        <h5 class="card-title"><?= admin_t('Options for:', 'خيارات المنتج:') ?> <?= e($product['name']) ?></h5>
        <p class="text-muted"><?= admin_t('Add mattress sizes, foam densities, or other choices. Each option has its own price and stock. The buyer selects one on the product page.', 'أضف مقاسات المراتب أو كثافات الإسفنج أو خيارات أخرى. لكل خيار سعره ومخزونه الخاص، ويختار المشتري واحدًا منها في صفحة المنتج.') ?></p>
        <?php foreach ($errors as $error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endforeach; ?>
        <form method="post" id="optionsForm">
          <?= csrf_field() ?>
          <input type="hidden" name="product_id" value="<?= $productId ?>">
          <div id="optionRows">
            <?php foreach ($rows as $row): ?>
              <div class="row g-2 align-items-end option-row mb-2">
                <div class="col-md-5">
                  <label class="form-label"><?= admin_t('Option label', 'اسم الخيار') ?></label>
                  <input class="form-control" name="option_label[]" maxlength="150" value="<?= e((string)$row['option_label']) ?>" placeholder="<?= e(admin_t('160 × 200 cm — medium density', '160 × 200 سم — كثافة متوسطة')) ?>">
                </div>
                <div class="col-md-2">
                  <label class="form-label"><?= admin_t('Price', 'السعر') ?> (<?= e(setting('currency_symbol', 'دج')) ?>)</label>
                  <input class="form-control" type="number" min="0" step="0.01" name="option_price[]" value="<?= e((string)$row['price']) ?>">
                </div>
                <div class="col-md-2">
                  <label class="form-label"><?= admin_t('Stock', 'المخزون') ?></label>
                  <input class="form-control" type="number" min="0" step="1" name="option_stock[]" value="<?= (int)$row['stock'] ?>">
                </div>
                <div class="col-md-2">
                  <label class="form-label"><?= admin_t('Status', 'الحالة') ?></label>
                  <select class="form-select" name="option_enabled[]">
                    <option value="1" <?= (int)$row['is_active'] === 1 ? 'selected' : '' ?>><?= admin_t('Active', 'نشط') ?></option>
                    <option value="0" <?= (int)$row['is_active'] !== 1 ? 'selected' : '' ?>><?= admin_t('Hidden', 'مخفي') ?></option>
                  </select>
                </div>
                <div class="col-md-1 d-grid">
                  <button type="button" class="btn btn-outline-danger remove-option" aria-label="<?= e(admin_t('Remove option', 'إزالة الخيار')) ?>"><i class="bi bi-trash"></i></button>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
          <button type="button" id="addOption" class="btn btn-outline-secondary mt-2"><i class="bi bi-plus-lg"></i> <?= admin_t('Add option', 'إضافة خيار') ?></button>
          <hr>
          <button class="btn btn-primary"><i class="bi bi-check2"></i> <?= admin_t('Save options', 'حفظ الخيارات') ?></button>
          <a href="<?= e(admin_url('product_form.php?id=' . $productId)) ?>" class="btn btn-light"><?= admin_t('Back to product', 'العودة إلى المنتج') ?></a>
        </form>
      </div>
    </div>
  </div>
</div>
<template id="optionTemplate">
  <div class="row g-2 align-items-end option-row mb-2">
    <div class="col-md-5"><label class="form-label"><?= admin_t('Option label', 'اسم الخيار') ?></label><input class="form-control" name="option_label[]" maxlength="150" placeholder="<?= e(admin_t('160 × 200 cm — medium density', '160 × 200 سم — كثافة متوسطة')) ?>"></div>
    <div class="col-md-2"><label class="form-label"><?= admin_t('Price', 'السعر') ?> (<?= e(setting('currency_symbol', 'دج')) ?>)</label><input class="form-control" type="number" min="0" step="0.01" name="option_price[]"></div>
    <div class="col-md-2"><label class="form-label"><?= admin_t('Stock', 'المخزون') ?></label><input class="form-control" type="number" min="0" step="1" name="option_stock[]" value="0"></div>
    <div class="col-md-2"><label class="form-label"><?= admin_t('Status', 'الحالة') ?></label><select class="form-select" name="option_enabled[]"><option value="1"><?= admin_t('Active', 'نشط') ?></option><option value="0"><?= admin_t('Hidden', 'مخفي') ?></option></select></div>
    <div class="col-md-1 d-grid"><button type="button" class="btn btn-outline-danger remove-option" aria-label="<?= e(admin_t('Remove option', 'إزالة الخيار')) ?>"><i class="bi bi-trash"></i></button></div>
  </div>
</template>
<script>
document.getElementById('addOption').addEventListener('click', () => {
  document.getElementById('optionRows').appendChild(document.getElementById('optionTemplate').content.cloneNode(true));
});
document.getElementById('optionRows').addEventListener('click', (event) => {
  const button = event.target.closest('.remove-option');
  if (button) button.closest('.option-row').remove();
});
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
