<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin', 'editor');

$id        = (int)($_GET['id'] ?? 0);
$pageTitle = $id ? admin_t('Edit category', 'تعديل التصنيف') : admin_t('Add category', 'إضافة تصنيف');
$errors    = [];

$cat = ['id' => 0, 'name' => '', 'slug' => '', 'description' => '', 'status' => 'active'];
if ($id) {
    $stmt = db()->prepare('SELECT * FROM categories WHERE id = :id');
    $stmt->execute([':id' => $id]);
    if (!($cat = $stmt->fetch())) {
        flash('warning', admin_t('Category not found.', 'التصنيف غير موجود.'));
        admin_redirect('categories.php');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $name        = trim($_POST['name']        ?? '');
    $slug        = trim($_POST['slug']        ?? '');
    $description = trim($_POST['description'] ?? '');
    $status      = $_POST['status'] ?? 'active';

    if ($name === '') $errors[] = admin_t('Name is required.', 'الاسم مطلوب.');
    if (!in_array($status, ['active', 'inactive'], true)) $status = 'active';

    if (!$errors) {
        $slug = $slug !== '' ? slugify($slug) : slugify($name);
        $slug = unique_slug($slug, 'categories', $id);

        if ($id) {
            db()->prepare(
                'UPDATE categories SET name=:n, slug=:s, description=:d, status=:st WHERE id=:id'
            )->execute([
                ':n' => $name, ':s' => $slug, ':d' => $description,
                ':st' => $status, ':id' => $id,
            ]);
            log_activity('category.update', 'Updated category ' . $name);
            flash('success', admin_t('Category updated.', 'تم تحديث التصنيف.'));
        } else {
            db()->prepare(
                'INSERT INTO categories (name, slug, description, status)
                 VALUES (:n, :s, :d, :st)'
            )->execute([
                ':n' => $name, ':s' => $slug, ':d' => $description, ':st' => $status,
            ]);
            log_activity('category.create', 'Created category ' . $name);
            flash('success', admin_t('Category created.', 'تم إنشاء التصنيف.'));
        }
        admin_redirect('categories.php');
    }

    $cat = array_merge($cat, compact('name', 'slug', 'description', 'status'));
}

include __DIR__ . '/includes/header.php';
?>

<div class="row">
  <div class="col-lg-8">
    <div class="card">
      <div class="card-body">
        <h5 class="card-title mb-3"><?= $id ? admin_t('Edit category', 'تعديل التصنيف') : admin_t('Add new category', 'إضافة تصنيف جديد') ?></h5>

        <?php foreach ($errors as $err): ?>
          <div class="alert alert-danger py-2"><?= e($err) ?></div>
        <?php endforeach; ?>

        <form method="post" autocomplete="off" novalidate>
          <?= csrf_field() ?>

          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label"><?= admin_t('Name', 'الاسم') ?> <span class="text-danger">*</span></label>
              <input type="text" name="name" class="form-control"
                     value="<?= e($cat['name']) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label"><?= admin_t('Slug', 'المعرّف المختصر') ?> <small class="text-muted">(<?= admin_t('auto if blank', 'يُنشأ تلقائيًا إذا تُرك فارغًا') ?>)</small></label>
              <input type="text" name="slug" class="form-control"
                     value="<?= e($cat['slug']) ?>" placeholder="<?= e(admin_t('auto-generated', 'يُنشأ تلقائيًا')) ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label"><?= admin_t('Status', 'الحالة') ?></label>
              <select name="status" class="form-select">
                <option value="active"   <?= $cat['status'] === 'active'   ? 'selected' : '' ?>><?= admin_t('Active', 'نشط') ?></option>
                <option value="inactive" <?= $cat['status'] === 'inactive' ? 'selected' : '' ?>><?= admin_t('Inactive', 'غير نشط') ?></option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label"><?= admin_t('Description', 'الوصف') ?></label>
              <textarea name="description" class="form-control" rows="4"><?= e($cat['description'] ?? '') ?></textarea>
            </div>
          </div>

          <div class="mt-4 d-flex gap-2">
            <button class="btn btn-primary"><i class="bi bi-check2"></i>
              <?= $id ? admin_t('Save changes', 'حفظ التغييرات') : admin_t('Create category', 'إنشاء التصنيف') ?></button>
            <a href="<?= e(admin_url('categories.php')) ?>" class="btn btn-light"><?= admin_t('Cancel', 'إلغاء') ?></a>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
