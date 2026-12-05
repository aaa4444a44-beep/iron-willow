<?php
require_once __DIR__ . '/includes/auth.php';
require_role('admin');

$pageTitle = admin_t('Settings', 'الإعدادات');

$keys = ['site_name', 'site_email', 'order_notification_email', 'site_about', 'items_per_page',
         'currency_code', 'currency_symbol', 'whatsapp_number', 'facebook_url', 'instagram_url', 'cookie_notice'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $notificationEmail = trim((string)($_POST['order_notification_email'] ?? ''));
    if ($notificationEmail !== '' && !filter_var($notificationEmail, FILTER_VALIDATE_EMAIL)) {
        flash('danger', admin_t('Enter a valid email address for order notifications, or leave the field blank to disable notifications.', 'أدخل بريدًا إلكترونيًا صحيحًا لإشعارات الطلبات، أو اترك الحقل فارغًا لتعطيل الإشعارات.'));
        admin_redirect('settings.php');
    }
    $contactEmail = trim((string)($_POST['site_email'] ?? ''));
    if ($contactEmail !== '' && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
        flash('danger', admin_t('Enter a valid contact email, or leave the field blank to hide it from customers.', 'أدخل بريد تواصل صحيحًا أو اترك الحقل فارغًا لإخفائه عن الزبائن.'));
        admin_redirect('settings.php');
    }
    $socialUrls = [];
    foreach (['facebook_url', 'instagram_url'] as $socialKey) {
        $socialUrl = trim((string)($_POST[$socialKey] ?? ''));
        $parts = $socialUrl !== '' ? parse_url($socialUrl) : false;
        if ($socialUrl !== '' && (strlen($socialUrl) > 2048 || !filter_var($socialUrl, FILTER_VALIDATE_URL)
            || !is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
            || empty($parts['host']))) {
            flash('danger', admin_t('Enter a complete, valid URL beginning with https://, or leave the field blank to hide it.', 'أدخل رابطًا كاملًا وصحيحًا يبدأ بـ https://، أو اترك الحقل فارغًا لإخفائه.'));
            admin_redirect('settings.php');
        }
        $socialUrls[$socialKey] = $socialUrl;
    }
    $whatsappNumber = preg_replace('/\D+/', '', (string)($_POST['whatsapp_number'] ?? '')) ?? '';
    if (str_starts_with($whatsappNumber, '00')) $whatsappNumber = substr($whatsappNumber, 2);
    if (str_starts_with($whatsappNumber, '0')) $whatsappNumber = '213' . substr($whatsappNumber, 1);
    elseif (preg_match('/^\d{9}$/', $whatsappNumber)) $whatsappNumber = '213' . $whatsappNumber;
    if ($whatsappNumber !== '' && !preg_match('/^213\d{9}$/', $whatsappNumber)) {
        flash('danger', admin_t('Enter a valid Algerian WhatsApp number, such as 0555123456 or 213555123456.', 'أدخل رقم واتساب جزائريًا صحيحًا، مثل 0555123456 أو 213555123456.'));
        admin_redirect('settings.php');
    }
    foreach ($keys as $k) {
        $v = trim((string)($_POST[$k] ?? ''));
        if ($k === 'whatsapp_number') $v = $whatsappNumber;
        if ($k === 'site_email') $v = $contactEmail;
        if (isset($socialUrls[$k])) $v = $socialUrls[$k];
        if ($k === 'items_per_page') {
            $v = (string) max(5, min(100, (int) $v));
        }
        update_setting($k, $v);
    }

    if (($_POST['action'] ?? '') === 'test_email') {
        if ($notificationEmail === '') {
            flash('danger', admin_t('Enter the recipient email first in the order notifications field.', 'اكتب بريد الاستلام أولًا في خانة إشعارات الطلبات.'));
        } else {
            require_once __DIR__ . '/../includes/store_mailer.php';
            $mailError = null;
            $sent = store_send_email(
                $notificationEmail,
                admin_t('Store SMTP test', 'اختبار SMTP للمتجر'),
                admin_t('SMTP connection succeeded. A notification will be sent to this email when a new order is placed.', 'نجح اتصال SMTP. سيصل إشعار إلى هذا البريد عند تسجيل طلب جديد.'),
                $mailError
            );
            if ($sent) {
                flash('success', admin_t('The test message was sent. Check the inbox and Spam folder in Gmail.', 'تم إرسال رسالة الاختبار. افحص الوارد ومجلد البريد العشوائي في Gmail.'));
            } else {
                flash('danger', admin_t('The test message could not be sent: ' . (string)$mailError, 'فشل إرسال رسالة الاختبار: ' . (string)$mailError));
            }
        }
        admin_redirect('settings.php');
    }

    if (($_POST['action'] ?? '') === 'resend_latest_order') {
        if ($notificationEmail === '') {
            flash('danger', admin_t('Enter the recipient email first in the order notifications field.', 'اكتب بريد الاستلام أولًا في خانة إشعارات الطلبات.'));
        } else {
            try {
                require_once __DIR__ . '/../includes/direct_order.php';
                $latestOrder = (string)db()->query(
                    'SELECT order_number FROM orders ORDER BY id DESC LIMIT 1'
                )->fetchColumn();
                if ($latestOrder === '') {
                    flash('warning', admin_t('There are no recorded orders whose notification can be resent.', 'لا توجد طلبات مسجلة لإعادة إرسال إشعارها.'));
                } else {
                    $mailError = null;
                    if (direct_order_send_admin_notification($latestOrder, $notificationEmail, $mailError)) {
                        flash('success', admin_t('The notification for order ' . $latestOrder . ' was sent to ' . $notificationEmail . '.', 'تم إرسال إشعار الطلب ' . $latestOrder . ' إلى ' . $notificationEmail . '.'));
                    } else {
                        flash('danger', admin_t('Could not send the notification for order ' . $latestOrder . ': ' . (string)$mailError, 'تعذر إرسال إشعار الطلب ' . $latestOrder . ': ' . (string)$mailError));
                    }
                }
            } catch (Throwable $e) {
                flash('danger', admin_t('Could not inspect the latest order: ' . $e->getMessage(), 'تعذر فحص آخر طلب: ' . $e->getMessage()));
            }
        }
        admin_redirect('settings.php');
    }

    log_activity('settings.update', 'Updated site settings');
    flash('success', admin_t('Settings saved.', 'تم حفظ الإعدادات.'));
    admin_redirect('settings.php');
}

