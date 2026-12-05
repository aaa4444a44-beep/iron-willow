<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin', 'editor');

$pageTitle = admin_t('Categories', 'التصنيفات');

// Delete handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    require_csrf();
    require_role('admin');

    $id = (int)($_POST['id'] ?? 0);
    $stmt = db()->prepare('SELECT name FROM categories WHERE id = :id');
    $stmt->execute([':id' => $id]);
    if ($c = $stmt->fetch()) {
        db()->prepare('DELETE FROM categories WHERE id = :id')->execute([':id' => $id]);
        log_activity('category.delete', 'Deleted category ' . $c['name']);
        flash('success', admin_t('Category deleted.', 'تم حذف التصنيف.'));
    } else {
        flash('warning', admin_t('Category not found.', 'التصنيف غير موجود.'));
    }
    admin_redirect('categories.php');
}

// Filters & pagination
$search  = trim((string)($_GET['q']      ?? ''));
$status  = trim((string)($_GET['status'] ?? ''));
$perPage = max(5, (int) setting('items_per_page', '10'));
$page    = max(1, (int) ($_GET['page'] ?? 1));
$offset  = ($page - 1) * $perPage;

$where = []; $params = [];
if ($search !== '') { $where[] = 'name LIKE :q';      $params[':q']      = "%$search%"; }
if (in_array($status, ['active', 'inactive'], true)) {
    $where[] = 'status = :st'; $params[':st'] = $status;
}
$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$stmt = db()->prepare("SELECT COUNT(*) FROM categories $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));

$stmt = db()->prepare(
    "SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count
     FROM categories c $whereSql ORDER BY c.created_at DESC LIMIT :lim OFFSET :off"
);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':off', $offset,  PDO::PARAM_INT);
$stmt->execute();
$rows = $stmt->fetchAll();

include __DIR__ . '/includes/header.php';
?>

<div class="card mb-3">
  <div class="card-body">
    <form class="row g-2 align-items-end" method="get">
      <div class="col-md-5">
        <label class="form-label small text-muted"><?= admin_t('Search', 'بحث') ?></label>
        <input type="text" name="q" class="form-control" value="<?= e($search) ?>" placeholder="<?= e(admin_t('Category name', 'اسم التصنيف')) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label small text-muted"><?= admin_t('Status', 'الحالة') ?></label>
        <select name="status" class="form-select">
          <option value=""><?= admin_t('All', 'الكل') ?></option>
          <option value="active"   <?= $status === 'active'   ? 'selected' : '' ?>><?= admin_t('Active', 'نشط') ?></option>
          <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>><?= admin_t('Inactive', 'غير نشط') ?></option>
        </select>
      </div>
      <div class="col-md-2 d-grid">
        <button class="btn btn-primary"><i class="bi bi-funnel"></i> <?= admin_t('Filter', 'تصفية') ?></button>
      </div>
    </form>
  </div>
</div>

<div class="card">
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h5 class="card-title mb-0"><?= $total === 1 ? admin_t('1 category', 'تصنيف واحد') : admin_t(number_format($total) . ' categories', number_format($total) . ' تصنيفات') ?></h5>
      <a class="btn btn-primary" href="<?= e(admin_url('category_form.php')) ?>">
        <i class="bi bi-plus-lg"></i> <?= admin_t('Add category', 'إضافة تصنيف') ?>
      </a>
    </div>

    <div class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr>
            <th><?= admin_t('Name', 'الاسم') ?></th><th><?= admin_t('Slug', 'المعرّف') ?></th><th><?= admin_t('Products', 'المنتجات') ?></th>
            <th><?= admin_t('Status', 'الحالة') ?></th><th><?= admin_t('Created', 'تاريخ الإنشاء') ?></th><th class="text-end"><?= admin_t('Actions', 'الإجراءات') ?></th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $c): ?>
            <tr>
              <td><span class="fw-semibold"><?= e($c['name']) ?></span></td>
              <td><code><?= e($c['slug']) ?></code></td>
              <td><span class="badge text-bg-light"><?= (int)$c['product_count'] ?></span></td>
              <td><span class="badge status-<?= e($c['status']) ?>"><?= $c['status'] === 'active' ? admin_t('Active', 'نشط') : admin_t('Inactive', 'غير نشط') ?></span></td>
              <td class="text-muted"><?= e(format_date($c['created_at'], 'M j, Y')) ?></td>
              <td class="text-end">
                <a class="btn btn-sm btn-light" href="<?= e(admin_url('category_form.php?id=' . (int)$c['id'])) ?>" title="<?= e(admin_t('Edit', 'تعديل')) ?>" aria-label="<?= e(admin_t('Edit category', 'تعديل التصنيف')) ?>">
                  <i class="bi bi-pencil"></i>
                </a>
                <?php if (has_role('admin')): ?>
                  <form method="post" class="d-inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                    <button class="btn btn-sm btn-outline-danger"
                            data-confirm="<?= e(admin_t('Delete this category? Products in it will be unlinked.', 'هل تريد حذف هذا التصنيف؟ ستتم إزالة ربط المنتجات به.')) ?>"
                            title="<?= e(admin_t('Delete', 'حذف')) ?>"
                            aria-label="<?= e(admin_t('Delete category', 'حذف التصنيف')) ?>">
                      <i class="bi bi-trash"></i>
                    </button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$rows): ?>
            <tr><td colspan="6" class="text-center text-muted py-4"><?= admin_t('No categories yet.', 'لا توجد تصنيفات بعد.') ?></td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php if ($pages > 1): $qs = $_GET; ?>
      <nav class="mt-3"><ul class="pagination justify-content-end mb-0">
        <?php for ($p = 1; $p <= $pages; $p++): $qs['page'] = $p; ?>
          <li class="page-item <?= $p === $page ? 'active' : '' ?>">
            <a class="page-link" href="?<?= e(http_build_query($qs)) ?>"><?= $p ?></a>
          </li>
        <?php endfor; ?>
      </ul></nav>
    <?php endif; ?>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
