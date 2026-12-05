<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin', 'editor');

function product_form_ini_bytes(string $value): int
{
    $value = trim($value);
    if ($value === '' || $value === '-1' || $value === '0') return PHP_INT_MAX;
    $unit = strtolower(substr($value, -1));
    $number = (float)$value;
    if ($unit === 'g') $number *= 1024;
    elseif ($unit === 'm') $number *= 1024 * 1024;
    elseif ($unit === 'k') $number *= 1024;
    return (int)min(PHP_INT_MAX, $number);
}

function product_form_multi_uploads(array $files): array
{
    if (!isset($files['name']) || !is_array($files['name'])) return [];
    $out = [];
    foreach ($files['name'] as $i => $name) {
        $error = (int)($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) continue;
        $out[] = [
            'name' => (string)$name,
            'tmp_name' => (string)($files['tmp_name'][$i] ?? ''),
            'size' => (int)($files['size'][$i] ?? 0),
            'error' => $error,
        ];
    }
    return $out;
}

$id = (int)($_GET['id'] ?? 0);
$pageTitle = $id ? admin_t('Edit Product', 'تعديل منتج') : admin_t('Add Product', 'إضافة منتج');
$errors = [];
$postWasTooLarge = false;
$galleryTableReady = false;
$variantTableReady = false;

$product = [
    'id' => 0, 'category_id' => null, 'name' => '', 'slug' => '', 'sku' => '',
    'short_description' => '', 'description' => '', 'price' => '0.00',
    'sale_price' => '', 'stock' => '0', 'image' => null,
    'status' => 'active', 'featured' => 0,
];
if ($id) {
    $stmt = db()->prepare('SELECT * FROM products WHERE id = :id');
    $stmt->execute([':id' => $id]);
    if (!($product = $stmt->fetch())) {
        flash('warning', admin_t('Product not found.', 'المنتج غير موجود.'));
        admin_redirect('products.php');
    }
}

$categories = db()->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();
$existingVariants = [];
try {
    $variantStmt = db()->prepare('SELECT * FROM product_variants WHERE product_id = :id ORDER BY sort_order, id');
    $variantStmt->execute([':id' => $id]);
    $existingVariants = $variantStmt->fetchAll();
    $variantTableReady = true;
} catch (Throwable $e) {
    $variantTableReady = false;
}
$galleryImages = [];
try {
    $galleryStmt = db()->prepare('SELECT id, image, sort_order FROM product_images WHERE product_id = :id ORDER BY sort_order, id');
    $galleryStmt->execute([':id' => $id]);
    $galleryImages = $galleryStmt->fetchAll();
    $galleryTableReady = true;
} catch (Throwable $e) {
    $galleryTableReady = false;
}
$availableImageFiles = [];
$imagesDirectory = UPLOADS_PATH . '/products';
if (is_dir($imagesDirectory) && is_readable($imagesDirectory)) {
    $allowedImageMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    foreach (scandir($imagesDirectory) ?: [] as $fileName) {
        if ($fileName === '.' || $fileName === '..' || basename($fileName) !== $fileName) continue;
        $filePath = $imagesDirectory . '/' . $fileName;
        if (!is_file($filePath) || !preg_match('/\.(jpe?g|png|gif|webp)$/i', $fileName)) continue;
        $mime = '';
        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = (string)$finfo->file($filePath);
        } elseif (function_exists('mime_content_type')) {
            $mime = (string)mime_content_type($filePath);
        }
        if (in_array($mime, $allowedImageMimes, true)) $availableImageFiles[$fileName] = true;
    }
}

$hasOptions = !empty($existingVariants);
$variantRows = $existingVariants ?: [[
    'option_label' => '', 'price' => '', 'stock' => '0', 'is_active' => 1,
]];
$uploadLimitBytes = min(4 * 1024 * 1024, product_form_ini_bytes((string)ini_get('upload_max_filesize')));
$postLimitBytes = product_form_ini_bytes((string)ini_get('post_max_size'));
$safeBatchBytes = $postLimitBytes === PHP_INT_MAX
    ? 12 * 1024 * 1024
    : max(0, min(12 * 1024 * 1024, $postLimitBytes - 512 * 1024));
