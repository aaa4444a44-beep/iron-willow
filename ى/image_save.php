<?php
require_once __DIR__ . '/includes/auth.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$respond = static function (int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $respond(405, ['ok' => false, 'error' => 'طريقة الطلب غير مسموحة.']);
}
if (!is_logged_in() || !has_role('admin', 'editor')) {
    $respond(403, ['ok' => false, 'error' => 'انتهت جلسة الإدارة؛ سجّل الدخول مجددًا.']);
}

$parseBytes = static function (string $value): int {
    $value = trim($value);
    if ($value === '' || $value === '-1' || $value === '0') return PHP_INT_MAX;
    $unit = strtolower(substr($value, -1));
    $number = (float)$value;
    if ($unit === 'g') $number *= 1024;
    elseif ($unit === 'm') $number *= 1024 * 1024;
    elseif ($unit === 'k') $number *= 1024;
    return (int)min(PHP_INT_MAX, $number);
};

$postLimit = $parseBytes((string)ini_get('post_max_size'));
$contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($postLimit !== PHP_INT_MAX && $contentLength > $postLimit) {
    $respond(413, ['ok' => false, 'error' => 'الصورة أكبر من حد الاستضافة. اختر صورة أصغر.']);
}
if (!csrf_verify($_POST['_csrf'] ?? null)) {
    $respond(403, ['ok' => false, 'error' => 'انتهت صلاحية الحماية. حدّث الصفحة ثم أعد المحاولة.']);
}

$kind = (string)($_POST['kind'] ?? '');
if (!in_array($kind, ['main', 'gallery', 'homepage'], true)) {
    $respond(400, ['ok' => false, 'error' => 'نوع الصورة غير صالح.']);
}
$encoded = (string)($_POST['image_data'] ?? '');
if ($encoded === '' || strlen($encoded) > 8 * 1024 * 1024) {
    $respond(400, ['ok' => false, 'error' => 'الصورة فارغة أو أكبر من الحد المسموح.']);
}
$imageBytes = base64_decode($encoded, true);
if ($imageBytes === false || $imageBytes === '') {
    $respond(400, ['ok' => false, 'error' => 'بيانات الصورة غير سليمة.']);
}
$actualSize = strlen($imageBytes);
$maxImageBytes = min(4 * 1024 * 1024, $parseBytes((string)ini_get('upload_max_filesize')));
if ($actualSize < 1 || $actualSize > $maxImageBytes) {
    $maxMb = rtrim(rtrim(number_format($maxImageBytes / 1048576, 1), '0'), '.');
    $respond(413, ['ok' => false, 'error' => 'الحد الأقصى لحجم الصورة هو ' . $maxMb . ' ميغابايت.']);
}

$mimeExtensions = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/gif' => 'gif',
    'image/webp' => 'webp',
];
$mime = '';
if (class_exists('finfo')) {
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->buffer($imageBytes);
} elseif (function_exists('getimagesizefromstring')) {
    $imageInfo = @getimagesizefromstring($imageBytes);
    $mime = is_array($imageInfo) ? (string)($imageInfo['mime'] ?? '') : '';
}
if (!isset($mimeExtensions[$mime])) {
    $respond(400, ['ok' => false, 'error' => 'الصيغ المدعومة هي JPG وPNG وGIF وWEBP فقط.']);
}
$imageInfo = function_exists('getimagesizefromstring') ? @getimagesizefromstring($imageBytes) : false;
if (!is_array($imageInfo) || (int)$imageInfo[0] < 1 || (int)$imageInfo[1] < 1
    || (int)$imageInfo[0] > 12000 || (int)$imageInfo[1] > 12000
    || (int)$imageInfo[0] * (int)$imageInfo[1] > 40000000) {
    $respond(400, ['ok' => false, 'error' => 'أبعاد الصورة غير صالحة أو كبيرة جدًا.']);
}

$isHomepageImage = $kind === 'homepage';
$directory = UPLOADS_PATH . ($isHomepageImage ? '/homepage' : '/products');
if (!is_dir($directory) && !@mkdir($directory, 0775, true)) {
    $respond(500, ['ok' => false, 'error' => 'تعذر تجهيز مساحة حفظ الصور.']);
}
if (!is_writable($directory)) {
    $respond(500, ['ok' => false, 'error' => 'مساحة حفظ الصور غير متاحة للكتابة.']);
}
try {
    $fileName = ($isHomepageImage ? 'h_' : 'p_') . bin2hex(random_bytes(12)) . '.' . $mimeExtensions[$mime];
} catch (Throwable $e) {
    $respond(500, ['ok' => false, 'error' => 'تعذر تجهيز الصورة للحفظ.']);
}
$destination = $directory . '/' . $fileName;
$written = @file_put_contents($destination, $imageBytes, LOCK_EX);
if ($written !== $actualSize) {
    @unlink($destination);
    $respond(500, ['ok' => false, 'error' => 'تعذر حفظ الصورة في المتجر.']);
}
@chmod($destination, 0644);
$optimizedFile = '';

// Keep the uploaded original, but create a smaller WebP copy for the homepage
// when the hosting server supports GD/WebP. Large images safely fall back to
// their original format rather than risking excessive shared-host memory use.
if ($isHomepageImage && !in_array($mime, ['image/gif', 'image/webp'], true)
    && (int)$imageInfo[0] * (int)$imageInfo[1] <= 12000000
    && function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
    $gdImage = @imagecreatefromstring($imageBytes);
    if ($gdImage !== false) {
        if ($mime === 'image/png') {
            imagealphablending($gdImage, false);
            imagesavealpha($gdImage, true);
        }
        $webpPath = $directory . '/' . pathinfo($fileName, PATHINFO_FILENAME) . '.webp';
        if (@imagewebp($gdImage, $webpPath, 88)
            && is_file($webpPath) && (int)filesize($webpPath) < $actualSize) {
            @chmod($webpPath, 0644);
            $optimizedFile = basename($webpPath);
        } else {
            @unlink($webpPath);
        }
        imagedestroy($gdImage);
    }
}

$respond(200, [
    'ok' => true,
    'file' => $fileName,
    'url' => $isHomepageImage ? UPLOADS_URL . 'homepage/' . rawurlencode($optimizedFile !== '' ? $optimizedFile : $fileName) : null,
]);
