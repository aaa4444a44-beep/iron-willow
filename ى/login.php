<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/../includes/merchant_platform.php';

if (is_logged_in()) {
    admin_redirect('dashboard.php');
}

$adminLanguage = admin_language();
$switchLanguage = $adminLanguage === 'ar' ? 'en' : 'ar';
$switchLabel = $adminLanguage === 'ar'
    ? admin_t('English', 'الإنجليزية')
    : admin_t('Arabic', 'العربية');

$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $action = (string)($_POST['action'] ?? 'password');
    if ($action === 'verify_2fa') {
        $pending = vexoo_pending_2fa('admin');
        $submittedCode = trim((string)($_POST['totp'] ?? ''));
        $code = preg_replace('/\\D+/', '', $submittedCode);
        if (!$pending || time()-(int)$pending['at'] > 300) {
            vexoo_clear_pending_2fa('admin');
            $errors[] = admin_t('Login session expired. Please sign in again.', 'انتهت جلسة الدخول. يرجى تسجيل الدخول مجدداً.');
        } else {
            $q=db()->prepare("SELECT * FROM users WHERE id=:id AND status='active' LIMIT 1");
            $q->execute([':id'=>(int)$pending['id']]); $u=$q->fetch();
            $secret = $u && !empty($u['two_factor_secret']) ? vexoo_decrypt_secret((string)$u['two_factor_secret']) : '';
            $valid = $u && $secret !== '' && vexoo_totp_verify($secret,$code);
            if (!$valid && $u) {
                // Recovery codes are scoped to this admin user and deleted atomically after use.
                $recoveryCode = strtoupper(preg_replace('/[^A-Z0-9]/i','',$submittedCode));
                if (preg_match('/^[A-F0-9]{12}$/', $recoveryCode)) {
                    $recoveryPdo=db();
                    try {
                        $recoveryPdo->beginTransaction();
                        $rq=$recoveryPdo->prepare('SELECT id,code_hash FROM user_2fa_recovery_codes WHERE user_id=:id AND used_at IS NULL ORDER BY id ASC FOR UPDATE');
                        $rq->execute([':id'=>(int)$u['id']]);
                        foreach ($rq->fetchAll() as $rr) {
                            if (password_verify($recoveryCode,(string)$rr['code_hash'])) {
                                $consume=$recoveryPdo->prepare('DELETE FROM user_2fa_recovery_codes WHERE id=:code_id AND user_id=:user_id');
                                $consume->execute([':code_id'=>(int)$rr['id'],':user_id'=>(int)$u['id']]);
                                $valid=$consume->rowCount()===1;
                                break;
                            }
                        }
                        $recoveryPdo->commit();
                    } catch (Throwable $recoveryError) {
                        if ($recoveryPdo->inTransaction()) $recoveryPdo->rollBack();
                        $valid=false;
                    }
                }
            }
            if (!$u || !$valid) {
                $errors[] = admin_t('Invalid authenticator or recovery code.', 'رمز المصادقة أو رمز الاستعادة غير صحيح.');
            } else {
                session_regenerate_id(true);
                $_SESSION['user']=['id'=>(int)$u['id'],'name'=>$u['name'],'email'=>$u['email'],'role'=>$u['role'],'avatar'=>$u['avatar'],'session_version'=>(int)$u['session_version']];
                vexoo_clear_pending_2fa('admin');
                log_activity('login_2fa','User completed two-factor sign in');
                admin_redirect('dashboard.php');
            }
        }
    } else {
    $email    = trim($_POST['email']    ?? '');
    $password = (string)($_POST['password'] ?? '');

    if (!$email || !$password) {
        $errors[] = admin_t('Email and password are required.', 'البريد الإلكتروني وكلمة المرور مطلوبان.');
    } elseif (!attempt_login($email, $password)) {
        $errors[] = admin_t('Invalid credentials, or your account is disabled.', 'بيانات الدخول غير صحيحة، أو أن حسابك معطّل.');
    } else {
        if (!vexoo_pending_2fa('admin')) {
            flash('success', admin_t('Welcome back, ', 'مرحبًا بعودتك، ') . current_user()['name'] . '!');
            admin_redirect('dashboard.php');
        }
    }
    set_old(['email' => $email]);
    }
}

