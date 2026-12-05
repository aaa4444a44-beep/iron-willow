<?php
require_once __DIR__ . '/includes/auth.php';
require_login();

$pageTitle = admin_t('My Profile', 'ملفي الشخصي');
$me        = current_user();
$errors    = [];
$pwErrors  = [];

// Load full record.
$stmt = db()->prepare('SELECT * FROM users WHERE id = :id');
$stmt->execute([':id' => $me['id']]);
$user = $stmt->fetch();

$uploadErrorText = static function (int $code): string {
    switch ($code) {
        case UPLOAD_ERR_OK:         return '';
        case UPLOAD_ERR_INI_SIZE:   return admin_t('File is larger than the server allows (upload_max_filesize).', 'حجم الملف أكبر من الحد المسموح به على الخادم (upload_max_filesize).');
        case UPLOAD_ERR_FORM_SIZE:  return admin_t('File is larger than the form allows.', 'حجم الملف أكبر من الحد المسموح به في النموذج.');
        case UPLOAD_ERR_PARTIAL:    return admin_t('File was only partially uploaded — please retry.', 'تم رفع الملف جزئيًا فقط — يرجى المحاولة مرة أخرى.');
        case UPLOAD_ERR_NO_FILE:    return admin_t('No file was selected.', 'لم يتم اختيار أي ملف.');
        case UPLOAD_ERR_NO_TMP_DIR: return admin_t('Server is missing a temporary upload folder.', 'يفتقد الخادم إلى مجلد مؤقت لرفع الملفات.');
        case UPLOAD_ERR_CANT_WRITE: return admin_t('Server could not write the file to disk.', 'تعذر على الخادم كتابة الملف على القرص.');
        case UPLOAD_ERR_EXTENSION:  return admin_t('A PHP extension blocked the upload.', 'منعت إحدى إضافات PHP عملية الرفع.');
    }
    return admin_t('Unknown upload error.', 'خطأ غير معروف في رفع الملف.');
};