$inlineImageLimitBytes = min($uploadLimitBytes, max(64 * 1024, (int)floor($safeBatchBytes * 0.70)));
$uploadLimitLabel = $uploadLimitBytes >= PHP_INT_MAX
    ? '4 MB'
    : rtrim(rtrim(number_format($uploadLimitBytes / 1048576, 1), '0'), '.') . ' MB';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($postLimitBytes !== PHP_INT_MAX && $contentLength > $postLimitBytes) {
        // PHP may discard all POST fields when post_max_size is exceeded. Reject safely
        // with an actionable message instead of reporting a misleading CSRF 403.
        $postWasTooLarge = true;
        $errors[] = admin_t('The image and data size exceeds the hosting limit (', 'حجم الصور والبيانات تجاوز الحد الذي تسمح به الاستضافة (')
            . e(ini_get('post_max_size')) . admin_t('). Reduce the image size or upload them in smaller batches.', '). قلّل حجم الصور أو ارفعها على دفعات أصغر.');
    } else {
        require_csrf();

        $name = trim((string)($_POST['name'] ?? ''));
        $slug = trim((string)($_POST['slug'] ?? ''));
        $sku = trim((string)($_POST['sku'] ?? ''));
        $categoryId = (int)($_POST['category_id'] ?? 0);
        $shortDescription = trim((string)($_POST['short_description'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $status = (string)($_POST['status'] ?? 'active');
        $featured = isset($_POST['featured']) ? 1 : 0;
        $hasOptions = isset($_POST['has_variants']) && (string)$_POST['has_variants'] === '1';
        $price = trim((string)($_POST['price'] ?? ($product['price'] ?? '0')));
        $salePrice = trim((string)($_POST['sale_price'] ?? ''));
        $stock = (int)($_POST['stock'] ?? ($product['stock'] ?? 0));

        if ($name === '') $errors[] = admin_t('Product name is required.', 'اسم المنتج مطلوب.');
        if (!in_array($status, ['active', 'inactive', 'draft'], true)) $status = 'active';
        if ($stock < 0) $errors[] = admin_t('Stock must be zero or greater.', 'يجب أن يكون المخزون صفرًا أو أكثر.');

        $preparedVariants = [];
        $activeVariantPrices = [];
        $totalVariantStock = 0;
        if ($hasOptions) {
            if (!$variantTableReady) {
                $errors[] = admin_t('The options table is missing. Open admin/migrate.php and run the migration first.', 'جدول المقاسات غير موجود. افتح admin/migrate.php وشغّل الترحيل أولًا.');
            }
            $labels = is_array($_POST['variant_label'] ?? null) ? $_POST['variant_label'] : [];
            $prices = is_array($_POST['variant_price'] ?? null) ? $_POST['variant_price'] : [];
            $stocks = is_array($_POST['variant_stock'] ?? null) ? $_POST['variant_stock'] : [];
            $activeFlags = is_array($_POST['variant_active'] ?? null) ? $_POST['variant_active'] : [];
            $seenLabels = [];
            $rowCount = max(count($labels), count($prices), count($stocks), count($activeFlags));
            $variantRows = [];
            for ($i = 0; $i < $rowCount; $i++) {
                $variantId = (int)($_POST['variant_id'][$i] ?? 0);
                $label = trim((string)($labels[$i] ?? ''));
                $variantPrice = trim((string)($prices[$i] ?? ''));
                $variantStockRaw = trim((string)($stocks[$i] ?? '0'));
                $isActive = (string)($activeFlags[$i] ?? '1') === '1' ? 1 : 0;
                if ($label === '' && $variantPrice === '') continue;
                $variantRows[] = [
                    'id' => $variantId, 'option_label' => $label, 'price' => $variantPrice,
                    'stock' => $variantStockRaw, 'is_active' => $isActive,
                ];
                $existingVariantIds = array_fill_keys(array_map(static fn($row) => (int)$row['id'], $existingVariants), true);
                if ($variantId > 0 && !isset($existingVariantIds[$variantId])) {
                    $errors[] = admin_t('One of the options could not be verified; refresh the page and try again.', 'تعذر التحقق من أحد المقاسات؛ حدّث الصفحة وأعد المحاولة.');
                    continue;
                }
                if ($label === '') {
                    $errors[] = admin_t('Enter a name for every option or size you added.', 'اكتب اسمًا لكل مقاس أو خيار أضفته.');
                    continue;
                }
                if (!is_numeric($variantPrice) || (float)$variantPrice < 0) {
                    $errors[] = admin_t('Enter a valid non-negative price for option «', 'أدخل سعرًا صحيحًا غير سالب للمقاس «') . e($label) . admin_t('».', '».');
                    continue;
                }
                if ($variantStockRaw === '' || !ctype_digit($variantStockRaw)) {
                    $errors[] = admin_t('Enter a valid stock quantity for option «', 'أدخل كمية مخزون صحيحة للمقاس «') . e($label) . admin_t('».', '».');
                    continue;
                }
                $normalizedLabel = function_exists('mb_strtolower')
                    ? mb_strtolower($label, 'UTF-8') : strtolower($label);
                if (isset($seenLabels[$normalizedLabel])) {
                    $errors[] = admin_t('The option name «', 'اسم المقاس «') . e($label) . admin_t('» is duplicated.', '» مكرر.');
                    continue;
                }
                $seenLabels[$normalizedLabel] = true;
                $preparedVariants[] = [
                    'id' => $variantId,
                    'label' => $label,
                    'price' => number_format((float)$variantPrice, 2, '.', ''),
                    'stock' => (int)$variantStockRaw,
                    'active' => $isActive,
                ];
                if ($isActive) {
                    $activeVariantPrices[] = (float)$variantPrice;
                    $totalVariantStock += (int)$variantStockRaw;
                }
            }
            if (!$preparedVariants) $errors[] = admin_t('Add at least one option with its full price.', 'أضف مقاسًا واحدًا على الأقل مع سعره الكامل.');
            if ($preparedVariants && !$activeVariantPrices) $errors[] = admin_t('Enable at least one option so it appears to customers.', 'فعّل مقاسًا واحدًا على الأقل ليظهر للزبائن.');
            if ($activeVariantPrices) {
                $price = (string)min($activeVariantPrices);
                $salePrice = '';
                $stock = $totalVariantStock;
            }
        } else {
            if (!is_numeric($price) || (float)$price < 0) $errors[] = admin_t('Enter a valid non-negative base price.', 'أدخل سعرًا أساسيًا صحيحًا غير سالب.');
            if ($salePrice !== '' && (!is_numeric($salePrice) || (float)$salePrice < 0)) {
                $errors[] = admin_t('The sale price must be a non-negative number or left blank.', 'سعر التخفيض يجب أن يكون رقمًا غير سالب أو يُترك فارغًا.');
            }
            if ($salePrice !== '' && is_numeric($salePrice) && is_numeric($price)
                && (float)$salePrice >= (float)$price) {
                $errors[] = admin_t('The sale price must be lower than the base price.', 'يجب أن يكون سعر التخفيض أقل من السعر الأساسي.');
            }
            $variantRows = [[
                'option_label' => '', 'price' => '', 'stock' => '0', 'is_active' => 1,
            ]];
        }

        if ($sku === '') {
            $skuStmt = db()->prepare('SELECT id FROM products WHERE sku = :sku LIMIT 1');
            do {
                $sku = 'SKU-' . strtoupper(bin2hex(random_bytes(4)));
                $skuStmt->execute([':sku' => $sku]);
            } while ($skuStmt->fetchColumn());
        } else {
            $skuStmt = db()->prepare('SELECT id FROM products WHERE sku = :sku AND id <> :id');
            $skuStmt->execute([':sku' => $sku, ':id' => $id]);
            if ($skuStmt->fetch()) $errors[] = admin_t('This SKU is already used by another product.', 'رمز المنتج مستخدم في منتج آخر.');
        }

        $deleteIds = array_values(array_unique(array_filter(
            array_map('intval', is_array($_POST['delete_image_ids'] ?? null) ? $_POST['delete_image_ids'] : []),
            static fn($value) => $value > 0
        )));
        $imageFile = $product['image'] ?? null;
        $existingMainSelection = trim((string)($_POST['existing_main_image'] ?? ''));
        if ($existingMainSelection !== '') {
            if (!isset($availableImageFiles[$existingMainSelection])) {
                $errors[] = admin_t('The selected main image is missing from the image folder or has an unsupported format.', 'الصورة الرئيسية المختارة غير موجودة في مجلد الصور أو صيغتها غير مقبولة.');
            } else {
                $imageFile = $existingMainSelection;
            }
        }
        $selectedGalleryNames = array_values(array_unique(array_filter(
            array_map(static fn($file) => trim((string)$file), is_array($_POST['existing_gallery_images'] ?? null) ? $_POST['existing_gallery_images'] : []),
            static fn($file) => $file !== ''
        )));
        foreach ($selectedGalleryNames as $selectedImage) {
            if (!isset($availableImageFiles[$selectedImage])) {
                $errors[] = admin_t('One of the selected gallery images is missing from the image folder or has an unsupported format.', 'إحدى صور المعرض المختارة غير موجودة في مجلد الصور أو صيغتها غير مقبولة.');
                break;
            }
        }
        $currentGalleryNames = [];
        foreach ($galleryImages as $galleryImage) {
            if (!in_array((int)$galleryImage['id'], $deleteIds ?? [], true)) {
                $currentGalleryNames[(string)$galleryImage['image']] = true;
            }
        }
        $newGalleryNames = [];
        foreach ($selectedGalleryNames as $selectedImage) {
            if ($selectedImage !== $imageFile && !isset($currentGalleryNames[$selectedImage])) {
                $newGalleryNames[] = $selectedImage;
            }
        }
        $mainUpload = null;
        $extraUploads = [];
        $imageMimeMap = [
            'image/jpeg' => 'jpg', 'image/png' => 'png',
            'image/gif' => 'gif', 'image/webp' => 'webp',
        ];
        $validateUpload = static function (array $file, string $label) use (&$errors, $uploadLimitBytes, $imageMimeMap): ?array {
            $error = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_NO_FILE) return null;
            if ($error !== UPLOAD_ERR_OK) {
                $messages = [
                    UPLOAD_ERR_INI_SIZE => admin_t('The file is larger than the PHP limit.', 'حجم الملف أكبر من حد PHP المسموح.'),
                    UPLOAD_ERR_FORM_SIZE => admin_t('The file exceeds the form limit.', 'حجم الملف تجاوز الحد المسموح في النموذج.'),
                    UPLOAD_ERR_PARTIAL => admin_t('The file upload was incomplete; try again.', 'لم يكتمل رفع الملف؛ أعد المحاولة.'),
                    UPLOAD_ERR_NO_TMP_DIR => admin_t('The temporary file directory is unavailable on the host.', 'مجلد الملفات المؤقتة غير متاح على الاستضافة.'),
                    UPLOAD_ERR_CANT_WRITE => admin_t('The server could not write the temporary file.', 'تعذرت كتابة الملف المؤقت على الخادم.'),
                    UPLOAD_ERR_EXTENSION => admin_t('A PHP extension stopped the file upload.', 'أوقفت إضافة في PHP عملية رفع الملف.'),
                ];
                $errors[] = $label . ': ' . ($messages[$error] ?? admin_t('The file could not be uploaded.', 'تعذر رفع الملف.'));
                return null;
            }
            $size = (int)($file['size'] ?? 0);
            if ($size < 1) {
                $errors[] = $label . ': ' . admin_t('The file is empty or could not be read.', 'الملف فارغ أو تعذر قراءته.');
                return null;
            }
            if ($uploadLimitBytes !== PHP_INT_MAX && $size > $uploadLimitBytes) {
                $maxMb = rtrim(rtrim(number_format($uploadLimitBytes / 1048576, 1), '0'), '.');
                $errors[] = $label . ': ' . admin_t('The per-image limit is ', 'الحد الأقصى للصورة الواحدة ') . $maxMb . ' MB' . admin_t(' according to the hosting settings.', ' حسب إعداد الاستضافة.');
                return null;
            }
            $tmp = (string)($file['tmp_name'] ?? '');
            if ($tmp === '' || !is_uploaded_file($tmp)) {
                $errors[] = $label . ': ' . admin_t('The server did not recognize the file as a valid upload.', 'لم يعتبر الخادم الملف مرفوعًا بصورة سليمة.');
                return null;
            }
            $mime = '';
            if (class_exists('finfo')) {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = (string)$finfo->file($tmp);
            } elseif (function_exists('mime_content_type')) {
                $mime = (string)mime_content_type($tmp);
            }
            if (!isset($imageMimeMap[$mime])) {
                $errors[] = $label . ': ' . admin_t('Accepted formats are JPG, PNG, GIF, or WEBP only.', 'الصيغ المقبولة JPG أو PNG أو GIF أو WEBP فقط.');
                return null;
            }
            return ['tmp_name' => $tmp, 'size' => $size, 'extension' => $imageMimeMap[$mime]];
        };

        if (isset($_FILES['image']) && (int)($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $mainUpload = $validateUpload($_FILES['image'], admin_t('Main image', 'الصورة الرئيسية'));
        }
        $rawExtraUploads = product_form_multi_uploads($_FILES['images'] ?? []);
        foreach ($rawExtraUploads as $uploadIndex => $upload) {
            $validated = $validateUpload($upload, admin_t('Additional image #', 'الصورة الإضافية رقم ') . ($uploadIndex + 1));
            if ($validated) $extraUploads[] = $validated;
        }
        $uploadBytes = ($mainUpload['size'] ?? 0);
        foreach ($extraUploads as $upload) $uploadBytes += $upload['size'];
        if ($uploadBytes > $safeBatchBytes) {
            $errors[] = admin_t('The total image size exceeds the safe limit for one request on this host. Upload fewer images at a time or reduce their size.', 'إجمالي الصور أكبر من الحد الآمن لطلب واحد على هذه الاستضافة. ارفع صورًا أقل في كل مرة أو صغّرها.');
        }
        if (count($extraUploads) > 8) $errors[] = admin_t('You can add up to 8 additional images per product.', 'يمكن إضافة 8 صور إضافية كحد أقصى لكل منتج.');

        $deletableImages = [];
        foreach ($galleryImages as $galleryImage) {
            if (in_array((int)$galleryImage['id'], $deleteIds, true)) $deletableImages[] = $galleryImage;
        }
        if ((!empty($extraUploads) || !empty($deleteIds) || !empty($newGalleryNames)) && !$galleryTableReady) {
            $errors[] = admin_t('Additional images are not enabled in the database. Open admin/migrate.php and run the migration first.', 'ميزة الصور الإضافية لم تُفعّل في قاعدة البيانات. افتح admin/migrate.php وشغّل الترحيل أولًا.');
        }
        if (count($galleryImages) - count($deletableImages) + count($newGalleryNames) + count($extraUploads) > 8) {
            $errors[] = admin_t('The maximum is 8 additional images per product. Delete old images or reduce the new ones.', 'الحد الأقصى هو 8 صور إضافية لكل منتج. احذف صورًا قديمة أو قلّل الصور الجديدة.');
        }

        if (!$errors && ($mainUpload || $extraUploads)) {
            $uploadDir = UPLOADS_PATH . '/products';
            if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0775, true)) {
                $errors[] = admin_t('Could not create the image folder: ', 'تعذر إنشاء مجلد الصور: ') . e($uploadDir);
            } elseif (!is_writable($uploadDir)) {
                $errors[] = admin_t('The image folder is not writable by the server: ', 'مجلد الصور غير قابل للكتابة من الخادم: ') . e($uploadDir);
            }
        }

        $createdFiles = [];
        if (!$errors && ($mainUpload || $extraUploads)) {
            $uploadDir = UPLOADS_PATH . '/products';
            if ($mainUpload) {
                $newMainName = 'p_' . bin2hex(random_bytes(12)) . '.' . $mainUpload['extension'];
                if (!move_uploaded_file($mainUpload['tmp_name'], $uploadDir . '/' . $newMainName)) {
                    $errors[] = admin_t('Could not save the main image. Check the image-folder permissions on the host.', 'تعذر حفظ الصورة الرئيسية. تحقق من صلاحيات مجلد الصور في الاستضافة.');
                } else {
                    $createdFiles[] = $newMainName;
                    $imageFile = $newMainName;
                }
            }
            foreach ($extraUploads as $upload) {
                $newExtraName = 'p_' . bin2hex(random_bytes(12)) . '.' . $upload['extension'];
                if (!move_uploaded_file($upload['tmp_name'], $uploadDir . '/' . $newExtraName)) {
                    $errors[] = admin_t('Could not save one of the additional images. Check the image-folder permissions on the host.', 'تعذر حفظ إحدى الصور الإضافية. تحقق من صلاحيات مجلد الصور في الاستضافة.');
                    break;
                }
                $createdFiles[] = $newExtraName;
            }
            if ($errors) {
                foreach ($createdFiles as $createdFile) @unlink($uploadDir . '/' . $createdFile);
                $createdFiles = [];
                $imageFile = $product['image'] ?? null;
            }
        }

        if (!$errors) {
            $finalSlug = $slug !== '' ? slugify($slug) : slugify($name);
            $finalSlug = unique_slug($finalSlug, 'products', $id);
            $data = [
                ':cid' => $categoryId > 0 ? $categoryId : null,
                ':name' => $name,
                ':slug' => $finalSlug,
                ':sku' => $sku,
                ':sd' => $shortDescription !== '' ? $shortDescription : null,
                ':d' => $description !== '' ? $description : null,
                ':price' => number_format((float)$price, 2, '.', ''),
                ':sp' => (!$hasOptions && $salePrice !== '') ? number_format((float)$salePrice, 2, '.', '') : null,
                ':stock' => $stock,
                ':img' => $imageFile,
                ':st' => $status,
                ':feat' => $featured,
            ];
            $oldMainImage = $product['image'] ?? null;
            $productId = $id;
            $pdo = db();
            try {
                $pdo->beginTransaction();
                if ($id) {
                    $data[':id'] = $id;
                    $pdo->prepare(
                        'UPDATE products SET category_id=:cid, name=:name, slug=:slug, sku=:sku,
                            short_description=:sd, description=:d, price=:price, sale_price=:sp,
                            stock=:stock, image=:img, status=:st, featured=:feat WHERE id=:id'
                    )->execute($data);
                } else {
                    $pdo->prepare(
                        'INSERT INTO products
                            (category_id, name, slug, sku, short_description, description,
                             price, sale_price, stock, image, status, featured)
                         VALUES (:cid, :name, :slug, :sku, :sd, :d,
                             :price, :sp, :stock, :img, :st, :feat)'
                    )->execute($data);
                    $productId = (int)$pdo->lastInsertId();
                }

                if ($variantTableReady) {
                    if ($hasOptions) {
                        $requestedVariantIds = [];
                        foreach ($preparedVariants as $variant) {
                            if ($variant['id'] > 0) $requestedVariantIds[$variant['id']] = true;
                        }
                        $deleteVariant = $pdo->prepare('DELETE FROM product_variants WHERE id = :id AND product_id = :product_id');
                        $moveVariantLabel = $pdo->prepare("UPDATE product_variants SET option_label = CONCAT('__sync_', id, '_', product_id, '_', UNIX_TIMESTAMP()) WHERE id = :id AND product_id = :product_id");
                        foreach ($existingVariants as $existingVariant) {
                            $existingVariantId = (int)$existingVariant['id'];
                            if (isset($requestedVariantIds[$existingVariantId])) {
                                $moveVariantLabel->execute([':id' => $existingVariantId, ':product_id' => $productId]);
                            } else {
                                $deleteVariant->execute([':id' => $existingVariantId, ':product_id' => $productId]);
                            }
                        }
                        $updateVariant = $pdo->prepare(
                            'UPDATE product_variants SET option_label=:label, price=:price, stock=:stock,
                                is_active=:active, sort_order=:sort_order
                             WHERE id=:id AND product_id=:product_id'
                        );
                        $insertVariant = $pdo->prepare(
                            'INSERT INTO product_variants (product_id, option_label, price, stock, is_active, sort_order)
                             VALUES (:product_id, :label, :price, :stock, :active, :sort_order)'
                        );
                        foreach ($preparedVariants as $sortOrder => $variant) {
                            $variantData = [
                                ':product_id' => $productId,
                                ':label' => $variant['label'],
                                ':price' => $variant['price'],
                                ':stock' => $variant['stock'],
                                ':active' => $variant['active'],
                                ':sort_order' => $sortOrder,
                            ];
                            if ($variant['id'] > 0) {
                                $variantData[':id'] = $variant['id'];
                                $updateVariant->execute($variantData);
                            } else {
                                $insertVariant->execute($variantData);
                            }
                        }
                    } else {
                        $pdo->prepare('DELETE FROM product_variants WHERE product_id = :id')->execute([':id' => $productId]);
                    }
                } elseif ($hasOptions) {
                    throw new RuntimeException(admin_t('The options table is missing; run the database migration first.', 'جدول المقاسات غير موجود؛ شغّل ترحيل قاعدة البيانات أولًا.'));
                }

                $deletedImageNames = [];
                if ($galleryTableReady) {
                    $deleteImage = $pdo->prepare('DELETE FROM product_images WHERE id = :image_id AND product_id = :product_id');
                    foreach ($deletableImages as $galleryImage) {
                        $deleteImage->execute([':image_id' => (int)$galleryImage['id'], ':product_id' => $productId]);
                        $deletedImageNames[] = (string)$galleryImage['image'];
                    }
                    $galleryFilesToAdd = $newGalleryNames;
                    foreach ($createdFiles as $createdFile) {
                        if ($createdFile !== $imageFile) $galleryFilesToAdd[] = $createdFile;
                    }
                    $galleryFilesToAdd = array_values(array_unique($galleryFilesToAdd));
                    if ($galleryFilesToAdd) {
                        $maxOrderStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), -1) FROM product_images WHERE product_id = :id');
                        $maxOrderStmt->execute([':id' => $productId]);
                        $nextOrder = (int)$maxOrderStmt->fetchColumn() + 1;
                        $insertImage = $pdo->prepare('INSERT INTO product_images (product_id, image, sort_order) VALUES (:product_id, :image, :sort_order)');
                        $imageExists = $pdo->prepare('SELECT COUNT(*) FROM product_images WHERE product_id = :product_id AND image = :image');
                        foreach ($galleryFilesToAdd as $createdFile) {
                            $imageExists->execute([':product_id' => $productId, ':image' => $createdFile]);
                            if ((int)$imageExists->fetchColumn() > 0) continue;
                            $insertImage->execute([
                                ':product_id' => $productId,
                                ':image' => $createdFile,
                                ':sort_order' => $nextOrder++,
                            ]);
                        }
                    }
                } elseif ($extraUploads) {
                    throw new RuntimeException(admin_t('The gallery table is missing; run the database migration first.', 'جدول معرض الصور غير موجود؛ شغّل ترحيل قاعدة البيانات أولًا.'));
                }
                $pdo->commit();

                // Keep image files in the library when changing/removing a product reference;
                // the same file may be reused by another product.

                log_activity($id ? 'product.update' : 'product.create', ($id ? 'Updated product ' : 'Created product ') . $name);
                flash('success', $id ? admin_t('Product updated successfully.', 'تم تحديث المنتج بنجاح.') : admin_t('Product added successfully.', 'تمت إضافة المنتج بنجاح.'));
                admin_redirect('products.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $uploadDir = UPLOADS_PATH . '/products';
                foreach ($createdFiles as $createdFile) @unlink($uploadDir . '/' . $createdFile);
                $imageFile = $oldMainImage;
                error_log('Product form save failed: ' . $e->getMessage());
                $errors[] = admin_t('Could not save the product to the database. Make sure admin/migrate.php has been run, then try again.', 'تعذر حفظ المنتج في قاعدة البيانات. تأكد من تشغيل admin/migrate.php، ثم أعد المحاولة.');
            }
        }

        $product = array_merge($product, [
            'name' => $name, 'slug' => $slug, 'sku' => $sku,
            'category_id' => $categoryId ?: null,
            'short_description' => $shortDescription, 'description' => $description,
            'price' => $price, 'sale_price' => $salePrice, 'stock' => $stock,
            'status' => $status, 'featured' => $featured,
            'image' => $imageFile ?? ($product['image'] ?? null),
        ]);
    }
}