$values = [];
foreach ($keys as $k) $values[$k] = setting($k, '');

include __DIR__ . '/includes/header.php';
?>

<div class="row">
  <div class="col-lg-12">
    <div class="card">
      <div class="card-body">
        <h5 class="card-title"><?= admin_t('General settings', 'الإعدادات العامة') ?></h5>
        <p class="text-muted small"><?= admin_t('These values are stored in the <code>settings</code> table.', 'تُخزَّن هذه القيم في جدول <code>settings</code>.') ?></p>

        <form method="post" autocomplete="off">
          <?= csrf_field() ?>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label class="form-label"><?= admin_t('Main store/site name', 'اسم المتجر الرئيسي / الموقع') ?></label>
              <input type="text" name="site_name" class="form-control"
                     value="<?= e($values['site_name']) ?>" required>
              <div class="form-text"><?= admin_t('This name is used on the main storefront. It does not change the separate platform name or logo.', 'يظهر هذا الاسم في واجهة المتجر الرئيسي، ولا يغيّر اسم المنصة أو شعارها المنفصلين.') ?></div>
            </div>
            <div class="col-md-6">
              <label class="form-label"><?= admin_t('Contact email on the “About us” page', 'بريد التواصل في صفحة «من نحن»') ?></label>
              <input type="email" name="site_email" class="form-control"
                     value="<?= e($values['site_email']) ?>" placeholder="<?= e(admin_t('name@example.com', 'name@example.com')) ?>">
              <div class="form-text"><?= admin_t('Leave blank if you do not want to show the email to customers.', 'اتركه فارغًا إذا لا تريد إظهار البريد للزبائن.') ?></div>
            </div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label class="form-label"><?= admin_t('Store WhatsApp number', 'رقم واتساب المتجر') ?></label>
              <input type="tel" name="whatsapp_number" class="form-control" dir="ltr"
                     value="<?= e($values['whatsapp_number']) ?>" placeholder="<?= e(admin_t('0555123456', '0555123456')) ?>">
              <div class="form-text"><?= admin_t('Enter an Algerian number. A floating WhatsApp button will appear for customers after you save it; leave blank to hide the button.', 'أدخل رقمًا جزائريًا. سيظهر زر واتساب عائم للزبائن عند حفظ الرقم، واتركه فارغًا لإخفاء الزر.') ?></div>
            </div>
            <div class="col-md-6">
              <label class="form-label"><?= admin_t('Email for receiving new order notifications', 'بريد استلام إشعارات الطلبات الجديدة') ?></label>
              <input type="email" name="order_notification_email" class="form-control"
                     value="<?= e($values['order_notification_email']) ?>"
                     placeholder="<?= e(admin_t('orders@example.com', 'orders@example.com')) ?>">
            </div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label class="form-label" for="facebookUrl"><?= admin_t('Facebook page URL', 'رابط صفحة فيسبوك') ?></label>
              <input type="url" id="facebookUrl" name="facebook_url" class="form-control" dir="ltr"
                     value="<?= e($values['facebook_url']) ?>" placeholder="<?= e(admin_t('https://www.facebook.com/page-name', 'https://www.facebook.com/اسم-الصفحة')) ?>">
              <div class="form-text"><?= admin_t('The Facebook icon will not appear to customers if this field is left blank.', 'لن تظهر أيقونة فيسبوك للزبائن إذا تركت الحقل فارغًا.') ?></div>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="instagramUrl"><?= admin_t('Instagram page URL', 'رابط صفحة إنستغرام') ?></label>
              <input type="url" id="instagramUrl" name="instagram_url" class="form-control" dir="ltr"
                     value="<?= e($values['instagram_url']) ?>" placeholder="<?= e(admin_t('https://www.instagram.com/page-name', 'https://www.instagram.com/اسم-الصفحة')) ?>">
              <div class="form-text"><?= admin_t('The Instagram icon will not appear to customers if this field is left blank.', 'لن تظهر أيقونة إنستغرام للزبائن إذا تركت الحقل فارغًا.') ?></div>
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label"><?= admin_t('Store description on the “About us” page', 'نبذة عن المتجر في صفحة «من نحن»') ?></label>
            <textarea name="site_about" class="form-control" rows="3"><?= e($values['site_about']) ?></textarea>
          </div>

          <div class="mb-3">
            <label class="form-label"><?= admin_t('Cookie notice', 'إشعار ملفات الارتباط') ?></label>
            <textarea name="cookie_notice" class="form-control" rows="3" maxlength="1000"><?= e($values['cookie_notice']) ?></textarea>
            <div class="form-text"><?= admin_t('Shown to visitors until they dismiss it. Leave blank to use the default notice.', 'يظهر للزوار حتى يغلقوه. اتركه فارغًا لاستخدام النص الافتراضي.') ?></div>
          </div>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label class="form-label"><?= admin_t('Items per page (lists)', 'العناصر لكل صفحة (القوائم)') ?></label>
              <input type="number" min="5" max="100" name="items_per_page"
                     class="form-control" value="<?= e($values['items_per_page'] ?: '10') ?>">
              <div class="form-text"><?= admin_t('Used by the user list, activity log, and more.', 'يُستخدم في قائمة المستخدمين وسجل النشاط وغيرهما.') ?></div>
            </div>
          </div>

          <hr>
          <h6 class="mb-3"><i class="bi bi-currency-exchange"></i> <?= admin_t('E-commerce', 'التجارة الإلكترونية') ?></h6>

          <div class="row g-3 mb-3">
            <div class="col-md-6">
              <label class="form-label"><?= admin_t('Currency code', 'رمز العملة') ?></label>
              <input type="text" name="currency_code" maxlength="5"
                     class="form-control" value="<?= e($values['currency_code'] ?: 'USD') ?>">
              <div class="form-text"><?= admin_t('e.g. USD, EUR, GBP, PKR.', 'مثل USD وEUR وGBP وPKR.') ?></div>
            </div>
            <div class="col-md-6">
              <label class="form-label"><?= admin_t('Currency symbol', 'رمز العملة') ?></label>
              <input type="text" name="currency_symbol" maxlength="5"
                     class="form-control" value="<?= e($values['currency_symbol'] ?: '$') ?>">
              <div class="form-text"><?= admin_t('e.g. $, €, £, ₨.', 'مثل $ و€ و£ و₨.') ?></div>
            </div>
          </div>

          <div class="ap-savebar">
          <button class="btn btn-primary" name="action" value="save">
            <i class="bi bi-check2"></i> <?= admin_t('Save settings', 'حفظ الإعدادات') ?>
          </button>
          <button class="btn btn-outline-primary" name="action" value="test_email">
            <i class="bi bi-envelope-check"></i> <?= admin_t('Save and send test message', 'حفظ وإرسال رسالة اختبار') ?>
          </button>
          <button class="btn btn-outline-secondary" name="action" value="resend_latest_order">
            <i class="bi bi-arrow-repeat"></i> <?= admin_t('Resend latest order notification', 'إعادة إرسال إشعار آخر طلب') ?>
          </button>
          </div>
          <div class="form-text mt-2"><?= admin_t('Resending sends a summary of the latest recorded order to the store email only; it does not create a new order.', 'إعادة الإرسال تبعث ملخص آخر طلب مسجل إلى بريد المتجر فقط، ولا تنشئ طلبًا جديدًا.') ?></div>
        </form>
      </div>
    </div>
  </div>

</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