// ----- Profile update -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'profile') {
    require_csrf();

    $name  = trim($_POST['name']  ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $bio   = trim($_POST['bio']   ?? '');

    if ($name === '')                                  $errors[] = admin_t('Name is required.', 'الاسم مطلوب.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))    $errors[] = admin_t('Valid email required.', 'يجب إدخال بريد إلكتروني صالح.');

    if (!$errors) {
        $stmt = db()->prepare('SELECT id FROM users WHERE email = :e AND id <> :id');
        $stmt->execute([':e' => $email, ':id' => $user['id']]);
        if ($stmt->fetch()) $errors[] = admin_t('That email is already in use.', 'هذا البريد الإلكتروني مستخدم بالفعل.');
    }

    // Avatar upload (optional).
    $avatarFile = $user['avatar'];
    $uploadErr  = $_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE;
    $hasUpload  = !empty($_FILES['avatar']['name']) && $uploadErr !== UPLOAD_ERR_NO_FILE;

    if ($hasUpload) {
        if ($uploadErr !== UPLOAD_ERR_OK) {
            $errors[] = admin_t('Upload failed: ', 'فشل رفع الملف: ') . $uploadErrorText($uploadErr);
        } else {
            $tmp  = $_FILES['avatar']['tmp_name'];
            $size = (int) $_FILES['avatar']['size'];
            $mime = function_exists('mime_content_type') ? mime_content_type($tmp) : null;
            $ok   = ['image/jpeg' => 'jpg', 'image/png' => 'png',
                     'image/gif'  => 'gif', 'image/webp' => 'webp'];

            if (!isset($ok[$mime])) {
                $errors[] = admin_t('Avatar must be JPG, PNG, GIF or WEBP (got: ', 'يجب أن تكون الصورة الرمزية بصيغة JPG أو PNG أو GIF أو WEBP (تم استلام: ')
                          . e((string)$mime) . ').';
            } elseif ($size > 2 * 1024 * 1024) {
                $errors[] = admin_t('Avatar must be smaller than 2 MB.', 'يجب أن يكون حجم الصورة الرمزية أقل من 2 ميجابايت.');
            } else {
                if (!is_dir(UPLOADS_PATH) && !@mkdir(UPLOADS_PATH, 0775, true)) {
                    $errors[] = admin_t('Upload folder could not be created: ', 'تعذر إنشاء مجلد الرفع: ') . e(UPLOADS_PATH);
                } elseif (!is_writable(UPLOADS_PATH)) {
                    $errors[] = admin_t(
                        'Upload folder is not writable by the web server: ',
                        'لا يمكن لخادم الويب الكتابة في مجلد الرفع: '
                    ) . e(UPLOADS_PATH) . admin_t(' — try: chmod 775 (or 777) on that folder.', ' — جرّب تنفيذ chmod 775 (أو 777) على ذلك المجلد.');
                } else {
                    $newName = 'avatar_' . $user['id'] . '_' . time() . '.' . $ok[$mime];
                    if (move_uploaded_file($tmp, UPLOADS_PATH . '/' . $newName)) {
                        if ($user['avatar'] && file_exists(UPLOADS_PATH . '/' . $user['avatar'])) {
                            @unlink(UPLOADS_PATH . '/' . $user['avatar']);
                        }
                        $avatarFile = $newName;
                    } else {
                        $errors[] = admin_t('Could not save avatar. Last PHP error: ', 'تعذر حفظ الصورة الرمزية. آخر خطأ في PHP: ')
                                  . e(error_get_last()['message'] ?? admin_t('unknown', 'غير معروف'));
                    }
                }
            }
        }
    }

    if (!$errors) {
        db()->prepare(
            'UPDATE users SET name = :n, email = :e, phone = :ph, bio = :b, avatar = :av
             WHERE id = :id'
        )->execute([
            ':n'  => $name, ':e' => $email, ':ph' => $phone,
            ':b'  => $bio,  ':av' => $avatarFile,
            ':id' => $user['id'],
        ]);
        log_activity('profile.update', 'Updated own profile');
        refresh_user_session();
        flash('success', admin_t('Profile updated.', 'تم تحديث الملف الشخصي.'));
        admin_redirect('profile.php');
    }

    $user = array_merge($user, compact('name', 'email', 'phone', 'bio'));
}

// ----- Password change -----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'password') {
    require_csrf();

    $current = (string)($_POST['current_password'] ?? '');
    $new     = (string)($_POST['new_password']     ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    if (!password_verify($current, $user['password'])) {
        $pwErrors[] = admin_t('Current password is incorrect.', 'كلمة المرور الحالية غير صحيحة.');
    }
    if (strlen($new) < 6)        $pwErrors[] = admin_t('New password must be at least 6 characters.', 'يجب أن تتكون كلمة المرور الجديدة من 6 أحرف على الأقل.');
    if ($new !== $confirm)       $pwErrors[] = admin_t('New passwords do not match.', 'كلمتا المرور الجديدتان غير متطابقتين.');

    if (!$pwErrors) {
        db()->prepare('UPDATE users SET password = :p, session_version = session_version + 1 WHERE id = :id')->execute([
            ':p'  => password_hash($new, PASSWORD_BCRYPT),
            ':id' => $user['id'],
        ]);
        $_SESSION['user']['session_version'] = (int)($_SESSION['user']['session_version'] ?? 1) + 1;
        log_activity('password.change', 'Changed own password; other sessions revoked');
        flash('success', admin_t('Password updated.', 'تم تحديث كلمة المرور.'));
        admin_redirect('profile.php');
    }
}


// ----- Two-factor authentication and one-time recovery codes -----
$securityError = '';
$securityMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'security') {
    require_csrf();
    $action = (string)($_POST['security_action'] ?? '');
    $securityQuery = db()->prepare('SELECT password,two_factor_enabled,two_factor_secret,two_factor_pending_secret,email FROM users WHERE id=:id LIMIT 1');
    $securityQuery->execute([':id'=>(int)$user['id']]);
    $securityAccount = $securityQuery->fetch() ?: [];
    try {
        if ($action === 'start') {
            if (!empty($securityAccount['two_factor_enabled'])) throw new RuntimeException('المصادقة الثنائية مفعّلة بالفعل.');
            if (empty($securityAccount['two_factor_pending_secret'])) {
                $pendingSecret = vexoo_totp_new_secret();
                db()->prepare('UPDATE users SET two_factor_pending_secret=:s WHERE id=:id')->execute([':s'=>vexoo_encrypt_secret($pendingSecret),':id'=>(int)$user['id']]);
            }
            $_SESSION['admin_2fa_setup'] = 1;
            admin_redirect('profile.php#security');
        } elseif ($action === 'cancel_setup') {
            db()->prepare('UPDATE users SET two_factor_pending_secret=NULL WHERE id=:id')->execute([':id'=>(int)$user['id']]);
            unset($_SESSION['admin_2fa_setup']);
            flash('success',admin_t('Two-factor setup cancelled.','تم إلغاء إعداد التحقق بخطوتين.'));
            admin_redirect('profile.php#security');
        } elseif ($action === 'enable') {
            $password = (string)($_POST['current_password'] ?? '');
            $code = preg_replace('/\D+/', '', (string)($_POST['totp'] ?? ''));
            $pendingSecret = !empty($securityAccount['two_factor_pending_secret']) ? vexoo_decrypt_secret((string)$securityAccount['two_factor_pending_secret']) : '';
            if (!password_verify($password, (string)$securityAccount['password']) || !$pendingSecret || !vexoo_totp_verify($pendingSecret,$code)) throw new RuntimeException('كلمة المرور أو رمز المصادقة غير صحيح.');
            db()->prepare('UPDATE users SET two_factor_enabled=1,two_factor_secret=two_factor_pending_secret,two_factor_pending_secret=NULL,session_version=session_version+1 WHERE id=:id')->execute([':id'=>(int)$user['id']]);
            $_SESSION['user']['session_version']=(int)($_SESSION['user']['session_version']??1)+1;
            unset($_SESSION['admin_2fa_setup']);
            flash('success',admin_t('Two-factor authentication enabled.','تم تفعيل المصادقة الثنائية.'));
            admin_redirect('profile.php#security');
        } elseif ($action === 'disable') {
            $password=(string)($_POST['current_password']??''); $code=preg_replace('/\D+/','',(string)($_POST['totp']??''));
            $secret=!empty($securityAccount['two_factor_secret'])?vexoo_decrypt_secret((string)$securityAccount['two_factor_secret']):'';
            if (!password_verify($password,(string)$securityAccount['password']) || !$secret || !vexoo_totp_verify($secret,$code)) throw new RuntimeException('كلمة المرور أو رمز المصادقة غير صحيح.');
            db()->prepare('UPDATE users SET two_factor_enabled=0,two_factor_secret=NULL,two_factor_pending_secret=NULL,session_version=session_version+1 WHERE id=:id')->execute([':id'=>(int)$user['id']]);
            db()->prepare('DELETE FROM user_2fa_recovery_codes WHERE user_id=:id')->execute([':id'=>(int)$user['id']]);
            $_SESSION['user']['session_version']=(int)($_SESSION['user']['session_version']??1)+1;
            unset($_SESSION['admin_2fa_setup']);
            flash('success',admin_t('Two-factor authentication disabled.','تم تعطيل المصادقة الثنائية.'));
            admin_redirect('profile.php#security');
        } elseif ($action === 'recovery') {
            $code=preg_replace('/\D+/','',(string)($_POST['totp']??''));
            $secret=!empty($securityAccount['two_factor_secret'])?vexoo_decrypt_secret((string)$securityAccount['two_factor_secret']):'';
            if (empty($securityAccount['two_factor_enabled']) || !$secret || !vexoo_totp_verify($secret,$code)) throw new RuntimeException('أدخل رمز Google Authenticator الصحيح لإنشاء رموز جديدة.');
            $codes=[]; for($i=0;$i<8;$i++){ $raw=strtoupper(bin2hex(random_bytes(6))); $codes[]=substr($raw,0,4).'-'.substr($raw,4,4).'-'.substr($raw,8,4); }
            $pdo=db(); $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM user_2fa_recovery_codes WHERE user_id=:id')->execute([':id'=>(int)$user['id']]);
            $ins=$pdo->prepare('INSERT INTO user_2fa_recovery_codes(user_id,code_hash) VALUES(:id,:hash)');
            foreach($codes as $recoveryCode) { $normalizedRecoveryCode=strtoupper(preg_replace('/[^A-Z0-9]/i','',$recoveryCode)); $ins->execute([':id'=>(int)$user['id'],':hash'=>password_hash($normalizedRecoveryCode,PASSWORD_DEFAULT)]); }
            $pdo->commit();
            $_SESSION['admin_2fa_recovery_once']=['user_id'=>(int)$user['id'],'codes'=>$codes];
            admin_redirect('profile.php#security');
        }
    } catch(Throwable $e) {
        if(isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        $securityError=$e instanceof RuntimeException?$e->getMessage():'تعذر تحديث إعدادات الأمان.';
    }
}
$securityQuery = db()->prepare('SELECT email,two_factor_enabled,two_factor_secret,two_factor_pending_secret FROM users WHERE id=:id LIMIT 1');
$securityQuery->execute([':id'=>(int)$user['id']]);
$securityAccount = $securityQuery->fetch() ?: [];
$admin2faPending = !empty($securityAccount['two_factor_pending_secret']) ? vexoo_decrypt_secret((string)$securityAccount['two_factor_pending_secret']) : '';
$admin2faUri = $admin2faPending ? vexoo_totp_uri($admin2faPending,(string)$securityAccount['email'],'VEXOO Admin') : '';
$adminRecoveryCodes = [];
if (!empty($_SESSION['admin_2fa_recovery_once']['user_id']) && (int)$_SESSION['admin_2fa_recovery_once']['user_id']===(int)$user['id']) {
    $adminRecoveryCodes=$_SESSION['admin_2fa_recovery_once']['codes'];
    unset($_SESSION['admin_2fa_recovery_once']);
}
$roleLabel = match ((string)($user['role'] ?? '')) {
    'admin'  => admin_t('Administrator', 'مدير'),
    'editor' => admin_t('Editor', 'محرر'),
    default  => (string)($user['role'] ?? ''),
};
$statusLabel = match ((string)($user['status'] ?? '')) {
    'active'    => admin_t('Active', 'نشط'),
    'inactive'  => admin_t('Inactive', 'غير نشط'),
    'pending'   => admin_t('Pending', 'قيد الانتظار'),
    'suspended' => admin_t('Suspended', 'موقوف'),
    default     => (string)($user['status'] ?? ''),
};
$createdAt = (string)($user['created_at'] ?? '');
$createdTimestamp = $createdAt !== '' ? strtotime($createdAt) : false;
$joinedDate = $createdTimestamp
    ? admin_t(format_date($createdAt), date('Y-m-d H:i', $createdTimestamp))
    : ($createdAt === '' ? '—' : $createdAt);

include __DIR__ . '/includes/header.php';
?>

<div class="row g-3">
  <!-- Profile card -->
  <div class="col-lg-4">
    <div class="card ap-profile-sum">
      <div class="card-body text-center">
        <img src="<?= e(avatar_url($user['avatar'], $user['name'])) ?>"
             class="rounded-circle mb-3 ap-avatar-lg" width="120" height="120" alt="<?= e(admin_t('Profile avatar', 'الصورة الرمزية للملف الشخصي')) ?>">
        <h5 class="mb-0"><?= e($user['name']) ?></h5>
        <p class="text-muted small mb-2"><?= e($user['email']) ?></p>
        <span class="badge role-<?= e($user['role']) ?>"><?= e($roleLabel) ?></span>
        <span class="badge status-<?= e($user['status']) ?>"><?= e($statusLabel) ?></span>
        <div class="mt-3">
          <div class="ap-kv"><span><?= admin_t('Role', 'الدور') ?></span><b><?= e($roleLabel) ?></b></div>
          <div class="ap-kv"><span><?= admin_t('Phone', 'الهاتف') ?></span><b><?= e($user['phone'] ?: '—') ?></b></div>
          <div class="ap-kv"><span><?= admin_t('Joined', 'تاريخ الانضمام') ?></span><b><?= e($joinedDate) ?></b></div>
          <div class="ap-kv"><span><?= admin_t('Two-factor authentication', 'التحقق بخطوتين') ?></span><b class="<?= !empty($securityAccount['two_factor_enabled']) ? 'text-success' : 'text-danger' ?>"><?= !empty($securityAccount['two_factor_enabled']) ? admin_t('Enabled', 'مفعّلة') : admin_t('Disabled', 'معطّلة') ?></b></div>
        </div>
      </div>
    </div>
  </div>

  <!-- Forms -->
  <div class="col-lg-8">
    <div class="card mb-3">
      <div class="card-body">
        <h5 class="card-title"><?= admin_t('Profile information', 'معلومات الملف الشخصي') ?></h5>

        <?php foreach ($errors as $err): ?>
          <div class="alert alert-danger py-2"><?= e($err) ?></div>
        <?php endforeach; ?>

        <form method="post" enctype="multipart/form-data" autocomplete="off">
          <?= csrf_field() ?>
          <input type="hidden" name="form" value="profile">

          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label"><?= admin_t('Name', 'الاسم') ?></label>
              <input type="text" name="name" class="form-control"
                     value="<?= e($user['name']) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label"><?= admin_t('Email', 'البريد الإلكتروني') ?></label>
              <input type="email" name="email" class="form-control"
                     value="<?= e($user['email']) ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label"><?= admin_t('Phone', 'الهاتف') ?></label>
              <input type="text" name="phone" class="form-control"
                     value="<?= e($user['phone'] ?? '') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label"><?= admin_t('Avatar (JPG/PNG, ≤ 2 MB)', 'الصورة الرمزية (JPG/PNG، ≤ 2 ميجابايت)') ?></label>
              <input type="file" name="avatar" class="form-control" accept="image/*">
            </div>
            <div class="col-12">
              <label class="form-label"><?= admin_t('Bio', 'نبذة') ?></label>
              <textarea name="bio" class="form-control" rows="3"><?= e($user['bio'] ?? '') ?></textarea>
            </div>
          </div>

          <div class="mt-3">
            <button class="btn btn-primary" type="submit"><i class="bi bi-check2"></i> <?= admin_t('Save changes', 'حفظ التغييرات') ?></button>
          </div>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title"><?= admin_t('Change password', 'تغيير كلمة المرور') ?></h5>

        <?php foreach ($pwErrors as $err): ?>
          <div class="alert alert-danger py-2"><?= e($err) ?></div>
        <?php endforeach; ?>

        <form method="post" autocomplete="off">
          <?= csrf_field() ?>
          <input type="hidden" name="form" value="password">

          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label"><?= admin_t('Current password', 'كلمة المرور الحالية') ?></label>
              <input type="password" name="current_password" class="form-control" required>
            </div>
            <div class="col-md-4">
              <label class="form-label"><?= admin_t('New password', 'كلمة المرور الجديدة') ?></label>
              <input type="password" name="new_password" class="form-control" minlength="6" required>
            </div>
            <div class="col-md-4">
              <label class="form-label"><?= admin_t('Confirm new password', 'تأكيد كلمة المرور الجديدة') ?></label>
              <input type="password" name="confirm_password" class="form-control" minlength="6" required>
            </div>
          </div>

          <div class="mt-3">
            <button class="btn btn-dark" type="submit"><i class="bi bi-shield-lock"></i> <?= admin_t('Update password', 'تحديث كلمة المرور') ?></button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<div class="row mt-3" id="security">
 <div class="col-12"><div class="card border-0 shadow-sm" style="border-radius:24px;overflow:hidden"><div class="card-body p-4">
  <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
   <div><span class="small text-uppercase fw-bold text-muted"><?=admin_t('Security','الأمان')?></span><h4 class="fw-bold mb-2 mt-1"><?=admin_t('Two-factor authentication (2FA)','التحقق بخطوتين 2FA')?></h4><p class="text-muted small mb-0"><?=admin_t('Protect administrator sign-in with Google Authenticator and one-time recovery codes.','احمِ دخول المسؤول باستخدام Google Authenticator ورموز الاستعادة أحادية الاستخدام.')?></p></div>
   <span class="badge <?=$securityAccount['two_factor_enabled']?'text-bg-success':'text-bg-secondary'?>"><?=$securityAccount['two_factor_enabled']?admin_t('Enabled','مفعّل'):admin_t('Disabled','معطّل')?></span>
  </div>
  <?php if($securityError):?><div class="alert alert-danger"><?=e($securityError)?></div><?php endif;?>
  <?php if($adminRecoveryCodes):?>
    <div class="alert alert-warning"><strong><?=admin_t('Save these recovery codes now. They are shown only once.','احفظ رموز الاستعادة الآن. ستظهر مرة واحدة فقط.')?></strong>
    <div class="row row-cols-2 row-cols-md-4 g-2 mt-3"><?php foreach($adminRecoveryCodes as $rc):?><div class="col"><code class="d-block bg-white border rounded-3 p-2 text-center fw-bold" style="letter-spacing:.04em;font-size:.88rem"><?=e($rc)?></code></div><?php endforeach;?></div>
    <button type="button" class="btn btn-outline-dark btn-sm mt-3" onclick="navigator.clipboard.writeText(<?=e(json_encode(implode("\\n",$adminRecoveryCodes)))?>)"><?=admin_t('Copy codes','نسخ الرموز')?></button></div>
  <?php endif;?>
  <?php if(!empty($securityAccount['two_factor_enabled'])):?>
    <p><?=admin_t('Google Authenticator is active. Use it at every sign-in, or use one unused recovery code.','Google Authenticator مفعّل. استخدمه عند كل تسجيل دخول أو استخدم رمز استعادة غير مستخدم.')?></p>
    <form method="post" class="row g-2 mb-3"><?=csrf_field()?><input type="hidden" name="form" value="security"><input type="hidden" name="security_action" value="recovery"><div class="col-md-6"><input class="form-control" name="totp" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="<?=admin_t('Current authenticator code','رمز التطبيق الحالي')?>" required></div><div class="col-md-6"><button class="btn btn-dark w-100"><?=admin_t('Generate 8 new recovery codes','إنشاء 8 رموز استعادة جديدة')?></button></div></form>
    <form method="post" class="row g-2"><?=csrf_field()?><input type="hidden" name="form" value="security"><input type="hidden" name="security_action" value="disable"><div class="col-md-5"><input type="password" class="form-control" name="current_password" placeholder="<?=admin_t('Current password','كلمة المرور الحالية')?>" required></div><div class="col-md-5"><input class="form-control" name="totp" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="<?=admin_t('Authenticator code','رمز التطبيق')?>" required></div><div class="col-md-2"><button class="btn btn-outline-danger w-100"><?=admin_t('Disable','تعطيل')?></button></div></form>
  <?php elseif($admin2faPending && !empty($_SESSION['admin_2fa_setup'])):?>
    <p><?=admin_t('Scan the QR code in Google Authenticator, then enter the generated code and your password.','امسح رمز QR في Google Authenticator، ثم أدخل الرمز الناتج وكلمة المرور.')?></p>
    <div id="adminProfile2faQr" class="mb-3"></div><code class="d-block p-3 bg-light text-break mb-3"><?=e($admin2faPending)?></code>
    <form method="post" class="row g-2"><?=csrf_field()?><input type="hidden" name="form" value="security"><input type="hidden" name="security_action" value="enable"><div class="col-md-5"><input type="password" class="form-control" name="current_password" placeholder="<?=admin_t('Current password','كلمة المرور الحالية')?>" required></div><div class="col-md-5"><input class="form-control" name="totp" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" placeholder="<?=admin_t('6-digit code','رمز من 6 أرقام')?>" required></div><div class="col-md-2"><button class="btn btn-success w-100"><?=admin_t('Verify & enable','تحقق وتفعيل')?></button></div></form>
    <form method="post" class="mt-2"><?=csrf_field()?><input type="hidden" name="form" value="security"><input type="hidden" name="security_action" value="cancel_setup"><button class="btn btn-outline-secondary btn-sm"><?=admin_t('Cancel setup','إلغاء الإعداد')?></button></form>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script><script>document.addEventListener('DOMContentLoaded',function(){var el=document.getElementById('adminProfile2faQr');if(el&&window.QRCode)new QRCode(el,{text:<?=json_encode($admin2faUri,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)?>,width:210,height:210});});</script>
  <?php else:?>
    <form method="post"><?=csrf_field()?><input type="hidden" name="form" value="security"><input type="hidden" name="security_action" value="start"><button class="btn btn-primary"><i class="bi bi-shield-check"></i> <?=admin_t('Enable 2FA','تفعيل 2FA')?></button></form>
  <?php endif;?>
 </div></div></div>
</div>
<?php include __DIR__ . '/includes/footer.php'; ?>
