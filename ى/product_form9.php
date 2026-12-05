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
$pageTitle = $id ? 'تعديل منتج' : 'إضافة منتج';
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
        flash('warning', 'المنتج غير موجود.');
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
$uploadLimitLabel = $uploadLimitBytes >= PHP_INT_MAX
    ? '4 MB'
    : rtrim(rtrim(number_format($uploadLimitBytes / 1048576, 1), '0'), '.') . ' MB';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($postLimitBytes !== PHP_INT_MAX && $contentLength > $postLimitBytes) {
        // PHP may discard all POST fields when post_max_size is exceeded. Reject safely
        // with an actionable message instead of reporting a misleading CSRF 403.
        $postWasTooLarge = true;
        $errors[] = 'حجم الصور والبيانات تجاوز الحد الذي تسمح به الاستضافة ('
            . e(ini_get('post_max_size')) . '). قلّل حجم الصور أو ارفعها على دفعات أصغر.';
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

        if ($name === '') $errors[] = 'اسم المنتج مطلوب.';
        if (!in_array($status, ['active', 'inactive', 'draft'], true)) $status = 'active';
        if ($stock < 0) $errors[] = 'يجب أن يكون المخزون صفرًا أو أكثر.';

        $preparedVariants = [];
        $activeVariantPrices = [];
        $totalVariantStock = 0;
        if ($hasOptions) {
            if (!$variantTableReady) {
                $errors[] = 'جدول المقاسات غير موجود. افتح admin/migrate.php وشغّل الترحيل أولًا.';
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
                    $errors[] = 'تعذر التحقق من أحد المقاسات؛ حدّث الصفحة وأعد المحاولة.';
                    continue;
                }
                if ($label === '') {
                    $errors[] = 'اكتب اسمًا لكل مقاس أو خيار أضفته.';
                    continue;
                }
                if (!is_numeric($variantPrice) || (float)$variantPrice < 0) {
                    $errors[] = 'أدخل سعرًا صحيحًا غير سالب للمقاس «' . e($label) . '».';
                    continue;
                }
                if ($variantStockRaw === '' || !ctype_digit($variantStockRaw)) {
                    $errors[] = 'أدخل كمية مخزون صحيحة للمقاس «' . e($label) . '».';
                    continue;
                }
                $normalizedLabel = function_exists('mb_strtolower')
                    ? mb_strtolower($label, 'UTF-8') : strtolower($label);
                if (isset($seenLabels[$normalizedLabel])) {
                    $errors[] = 'اسم المقاس «' . e($label) . '» مكرر.';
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
            if (!$preparedVariants) $errors[] = 'أضف مقاسًا واحدًا على الأقل مع سعره الكامل.';
            if ($preparedVariants && !$activeVariantPrices) $errors[] = 'فعّل مقاسًا واحدًا على الأقل ليظهر للزبائن.';
            if ($activeVariantPrices) {
                $price = (string)min($activeVariantPrices);
                $salePrice = '';
                $stock = $totalVariantStock;
            }
        } else {
            if (!is_numeric($price) || (float)$price < 0) $errors[] = 'أدخل سعرًا أساسيًا صحيحًا غير سالب.';
            if ($salePrice !== '' && (!is_numeric($salePrice) || (float)$salePrice < 0)) {
                $errors[] = 'سعر التخفيض يجب أن يكون رقمًا غير سالب أو يُترك فارغًا.';
            }
            if ($salePrice !== '' && is_numeric($salePrice) && is_numeric($price)
                && (float)$salePrice >= (float)$price) {
                $errors[] = 'يجب أن يكون سعر التخفيض أقل من السعر الأساسي.';
            }
            $variantRows = [[
                'option_label' => '', 'price' => '', 'stock' => '0', 'is_active' => 1,
            ]];
        }

        if ($sku !== '') {
            $skuStmt = db()->prepare('SELECT id FROM products WHERE sku = :sku AND id <> :id');
            $skuStmt->execute([':sku' => $sku, ':id' => $id]);
            if ($skuStmt->fetch()) $errors[] = 'رقم SKU مستخدم في منتج آخر.';
        }

        $deleteIds = array_values(array_unique(array_filter(
            array_map('intval', is_array($_POST['delete_image_ids'] ?? null) ? $_POST['delete_image_ids'] : []),
            static fn($value) => $value > 0
        )));
        $imageFile = $product['image'] ?? null;
        $existingMainSelection = trim((string)($_POST['existing_main_image'] ?? ''));
        if ($existingMainSelection !== '') {
            if (!isset($availableImageFiles[$existingMainSelection])) {
                $errors[] = 'الصورة الرئيسية المختارة غير موجودة في مجلد الصور أو صيغتها غير مقبولة.';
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
                $errors[] = 'إحدى صور المعرض المختارة غير موجودة في مجلد الصور أو صيغتها غير مقبولة.';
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
                    UPLOAD_ERR_INI_SIZE => 'حجم الملف أكبر من حد PHP المسموح.',
                    UPLOAD_ERR_FORM_SIZE => 'حجم الملف تجاوز الحد المسموح في النموذج.',
                    UPLOAD_ERR_PARTIAL => 'لم يكتمل رفع الملف؛ أعد المحاولة.',
                    UPLOAD_ERR_NO_TMP_DIR => 'مجلد الملفات المؤقتة غير متاح على الاستضافة.',
                    UPLOAD_ERR_CANT_WRITE => 'تعذرت كتابة الملف المؤقت على الخادم.',
                    UPLOAD_ERR_EXTENSION => 'أوقفت إضافة في PHP عملية رفع الملف.',
                ];
                $errors[] = $label . ': ' . ($messages[$error] ?? 'تعذر رفع الملف.');
                return null;
            }
            $size = (int)($file['size'] ?? 0);
            if ($size < 1) {
                $errors[] = $label . ': الملف فارغ أو تعذر قراءته.';
                return null;
            }
            if ($uploadLimitBytes !== PHP_INT_MAX && $size > $uploadLimitBytes) {
                $maxMb = rtrim(rtrim(number_format($uploadLimitBytes / 1048576, 1), '0'), '.');
                $errors[] = $label . ': الحد الأقصى للصورة الواحدة ' . $maxMb . ' MB حسب إعداد الاستضافة.';
                return null;
            }
            $tmp = (string)($file['tmp_name'] ?? '');
            if ($tmp === '' || !is_uploaded_file($tmp)) {
                $errors[] = $label . ': لم يعتبر الخادم الملف مرفوعًا بصورة سليمة.';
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
                $errors[] = $label . ': الصيغ المقبولة JPG أو PNG أو GIF أو WEBP فقط.';
                return null;
            }
            return ['tmp_name' => $tmp, 'size' => $size, 'extension' => $imageMimeMap[$mime]];
        };

        if (isset($_FILES['image']) && (int)($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $mainUpload = $validateUpload($_FILES['image'], 'الصورة الرئيسية');
        }
        $rawExtraUploads = product_form_multi_uploads($_FILES['images'] ?? []);
        foreach ($rawExtraUploads as $uploadIndex => $upload) {
            $validated = $validateUpload($upload, 'الصورة الإضافية رقم ' . ($uploadIndex + 1));
            if ($validated) $extraUploads[] = $validated;
        }
        $uploadBytes = ($mainUpload['size'] ?? 0);
        foreach ($extraUploads as $upload) $uploadBytes += $upload['size'];
        if ($uploadBytes > $safeBatchBytes) {
            $errors[] = 'إجمالي الصور أكبر من الحد الآمن لطلب واحد على هذه الاستضافة. ارفع صورًا أقل في كل مرة أو صغّرها.';
        }
        if (count($extraUploads) > 8) $errors[] = 'يمكن إضافة 8 صور إضافية كحد أقصى لكل منتج.';

        $deletableImages = [];
        foreach ($galleryImages as $galleryImage) {
            if (in_array((int)$galleryImage['id'], $deleteIds, true)) $deletableImages[] = $galleryImage;
        }
        if ((!empty($extraUploads) || !empty($deleteIds) || !empty($newGalleryNames)) && !$galleryTableReady) {
            $errors[] = 'ميزة الصور الإضافية لم تُفعّل في قاعدة البيانات. افتح admin/migrate.php وشغّل الترحيل أولًا.';
        }
        if (count($galleryImages) - count($deletableImages) + count($newGalleryNames) + count($extraUploads) > 8) {
            $errors[] = 'الحد الأقصى هو 8 صور إضافية لكل منتج. احذف صورًا قديمة أو قلّل الصور الجديدة.';
        }

        if (!$errors && ($mainUpload || $extraUploads)) {
            $uploadDir = UPLOADS_PATH . '/products';
            if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0775, true)) {
                $errors[] = 'تعذر إنشاء مجلد الصور: ' . e($uploadDir);
            } elseif (!is_writable($uploadDir)) {
                $errors[] = 'مجلد الصور غير قابل للكتابة من الخادم: ' . e($uploadDir);
            }
        }

        $createdFiles = [];
        if (!$errors && ($mainUpload || $extraUploads)) {
            $uploadDir = UPLOADS_PATH . '/products';
            if ($mainUpload) {
                $newMainName = 'p_' . bin2hex(random_bytes(12)) . '.' . $mainUpload['extension'];
                if (!move_uploaded_file($mainUpload['tmp_name'], $uploadDir . '/' . $newMainName)) {
                    $errors[] = 'تعذر حفظ الصورة الرئيسية. تحقق من صلاحيات مجلد الصور في الاستضافة.';
                } else {
                    $createdFiles[] = $newMainName;
                    $imageFile = $newMainName;
                }
            }
            foreach ($extraUploads as $upload) {
                $newExtraName = 'p_' . bin2hex(random_bytes(12)) . '.' . $upload['extension'];
                if (!move_uploaded_file($upload['tmp_name'], $uploadDir . '/' . $newExtraName)) {
                    $errors[] = 'تعذر حفظ إحدى الصور الإضافية. تحقق من صلاحيات مجلد الصور في الاستضافة.';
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
                ':sku' => $sku !== '' ? $sku : null,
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
                    throw new RuntimeException('جدول المقاسات غير موجود؛ شغّل ترحيل قاعدة البيانات أولًا.');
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
                    throw new RuntimeException('جدول معرض الصور غير موجود؛ شغّل ترحيل قاعدة البيانات أولًا.');
                }
                $pdo->commit();

                // Keep image files in the library when changing/removing a product reference;
                // the same file may be reused by another product.

                log_activity($id ? 'product.update' : 'product.create', ($id ? 'Updated product ' : 'Created product ') . $name);
                flash('success', $id ? 'تم تحديث المنتج بنجاح.' : 'تمت إضافة المنتج بنجاح.');
                admin_redirect('products.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $uploadDir = UPLOADS_PATH . '/products';
                foreach ($createdFiles as $createdFile) @unlink($uploadDir . '/' . $createdFile);
                $imageFile = $oldMainImage;
                error_log('Product form save failed: ' . $e->getMessage());
                $errors[] = 'تعذر حفظ المنتج في قاعدة البيانات. تأكد من تشغيل admin/migrate.php، ثم أعد المحاولة.';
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
<div dir="rtl" class="text-end">
<form method="post" enctype="application/x-www-form-urlencoded" autocomplete="off" id="productForm"
      data-upload-url="<?= e(admin_url('product_image_upload.php')) ?>"
      data-max-upload-bytes="<?= (int)$safeBatchBytes ?>"
      data-max-image-bytes="<?= (int)$uploadLimitBytes ?>">
  <?= csrf_field() ?>

  <?php foreach ($errors as $err): ?>
    <div class="alert alert-danger py-2"><?= e($err) ?></div>
  <?php endforeach; ?>
  <?php if (!$galleryTableReady): ?>
    <div class="alert alert-warning py-2">معرض الصور الإضافية يحتاج إلى ترحيل قاعدة البيانات. افتح <a href="<?= e(admin_url('migrate.php')) ?>">صفحة الترحيل</a> واضغط زر التشغيل مرة واحدة.</div>
  <?php endif; ?>

  <div class="row g-3">
    <div class="col-lg-8">
      <div class="card mb-3">
        <div class="card-body">
          <h5 class="card-title mb-3">معلومات المنتج</h5>
          <div class="row g-3">
            <div class="col-md-8">
              <label class="form-label">اسم المنتج <span class="text-danger">*</span></label>
              <input type="text" name="name" class="form-control" value="<?= e((string)$product['name']) ?>" required>
            </div>
            <div class="col-md-4">
              <label class="form-label">رمز المنتج (SKU)</label>
              <input type="text" name="sku" class="form-control" value="<?= e((string)($product['sku'] ?? '')) ?>" dir="ltr">
            </div>
            <div class="col-md-8">
              <label class="form-label">رابط المنتج <small class="text-muted">(يُنشأ تلقائيًا إذا تُرك فارغًا)</small></label>
              <input type="text" name="slug" class="form-control" value="<?= e((string)$product['slug']) ?>" dir="ltr">
            </div>
            <div class="col-md-4">
              <label class="form-label">الفئة</label>
              <select name="category_id" class="form-select">
                <option value="0">— دون فئة —</option>
                <?php foreach ($categories as $category): ?>
                  <option value="<?= (int)$category['id'] ?>" <?= (int)($product['category_id'] ?? 0) === (int)$category['id'] ? 'selected' : '' ?>><?= e((string)$category['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label">وصف مختصر</label>
              <textarea name="short_description" class="form-control" rows="2" maxlength="500"><?= e((string)($product['short_description'] ?? '')) ?></textarea>
            </div>
            <div class="col-12">
              <label class="form-label">وصف المنتج الكامل</label>
              <textarea name="description" class="form-control" rows="6"><?= e((string)($product['description'] ?? '')) ?></textarea>
            </div>
          </div>
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-body">
          <h5 class="card-title mb-3">السعر والمخزون</h5>
          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" role="switch" id="has_variants" name="has_variants" value="1" <?= $hasOptions ? 'checked' : '' ?>>
            <label class="form-check-label fw-semibold" for="has_variants">هذا المنتج له مقاسات أو خيارات بأسعار مختلفة</label>
          </div>
          <div id="variantOptionsSection" <?= $hasOptions ? '' : 'hidden' ?>>
            <p class="text-muted small">أضف كل مقاس وسعره النهائي الكامل بالدينار، مع كمية المخزون. السعر المعروض للزبون وسعر الطلب سيتغيران تلقائيًا عند اختيار المقاس.</p>
            <div class="table-responsive">
              <table class="table table-sm align-middle">
                <thead><tr><th>المقاس / الخيار</th><th>السعر الكامل (دج)</th><th>المخزون</th><th>الحالة</th><th></th></tr></thead>
                <tbody id="variantRows">
                  <?php foreach ($variantRows as $variantRow): ?>
                    <tr class="variant-row">
                      <td><input type="hidden" name="variant_id[]" value="<?= (int)($variantRow['id'] ?? 0) ?>"><input class="form-control" name="variant_label[]" value="<?= e((string)($variantRow['option_label'] ?? '')) ?>" placeholder="مثال: 160 × 200" aria-label="اسم المقاس"></td>
                      <td><input class="form-control" type="number" min="0" step="0.01" name="variant_price[]" value="<?= e((string)($variantRow['price'] ?? '')) ?>" placeholder="مثال: 14800" aria-label="سعر المقاس"></td>
                      <td><input class="form-control" type="number" min="0" step="1" name="variant_stock[]" value="<?= e((string)($variantRow['stock'] ?? '0')) ?>" aria-label="مخزون المقاس"></td>
                      <td><select class="form-select" name="variant_active[]" aria-label="حالة المقاس"><option value="1" <?= (int)($variantRow['is_active'] ?? 1) === 1 ? 'selected' : '' ?>>مفعّل</option><option value="0" <?= (int)($variantRow['is_active'] ?? 1) !== 1 ? 'selected' : '' ?>>موقوف</option></select></td>
                      <td><button type="button" class="btn btn-outline-danger btn-sm remove-variant" aria-label="حذف المقاس">حذف</button></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <button type="button" class="btn btn-outline-primary btn-sm" id="addVariant"><i class="bi bi-plus-lg"></i> إضافة مقاس</button>
          </div>
          <hr>
          <div class="row g-3">
            <div class="col-md-4" data-base-price-field>
              <label class="form-label">السعر الأساسي (<?= e(setting('currency_symbol', 'دج')) ?>)</label>
              <input type="number" step="0.01" min="0" name="price" class="form-control" value="<?= e((string)$product['price']) ?>" <?= $hasOptions ? 'disabled' : 'required' ?>>
              <div class="form-text">يُستخدم فقط إذا لم توجد مقاسات.</div>
            </div>
            <div class="col-md-4" data-base-price-field>
              <label class="form-label">سعر التخفيض <small class="text-muted">(اختياري)</small></label>
              <input type="number" step="0.01" min="0" name="sale_price" class="form-control" value="<?= e((string)($product['sale_price'] ?? '')) ?>" <?= $hasOptions ? 'disabled' : '' ?>>
            </div>
            <div class="col-md-4" data-base-price-field>
              <label class="form-label">المخزون الإجمالي</label>
              <input type="number" step="1" min="0" name="stock" class="form-control" value="<?= e((string)($product['stock'] ?? 0)) ?>" <?= $hasOptions ? 'disabled' : '' ?>>
              <div class="form-text">مع المقاسات يُحسب من مخزون كل مقاس.</div>
            </div>
          </div>
        </div>
      </div>

      <div class="card mb-3">
        <div class="card-body">
          <h5 class="card-title mb-3">صور المنتج</h5>
          <label class="form-label">الصورة الرئيسية</label>
          <div class="mb-3">
            <img src="<?= e(product_image_url($product['image'] ?? null)) ?>" class="img-fluid rounded border" style="max-height:220px;max-width:100%;object-fit:contain" alt="معاينة الصورة الرئيسية">
          </div>
          <input type="file" name="image" id="productMainImageUpload" class="form-control" accept=".jpg,.jpeg,.png,.gif,.webp,image/jpeg,image/png,image/gif,image/webp">
          <div class="form-text">ترفع الصور من لوحة التحكم أولًا بشكل منفصل، ثم تُحفظ بيانات المنتج. الصيغ المقبولة JPG وPNG وGIF وWEBP؛ الحد لكل صورة <?= e($uploadLimitLabel) ?>.</div>
          <label for="existing_main_image" class="form-label mt-3">اختيار الصورة الرئيسية من مجلد الصور</label>
          <select class="form-select" name="existing_main_image" id="existing_main_image">
            <option value="">الإبقاء على الصورة الحالية دون تغيير</option>
            <?php foreach ($availableImageFiles as $fileName => $_available): ?>
              <option value="<?= e($fileName) ?>" <?= (string)($product['image'] ?? '') === $fileName ? 'selected' : '' ?>><?= e($fileName) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if (!$availableImageFiles): ?>
            <div class="form-text">لا توجد صور في مجلد الصور بعد. ارفع صورًا إلى <code>assets/uploads/products/</code> عبر مدير ملفات الاستضافة.</div>
          <?php endif; ?>

          <hr>
          <label class="form-label fw-semibold">صور إضافية للمعرض</label>
          <?php if ($galleryImages): ?>
            <div class="row g-2 mb-3">
              <?php foreach ($galleryImages as $galleryImage): ?>
                <div class="col-6 col-md-4">
                  <div class="border rounded p-2 h-100">
                    <img src="<?= e(product_image_url((string)$galleryImage['image'])) ?>" class="img-fluid rounded mb-2" style="height:120px;width:100%;object-fit:cover" alt="صورة إضافية للمنتج">
                    <label class="form-check small mb-0">
                      <input type="checkbox" class="form-check-input" name="delete_image_ids[]" value="<?= (int)$galleryImage['id'] ?>">
                      <span class="form-check-label">حذف هذه الصورة</span>
                    </label>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <p class="text-muted small">لم تُضف صور إضافية بعد.</p>
          <?php endif; ?>
          <?php if ($availableImageFiles): ?>
            <div class="row g-2 mb-3">
              <?php foreach ($availableImageFiles as $fileName => $_available): ?>
                <?php
                  $postedGallerySelection = is_array($_POST['existing_gallery_images'] ?? null)
                      ? array_map('strval', $_POST['existing_gallery_images'])
                      : [];
                  $isGallerySelected = in_array($fileName, $postedGallerySelection, true);
                ?>
                <div class="col-6 col-md-4">
                  <label class="border rounded p-2 d-block h-100" style="cursor:pointer">
                    <img src="<?= e(product_image_url($fileName)) ?>" class="img-fluid rounded mb-2" style="height:100px;width:100%;object-fit:cover" alt="معاينة صورة من المكتبة" loading="lazy">
                    <span class="form-check small mb-0">
                      <input type="checkbox" class="form-check-input" name="existing_gallery_images[]" value="<?= e($fileName) ?>" <?= $isGallerySelected ? 'checked' : '' ?>>
                      <span class="form-check-label">إضافة للمعرض</span>
                    </span>
                    <span class="small text-muted d-block text-break" dir="ltr"><?= e($fileName) ?></span>
                  </label>
                </div>
              <?php endforeach; ?>
            </div>
            <div class="form-text">حدّد الصور التي تريد إضافتها للمعرض، ثم احفظ المنتج. هذا الاختيار لا يرفع ملفًا جديدًا ولا يستخدم طلب رفع الملفات.</div>
          <?php endif; ?>
          <input type="file" name="images[]" id="productGalleryImageUpload" class="form-control" accept=".jpg,.jpeg,.png,.gif,.webp,image/jpeg,image/png,image/gif,image/webp" multiple <?= $galleryTableReady ? '' : 'disabled' ?>>
          <div class="form-text">يمكن رفع حتى 8 صور إضافية من هنا. إذا منع الخادم نقطة الرفع الجديدة نفسها، ستظهر رسالة توضح أن الحظر من الاستضافة.</div>
          <div id="imageUploadStatus" class="alert alert-info py-2 mt-3 mb-0" role="status" aria-live="polite" hidden></div>
        </div>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="card mb-3">
        <div class="card-body">
          <h6 class="card-title">حالة المنتج</h6>
          <select name="status" class="form-select mb-3">
            <option value="active" <?= ($product['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>نشط — ظاهر في المتجر</option>
            <option value="draft" <?= ($product['status'] ?? 'active') === 'draft' ? 'selected' : '' ?>>مسودة</option>
            <option value="inactive" <?= ($product['status'] ?? 'active') === 'inactive' ? 'selected' : '' ?>>غير نشط</option>
          </select>
          <div class="form-check">
            <input type="checkbox" name="featured" id="featured" class="form-check-input" value="1" <?= (int)($product['featured'] ?? 0) === 1 ? 'checked' : '' ?>>
            <label for="featured" class="form-check-label"><i class="bi bi-star-fill text-warning"></i> منتج مميّز</label>
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-body">
          <button class="btn btn-primary w-100 mb-2" type="submit"><i class="bi bi-check2"></i> <?= $id ? 'حفظ التعديلات' : 'إضافة المنتج' ?></button>
          <a href="<?= e(admin_url('products.php')) ?>" class="btn btn-light w-100 mb-2">إلغاء</a>
          <?php if ($id && !empty($product['slug'])): ?>
            <a href="<?= e(url('product.php?slug=' . urlencode((string)$product['slug']))) ?>" target="_blank" class="btn btn-outline-secondary w-100"><i class="bi bi-box-arrow-up-left"></i> مشاهدة المنتج في المتجر</a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</form>
</div>

<template id="variantRowTemplate">
  <tr class="variant-row">
    <td><input type="hidden" name="variant_id[]" value="0"><input class="form-control" name="variant_label[]" placeholder="مثال: 160 × 200" aria-label="اسم المقاس"></td>
    <td><input class="form-control" type="number" min="0" step="0.01" name="variant_price[]" placeholder="مثال: 14800" aria-label="سعر المقاس"></td>
    <td><input class="form-control" type="number" min="0" step="1" name="variant_stock[]" value="0" aria-label="مخزون المقاس"></td>
    <td><select class="form-select" name="variant_active[]" aria-label="حالة المقاس"><option value="1" selected>مفعّل</option><option value="0">موقوف</option></select></td>
    <td><button type="button" class="btn btn-outline-danger btn-sm remove-variant" aria-label="حذف المقاس">حذف</button></td>
  </tr>
</template>
<script>
(() => {
  const productForm = document.getElementById('productForm');
  const uploadStatus = document.getElementById('imageUploadStatus');
  const mainFileInput = document.getElementById('productMainImageUpload');
  const galleryFileInput = document.getElementById('productGalleryImageUpload');
  let uploadingImages = false;
  const setUploadStatus = (message, type = 'info') => {
    if (!uploadStatus) return;
    uploadStatus.hidden = false;
    uploadStatus.className = `alert alert-${type} py-2 mt-3 mb-0`;
    uploadStatus.textContent = message;
  };
  const addMainImageChoice = (fileName) => {
    const select = productForm.querySelector('[name="existing_main_image"]');
    if (!select) return;
    let option = Array.from(select.options).find((item) => item.value === fileName);
    if (!option) {
      option = new Option(fileName, fileName, true, true);
      select.add(option);
    }
    select.value = fileName;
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
      setUploadStatus('إحدى الصور أكبر من الحد الذي تسمح به الاستضافة. اختر صورة أصغر.', 'danger');
      return;
    }
    if (maxUploadBytes > 0 && files.reduce((sum, file) => sum + file.size, 0) > maxUploadBytes) {
      setUploadStatus('مجموع أحجام الصور أكبر من الحد الآمن. ارفع عددًا أقل من الصور في المرة الواحدة.', 'danger');
      return;
    }
    if (!window.fetch || !window.FormData) {
      setUploadStatus('المتصفح لا يدعم رفع الصور من لوحة التحكم. حدّث المتصفح أو جرّب متصفحًا آخر.', 'danger');
      return;
    }

    uploadingImages = true;
    const submitButtons = Array.from(productForm.querySelectorAll('button[type="submit"]'));
    submitButtons.forEach((button) => { button.disabled = true; });
    setUploadStatus('جارٍ رفع الصور إلى المتجر… لا تغلق الصفحة.', 'info');
    const formData = new FormData();
    formData.append('_csrf', productForm.querySelector('[name="_csrf"]')?.value || '');
    if (mainFile) formData.append('main_image', mainFile, mainFile.name);
    galleryFiles.forEach((file) => formData.append('gallery_images[]', file, file.name));

    try {
      const response = await fetch(productForm.dataset.uploadUrl, {
        method: 'POST',
        body: formData,
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json' }
      });
      const responseText = await response.text();
      let result = null;
      try { result = JSON.parse(responseText); } catch (_) {}
      if (!response.ok || !result || !result.ok) {
        if (response.status === 403 && !result) {
          throw new Error('الاستضافة رفضت طلب رفع الصورة (403 openresty) قبل أن يصل إلى لوحة المتجر.');
        }
        throw new Error((result && result.error) || `رفض الخادم رفع الصور (HTTP ${response.status}).`);
      }

      if (result.main) addMainImageChoice(result.main);
      (result.gallery || []).forEach(addGalleryImageChoice);
      if (mainFileInput) mainFileInput.value = '';
      if (galleryFileInput) galleryFileInput.value = '';
      setUploadStatus('تم رفع الصور. جارٍ الآن حفظ بيانات المنتج…', 'success');
      window.HTMLFormElement.prototype.submit.call(productForm);
    } catch (error) {
      setUploadStatus(error instanceof Error ? error.message : 'تعذر رفع الصور. أعد المحاولة.', 'danger');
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