$siteName = merchant_platform_brand_name($adminLanguage);
$platformLogo = merchant_platform_logo_url();
$adminCssVersion = (string)(@filemtime(ROOT_PATH . '/assets/css/style.css') ?: 1);
?>
<!doctype html>
<html lang="<?= e($adminLanguage) ?>" dir="<?= $adminLanguage === 'ar' ? 'rtl' : 'ltr' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(admin_t('Login', 'تسجيل الدخول')) ?> · <?= e($siteName) ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/<?= $adminLanguage === 'ar' ? 'bootstrap.rtl.min.css' : 'bootstrap.min.css' ?>">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="<?= e(url('assets/css/style.css?v=' . $adminCssVersion)) ?>">
</head>
<body>
<div class="auth-wrapper">
  <div class="card auth-card">
    <div class="card-body">

      <div class="text-end mb-3">
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(admin_language_switch_url($switchLanguage)) ?>"
           title="<?= e(admin_t('Switch language', 'تغيير اللغة')) ?>"
           aria-label="<?= e(admin_t('Switch language to Arabic', 'تغيير اللغة إلى الإنجليزية')) ?>">
          <i class="bi bi-translate"></i> <?= e($switchLabel) ?>
        </a>
      </div>

      <div class="auth-brand">
        <div class="brand-icon<?= $platformLogo !== '' ? ' has-logo' : '' ?>"><?php if ($platformLogo !== ''): ?><img src="<?= e($platformLogo) ?>" alt="<?= e($siteName) ?>"><?php else: ?><i class="bi bi-shield-lock-fill"></i><?php endif; ?></div>
        <h4 class="mb-0"><?= e($siteName) ?></h4>
        <p class="text-muted small mb-0"><?= e(admin_t('Sign in to your account', 'سجّل الدخول إلى حسابك')) ?></p>
      </div>

      <?php foreach (get_flashes() as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?> py-2"><?= e($f['message']) ?></div>
      <?php endforeach; ?>

      <?php foreach ($errors as $err): ?>
        <div class="alert alert-danger py-2"><?= e($err) ?></div>
      <?php endforeach; ?>

      <?php if (vexoo_pending_2fa('admin')): ?>
      <form method="post" autocomplete="off" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="verify_2fa">
        <div class="d-flex gap-2 mb-3">
          <button type="button" class="btn btn-outline-primary flex-fill" id="adminTotpMode"><?=e(admin_t('Authenticator','تطبيق المصادقة'))?></button>
          <button type="button" class="btn btn-outline-secondary flex-fill" id="adminRecoveryMode"><?=e(admin_t('Recovery code','رمز الاستعادة'))?></button>
        </div>
        <label class="form-label" id="admin2faLabel"><?=e(admin_t('Six-digit authenticator code','رمز تطبيق المصادقة المكوّن من 6 أرقام'))?></label>
        <input name="totp" id="admin2faInput" class="form-control form-control-lg text-center mb-3" inputmode="numeric" maxlength="6" required autofocus>
        <button class="btn btn-primary w-100"><?= e(admin_t('Verify and continue','تحقق ومتابعة')) ?></button>
        <script>
        (function(){const i=document.getElementById('admin2faInput'),l=document.getElementById('admin2faLabel'),a=document.getElementById('adminTotpMode'),b=document.getElementById('adminRecoveryMode');
        function set(r){i.value='';i.maxLength=r?40:6;i.inputMode=r?'text':'numeric';i.placeholder=r?'XXXXXXXXXXXX':'000000';l.textContent=r?'<?=e(admin_t('Enter one unused recovery code','أدخل رمز استعادة غير مستخدم'))?>':'<?=e(admin_t('Six-digit authenticator code','رمز تطبيق المصادقة المكوّن من 6 أرقام'))?>';a.classList.toggle('active',!r);b.classList.toggle('active',r)}
        a.addEventListener('click',()=>set(false));b.addEventListener('click',()=>set(true));set(false);})();
        </script>
      </form>
      <?php else: ?>
      <form method="post" autocomplete="off" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="password">
        <div class="mb-3">
          <label class="form-label"><?= e(admin_t('Email address', 'البريد الإلكتروني')) ?></label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-envelope"></i></span>
            <input type="email" name="email" class="form-control"
                   value="<?= old('email') ?>" placeholder="<?= e(admin_t('Email address', 'البريد الإلكتروني')) ?>" required autofocus>
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label"><?= e(admin_t('Password', 'كلمة المرور')) ?></label>
          <div class="input-group">
            <span class="input-group-text"><i class="bi bi-key"></i></span>
            <input type="password" name="password" class="form-control" placeholder="<?= e(admin_t('Password', 'كلمة المرور')) ?>" required>
          </div>
        </div>
        <button class="btn btn-primary w-100">
          <i class="bi bi-box-arrow-in-right"></i> <?= e(admin_t('Sign in', 'تسجيل الدخول')) ?>
        </button>
      </form>
      <?php endif; ?>

    </div>
  </div>
</div>
<?php clear_old(); ?>
</body>
</html>