include __DIR__ . '/includes/header.php';
?>
<div dir="rtl" class="text-start">
  <form method="post" enctype="application/x-www-form-urlencoded" autocomplete="off" id="productForm"
      data-upload-url="<?= e(admin_url('image_save.php')) ?>"
      data-max-upload-bytes="<?= (int)$safeBatchBytes ?>"
      data-max-image-bytes="<?= (int)$inlineImageLimitBytes ?>">
  <?= csrf_field() ?>
  <?php if (!empty($_POST['existing_main_image'])): ?>
    <input type="hidden" name="existing_main_image" value="<?= e((string)$_POST['existing_main_image']) ?>">
  <?php endif; ?>
  <?php if (is_array($_POST['existing_gallery_images'] ?? null)): ?>
    <?php foreach ($_POST['existing_gallery_images'] as $savedGalleryImage): ?>
      <input type="hidden" name="existing_gallery_images[]" value="<?= e((string)$savedGalleryImage) ?>">
    <?php endforeach; ?>
  <?php endif; ?>

  <?php foreach ($errors as $err): ?>
    <div class="alert alert-danger py-2"><?= e($err) ?></div>
  <?php endforeach; ?>
  <?php if (!$galleryTableReady): ?>
    <div class="alert alert-warning py-2"><?= admin_t('Additional images require a database migration. Open the ', 'معرض الصور الإضافية يحتاج إلى ترحيل قاعدة البيانات. افتح ') ?><a href="<?= e(admin_url('migrate.php')) ?>"><?= admin_t('migration page', 'صفحة الترحيل') ?></a><?= admin_t(' and run it once.', ' واضغط زر التشغيل مرة واحدة.') ?></div>
  <?php endif; ?>

  <div class="row g-3">
    <div class="col-lg-8">
      <div class="card mb-3">
        <div class="card-body">
          <h5 class="card-title mb-3"><?= admin_t('Product information', 'معلومات المنتج') ?></h5>
          <div class="row g-3">
            <div class="col-md-8">
              <label class="form-label"><?= admin_t('Product name', 'اسم المنتج') ?> <span class="text-danger">*</span></label>
              <input type="text" name="name" class="form-control" value="<?= e((string)$product['name']) ?>" required>
            </div>
            <div class="col-md-4">
              <label class="form-label"><?= admin_t('Product code (SKU)', 'رمز المنتج (SKU)') ?></label>
              <input type="text" name="sku" class="form-control" value="<?= e((string)($product['sku'] ?? '')) ?>" dir="ltr">
              <div class="form-text"><?= admin_t('A unique code is generated automatically if this field is left blank. You may also enter your own code.', 'يُنشأ رمز فريد تلقائيًا إذا تركت هذا الحقل فارغًا. ويمكنك إدخال رمزك الخاص.') ?></div>
            </div>
            <div class="col-md-8">
              <label class="form-label"><?= admin_t('Product URL', 'رابط المنتج') ?> <small class="text-muted"><?= admin_t('(generated automatically if blank)', '(يُنشأ تلقائيًا إذا تُرك فارغًا)') ?></small></label>
              <input type="text" name="slug" class="form-control" value="<?= e((string)$product['slug']) ?>" dir="ltr">
            </div>
            <div class="col-md-4">
              <label class="form-label"><?= admin_t('Category', 'الفئة') ?></label>
              <select name="category_id" class="form-select">
                <option value="0"><?= admin_t('— No category —', '— دون فئة —') ?></option>
                <?php foreach ($categories as $category): ?>
                  <option value="<?= (int)$category['id'] ?>" <?= (int)($product['category_id'] ?? 0) === (int)$category['id'] ? 'selected' : '' ?>><?= e((string)$category['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label"><?= admin_t('Short description', 'وصف مختصر') ?></label>
              <textarea name="short_description" class="form-control" rows="2" maxlength="500"><?= e((string)($product['short_description'] ?? '')) ?></textarea>
            </div>
            <div class="col-12">
              <label class="form-label"><?= admin_t('Full product description', 'وصف المنتج الكامل') ?></label>
              <textarea name="description" class="form-control" rows="6"><?= e((string)($product['description'] ?? '')) ?></textarea>
            </div>
          </div>
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-body">
          <h5 class="card-title mb-3"><?= admin_t('Pricing and inventory', 'السعر والمخزون') ?></h5>
          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" role="switch" id="has_variants" name="has_variants" value="1" <?= $hasOptions ? 'checked' : '' ?>>
            <label class="form-check-label fw-semibold" for="has_variants"><?= admin_t('This product has options or sizes with different prices', 'هذا المنتج له مقاسات أو خيارات بأسعار مختلفة') ?></label>
          </div>
          <div id="variantOptionsSection" <?= $hasOptions ? '' : 'hidden' ?>>
            <p class="text-muted small"><?= admin_t('Add each size and its full final price in dinars, together with its stock quantity. The customer-facing and order price will update automatically when a size is selected.', 'أضف كل مقاس وسعره النهائي الكامل بالدينار، مع كمية المخزون. السعر المعروض للزبون وسعر الطلب سيتغيران تلقائيًا عند اختيار المقاس.') ?></p>
            <div class="table-responsive">
              <table class="table table-sm align-middle">
                <thead><tr><th><?= admin_t('Size / option', 'المقاس / الخيار') ?></th><th><?= admin_t('Full price (DZD)', 'السعر الكامل (دج)') ?></th><th><?= admin_t('Stock', 'المخزون') ?></th><th><?= admin_t('Status', 'الحالة') ?></th><th></th></tr></thead>
                <tbody id="variantRows">
                  <?php foreach ($variantRows as $variantRow): ?>
                    <tr class="variant-row">
                      <td><input type="hidden" name="variant_id[]" value="<?= (int)($variantRow['id'] ?? 0) ?>"><input class="form-control" name="variant_label[]" value="<?= e((string)($variantRow['option_label'] ?? '')) ?>" placeholder="<?= e(admin_t('Example: 160 × 200', 'مثال: 160 × 200')) ?>" aria-label="<?= e(admin_t('Option name', 'اسم المقاس')) ?>"></td>
                      <td><input class="form-control" type="number" min="0" step="0.01" name="variant_price[]" value="<?= e((string)($variantRow['price'] ?? '')) ?>" placeholder="<?= e(admin_t('Example: 14800', 'مثال: 14800')) ?>" aria-label="<?= e(admin_t('Option price', 'سعر المقاس')) ?>"></td>
                      <td><input class="form-control" type="number" min="0" step="1" name="variant_stock[]" value="<?= e((string)($variantRow['stock'] ?? '0')) ?>" aria-label="<?= e(admin_t('Option stock', 'مخزون المقاس')) ?>"></td>
                      <td><select class="form-select" name="variant_active[]" aria-label="<?= e(admin_t('Option status', 'حالة المقاس')) ?>"><option value="1" <?= (int)($variantRow['is_active'] ?? 1) === 1 ? 'selected' : '' ?>><?= admin_t('Enabled', 'مفعّل') ?></option><option value="0" <?= (int)($variantRow['is_active'] ?? 1) !== 1 ? 'selected' : '' ?>><?= admin_t('Disabled', 'موقوف') ?></option></select></td>
                      <td><button type="button" class="btn btn-outline-danger btn-sm remove-variant" aria-label="<?= e(admin_t('Delete option', 'حذف المقاس')) ?>"><?= admin_t('Delete', 'حذف') ?></button></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <button type="button" class="btn btn-outline-primary btn-sm" id="addVariant"><i class="bi bi-plus-lg"></i> <?= admin_t('Add option', 'إضافة مقاس') ?></button>
          </div>
          <hr>
          <div class="row g-3">
            <div class="col-md-4" data-base-price-field>
              <label class="form-label"><?= admin_t('Base price (', 'السعر الأساسي (') ?><?= e(setting('currency_symbol', 'دج')) ?>)</label>
              <input type="number" step="0.01" min="0" name="price" class="form-control" value="<?= e((string)$product['price']) ?>" <?= $hasOptions ? 'disabled' : 'required' ?>>
              <div class="form-text"><?= admin_t('Used only when there are no options.', 'يُستخدم فقط إذا لم توجد مقاسات.') ?></div>
            </div>
            <div class="col-md-4" data-base-price-field>
              <label class="form-label"><?= admin_t('Sale price', 'سعر التخفيض') ?> <small class="text-muted"><?= admin_t('(optional)', '(اختياري)') ?></small></label>
              <input type="number" step="0.01" min="0" name="sale_price" class="form-control" value="<?= e((string)($product['sale_price'] ?? '')) ?>" <?= $hasOptions ? 'disabled' : '' ?>>
            </div>
            <div class="col-md-4" data-base-price-field>
              <label class="form-label"><?= admin_t('Total stock', 'المخزون الإجمالي') ?></label>
              <input type="number" step="1" min="0" name="stock" class="form-control" value="<?= e((string)($product['stock'] ?? 0)) ?>" <?= $hasOptions ? 'disabled' : '' ?>>
              <div class="form-text"><?= admin_t('With options, this is calculated from each option’s stock.', 'مع المقاسات يُحسب من مخزون كل مقاس.') ?></div>
            </div>
          </div>
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-body">
          <h5 class="card-title mb-3"><?= admin_t('Product images', 'صور المنتج') ?></h5>
          <label class="form-label"><?= admin_t('Main image', 'الصورة الرئيسية') ?></label>
          <div class="mb-3">
            <img src="<?= e(product_image_url($product['image'] ?? null)) ?>" class="img-fluid rounded border" style="max-height:220px;max-width:100%;object-fit:contain" alt="<?= e(admin_t('Main image preview', 'معاينة الصورة الرئيسية')) ?>">
          </div>
          <input type="file" name="image" id="productMainImageUpload" class="form-control" accept=".jpg,.jpeg,.png,.gif,.webp,image/jpeg,image/png,image/gif,image/webp">
          <div class="form-text"><?= admin_t('Choose an image from your device; it will be saved to the store and can then be selected as the main image. Accepted formats: JPG, PNG, GIF, and WEBP; limit per image: ', 'اختر صورة من جهازك؛ ستُحفظ في المتجر ثم يمكنك تحديدها كصورة رئيسية. الصيغ المقبولة JPG وPNG وGIF وWEBP؛ الحد لكل صورة ') ?><?= e($uploadLimitLabel) ?>.</div>
          <hr>
          <?php if ($galleryImages): ?>
            <div class="row g-2 mb-3">
              <?php foreach ($galleryImages as $galleryImage): ?>
                <div class="col-6 col-md-4">
                  <div class="border rounded p-2 h-100">
                    <img src="<?= e(product_image_url((string)$galleryImage['image'])) ?>" class="img-fluid rounded mb-2" style="height:120px;width:100%;object-fit:cover" alt="<?= e(admin_t('Additional product image', 'صورة إضافية للمنتج')) ?>">
                    <label class="form-check small mb-0">
                      <input type="checkbox" class="form-check-input" name="delete_image_ids[]" value="<?= (int)$galleryImage['id'] ?>">
                      <span class="form-check-label"><?= admin_t('Delete this image', 'حذف هذه الصورة') ?></span>
                    </label>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <p class="text-muted small"><?= admin_t('No additional images have been added yet.', 'لم تُضف صور إضافية بعد.') ?></p>
          <?php endif; ?>
          <input type="file" name="images[]" id="productGalleryImageUpload" class="form-control" accept=".jpg,.jpeg,.png,.gif,.webp,image/jpeg,image/png,image/gif,image/webp" multiple <?= $galleryTableReady ? '' : 'disabled' ?> title="<?= e(admin_t('Upload additional images', 'رفع صور إضافية')) ?>">
          <div class="form-text"><?= admin_t('You can upload up to 8 additional images directly from this page.', 'يمكن رفع حتى 8 صور إضافية من جهازك مباشرة من هذه الصفحة.') ?></div>
          <div id="imageUploadStatus" class="alert alert-info py-2 mt-3 mb-0" role="status" aria-live="polite" hidden></div>
        </div>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="card mb-3">
        <div class="card-body">
          <h6 class="card-title"><?= admin_t('Product status', 'حالة المنتج') ?></h6>
          <select name="status" class="form-select mb-3" title="<?= e(admin_t('Product status', 'حالة المنتج')) ?>">
            <option value="active" <?= ($product['status'] ?? 'active') === 'active' ? 'selected' : '' ?>><?= admin_t('Active — visible in store', 'نشط — ظاهر في المتجر') ?></option>
            <option value="draft" <?= ($product['status'] ?? 'active') === 'draft' ? 'selected' : '' ?>><?= admin_t('Draft', 'مسودة') ?></option>
            <option value="inactive" <?= ($product['status'] ?? 'active') === 'inactive' ? 'selected' : '' ?>><?= admin_t('Inactive', 'غير نشط') ?></option>
          </select>
          <div class="form-check">
            <input type="checkbox" name="featured" id="featured" class="form-check-input" value="1" <?= (int)($product['featured'] ?? 0) === 1 ? 'checked' : '' ?>>
            <label for="featured" class="form-check-label"><i class="bi bi-star-fill text-warning"></i> <?= admin_t('Featured product', 'منتج مميّز') ?></label>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-body">
          <button class="btn btn-primary w-100 mb-2" type="submit" title="<?= e($id ? admin_t('Save changes', 'حفظ التعديلات') : admin_t('Add product', 'إضافة المنتج')) ?>"><i class="bi bi-check2"></i> <?= $id ? admin_t('Save changes', 'حفظ التعديلات') : admin_t('Add product', 'إضافة المنتج') ?></button>
          <a href="<?= e(admin_url('products.php')) ?>" class="btn btn-light w-100 mb-2" title="<?= e(admin_t('Cancel', 'إلغاء')) ?>"><?= admin_t('Cancel', 'إلغاء') ?></a>
          <?php if ($id && !empty($product['slug'])): ?>
            <a href="<?= e(url('product.php?slug=' . urlencode((string)$product['slug']))) ?>" target="_blank" class="btn btn-outline-secondary w-100" title="<?= e(admin_t('View product in store', 'مشاهدة المنتج في المتجر')) ?>"><i class="bi bi-box-arrow-up-left"></i> <?= admin_t('View product in store', 'مشاهدة المنتج في المتجر') ?></a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</form>
</div>

<template id="variantRowTemplate">
  <tr class="variant-row">
    <td><input type="hidden" name="variant_id[]" value="0"><input class="form-control" name="variant_label[]" placeholder="<?= e(admin_t('Example: 160 × 200', 'مثال: 160 × 200')) ?>" aria-label="<?= e(admin_t('Option name', 'اسم المقاس')) ?>"></td>
    <td><input class="form-control" type="number" min="0" step="0.01" name="variant_price[]" placeholder="<?= e(admin_t('Example: 14800', 'مثال: 14800')) ?>" aria-label="<?= e(admin_t('Option price', 'سعر المقاس')) ?>"></td>
    <td><input class="form-control" type="number" min="0" step="1" name="variant_stock[]" value="0" aria-label="<?= e(admin_t('Option stock', 'مخزون المقاس')) ?>"></td>
    <td><select class="form-select" name="variant_active[]" aria-label="<?= e(admin_t('Option status', 'حالة المقاس')) ?>"><option value="1" selected><?= admin_t('Enabled', 'مفعّل') ?></option><option value="0"><?= admin_t('Disabled', 'موقوف') ?></option></select></td>
    <td><button type="button" class="btn btn-outline-danger btn-sm remove-variant" aria-label="<?= e(admin_t('Delete option', 'حذف المقاس')) ?>"><?= admin_t('Delete', 'حذف') ?></button></td>
  </tr>
</template>
<script>
(() => {
  const productForm = document.getElementById('productForm');
  const uploadStatus = document.getElementById('imageUploadStatus');
  const mainFileInput = document.getElementById('productMainImageUpload');
  const galleryFileInput = document.getElementById('productGalleryImageUpload');
  const uploadText = <?= json_encode([
      'tooLarge' => admin_t('One of the images exceeds the hosting limit. Choose a smaller image.', 'إحدى الصور أكبر من الحد الذي تسمح به الاستضافة. اختر صورة أصغر.'),
      'totalTooLarge' => admin_t('The total image size exceeds the safe limit. Upload fewer images at a time.', 'مجموع أحجام الصور أكبر من الحد الآمن. ارفع عددًا أقل من الصور في المرة الواحدة.'),
      'unsupportedBrowser' => admin_t('Your browser does not support image uploads from the admin panel. Update it or try another browser.', 'المتصفح لا يدعم رفع الصور من لوحة التحكم. حدّث المتصفح أو جرّب متصفحًا آخر.'),
      'saving' => admin_t('Saving image', 'جارٍ حفظ الصورة'),
      'of' => admin_t('of', 'من'),
      'keepOpen' => admin_t('Please keep this page open.', 'لا تغلق الصفحة.'),
      'readFailed' => admin_t('The image could not be read from the device.', 'تعذرت قراءة الصورة من الجهاز.'),
      'prepareFailed' => admin_t('The image could not be prepared for upload.', 'تعذر تجهيز الصورة للإرسال.'),
      'forbidden' => admin_t('The server rejected the image (403). Try a smaller image; if this persists, the host may also block this request.', 'الخادم رفض حفظ الصورة (403). جرّب صورة أصغر؛ إذا تكرر الخطأ فالاستضافة تمنع هذا الطلب أيضًا.'),
      'saveFailed' => admin_t('Could not save image', 'تعذر حفظ الصورة'),
      'saved' => admin_t('Images saved. Saving product data now…', 'تم حفظ الصور. جارٍ الآن حفظ بيانات المنتج…'),
      'uploadFailed' => admin_t('Could not upload images. Try again.', 'تعذر رفع الصور. أعد المحاولة.'),
  ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  let uploadingImages = false;
  const setUploadStatus = (message, type = 'info') => {
    if (!uploadStatus) return;
    uploadStatus.hidden = false;
    uploadStatus.className = `alert alert-${type} py-2 mt-3 mb-0`;
    uploadStatus.textContent = message;
  };
  const addMainImageChoice = (fileName) => {
    let input = productForm.querySelector('input[type="hidden"][name="existing_main_image"]');
    if (!input) {
      input = document.createElement('input');
      input.type = 'hidden';
      input.name = 'existing_main_image';
      productForm.appendChild(input);
    }
    input.value = fileName;
  };
  const addGalleryImageChoice = (fileName) => {
    const alreadyAdded = Array.from(productForm.querySelectorAll('input[name="existing_gallery_images[]"]'))
      .some((input) => input.value === fileName);
    if (alreadyAdded) return;
    const input = document.createElement('input');
    input.type = 'hidden';
    input.name = 'existing_gallery_images[]';
    input.value = fileName;
    input.dataset.uploadedGalleryChoice = '1';
    productForm.appendChild(input);
  };

  productForm?.addEventListener('submit', async (event) => {
    const mainFile = mainFileInput?.files?.[0] || null;
    const galleryFiles = Array.from(galleryFileInput?.files || []);
    const files = [...(mainFile ? [mainFile] : []), ...galleryFiles];
    if (!files.length) return;
    event.preventDefault();
    if (uploadingImages) return;

    const maxImageBytes = Number(productForm.dataset.maxImageBytes || 0);
    const maxUploadBytes = Number(productForm.dataset.maxUploadBytes || 0);
    if (files.some((file) => maxImageBytes > 0 && file.size > maxImageBytes)) {
      setUploadStatus(uploadText.tooLarge, 'danger');
      return;
    }
    if (maxUploadBytes > 0 && files.reduce((sum, file) => sum + file.size, 0) > maxUploadBytes) {
      setUploadStatus(uploadText.totalTooLarge, 'danger');
      return;
    }
    if (!window.fetch || !window.URLSearchParams || !window.FileReader) {
      setUploadStatus(uploadText.unsupportedBrowser, 'danger');
      return;
    }

    uploadingImages = true;
    const submitButtons = Array.from(productForm.querySelectorAll('button[type="submit"]'));
    submitButtons.forEach((button) => { button.disabled = true; });
    try {
      const csrfToken = productForm.querySelector('[name="_csrf"]')?.value || '';
      const uploads = [
        ...(mainFile ? [{ file: mainFile, kind: 'main' }] : []),
        ...galleryFiles.map((file) => ({ file, kind: 'gallery' }))
      ];
      for (let index = 0; index < uploads.length; index++) {
        const { file, kind } = uploads[index];
        setUploadStatus(`${uploadText.saving} ${index + 1} ${uploadText.of} ${uploads.length}… ${uploadText.keepOpen}`, 'info');
        const dataUrl = await new Promise((resolve, reject) => {
          const reader = new FileReader();
          reader.onload = () => resolve(String(reader.result || ''));
          reader.onerror = () => reject(new Error(uploadText.readFailed));
          reader.readAsDataURL(file);
        });
        const comma = dataUrl.indexOf(',');
        if (comma < 0) throw new Error(uploadText.prepareFailed);
        const body = new URLSearchParams();
        body.set('_csrf', csrfToken);
        body.set('kind', kind);
        body.set('image_data', dataUrl.slice(comma + 1));

        const response = await fetch(productForm.dataset.uploadUrl, {
          method: 'POST',
          body: body,
          credentials: 'same-origin',
          headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'
          }
        });
        const responseText = await response.text();
        let result = null;
        try { result = JSON.parse(responseText); } catch (_) {}
        if (!response.ok || !result || !result.ok) {
          if (response.status === 403 && !result) {
            throw new Error(uploadText.forbidden);
          }
          throw new Error((result && result.error) || `${uploadText.saveFailed} (HTTP ${response.status}).`);
        }
        if (kind === 'main' && result.file) addMainImageChoice(result.file);
        if (kind === 'gallery' && result.file) addGalleryImageChoice(result.file);
      }

      if (mainFileInput) mainFileInput.value = '';
      if (galleryFileInput) galleryFileInput.value = '';
      setUploadStatus(uploadText.saved, 'success');
      window.HTMLFormElement.prototype.submit.call(productForm);
    } catch (error) {
      setUploadStatus(error instanceof Error ? error.message : uploadText.uploadFailed, 'danger');
      submitButtons.forEach((button) => { button.disabled = false; });
      uploadingImages = false;
    }
  });

  const toggle = document.getElementById('has_variants');
  const section = document.getElementById('variantOptionsSection');
  const rows = document.getElementById('variantRows');
  const template = document.getElementById('variantRowTemplate');
  const addButton = document.getElementById('addVariant');
  const baseFields = document.querySelectorAll('[data-base-price-field] input');
  const updateMode = () => {
    const enabled = Boolean(toggle && toggle.checked);
    if (section) section.hidden = !enabled;
    baseFields.forEach((field) => {
      field.disabled = enabled;
      if (field.name === 'price') field.required = !enabled;
    });
  };
  toggle?.addEventListener('change', updateMode);
  addButton?.addEventListener('click', () => {
    if (!template || !rows) return;
    rows.appendChild(template.content.cloneNode(true));
  });
  rows?.addEventListener('click', (event) => {
    const button = event.target.closest('.remove-variant');
    if (button) button.closest('tr')?.remove();
  });
  updateMode();
})();
</script>
<?php include __DIR__ . '/includes/footer.php'; ?>
