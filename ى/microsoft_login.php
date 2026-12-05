<?php
require_once __DIR__ . '/includes/auth.php';
require_once ROOT_PATH . '/includes/microsoft_oauth.php';
require_role('admin');
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    require_csrf();
    $secret=trim((string)($_POST['microsoft_client_secret']??''));
    $override=trim((string)($_POST['microsoft_redirect_uri']??''));
    if($secret!=='') merchant_platform_save_setting('microsoft_client_secret',$secret);
    merchant_platform_save_setting('microsoft_redirect_uri',$override);
    flash('success',admin_t('Microsoft sign-in settings saved.','تم حفظ إعدادات تسجيل الدخول بمايكروسوفت.'));
    admin_redirect('microsoft_login.php');
}
$secret=microsoft_oauth_client_secret();
$redirect=microsoft_oauth_redirect_uri();
include __DIR__.'/includes/header.php';
?>
<?php $msConfigured = $secret!=='' && microsoft_oauth_client_id()!==''; ?>
<div class="card"><div class="card-body p-4">
<div class="d-flex align-items-center flex-wrap gap-2 pb-3 mb-3 border-bottom">
  <span class="ap-mssq"><i style="background:#f25022"></i><i style="background:#7fba00"></i><i style="background:#00a4ef"></i><i style="background:#ffb900"></i></span>
  <strong><?= admin_t('Microsoft sign-in','تسجيل الدخول بمايكروسوفت') ?></strong>
  <span class="badge <?= $msConfigured?'text-bg-success':'text-bg-secondary' ?> ms-auto"><?= $msConfigured?admin_t('Enabled','مفعّل'):admin_t('Disabled','معطّل') ?></span>
</div>
<label class="form-label">Application (client) ID</label>
<input class="form-control font-monospace" dir="ltr" readonly value="<?= e(microsoft_oauth_client_id()) ?>">
<label class="form-label mt-3"><?= admin_t('Add this link in Microsoft Entra → Authentication → Web → Redirect URI:','أضف هذا الرابط في Microsoft Entra → Authentication → Web → Redirect URI:') ?></label>
<div class="ap-copybox"><code id="msRedirectUri"><?= e($redirect) ?></code><button class="ap-copy-btn" type="button" onclick="navigator.clipboard&&navigator.clipboard.writeText(document.getElementById('msRedirectUri').textContent);this.textContent='<?= e(admin_t('Copied','تم النسخ')) ?>'"><?= admin_t('Copy','نسخ') ?></button></div>
<form method="post" autocomplete="off" class="mt-3"><?= csrf_field() ?>
<label class="form-label" for="microsoftSecret">Client secret Value</label>
<input class="form-control font-monospace" id="microsoftSecret" name="microsoft_client_secret" type="password" placeholder="<?= $secret!==''?'••••••••••••••••':'الصق Client secret Value هنا' ?>" dir="ltr">
<div class="form-text">إذا كان السر محفوظاً، اترك الحقل فارغاً. لا تستخدم Secret ID.</div>
<input type="hidden" name="microsoft_redirect_uri" value="">
<div class="ap-savebar mt-3"><button class="btn btn-primary" type="submit">حفظ وتفعيل Microsoft</button><span class="hint"><?= admin_t('Enter the keys and save for Microsoft sign-in to start working.','أدخل المفاتيح واحفظ ليبدأ الدخول بمايكروسوفت بالعمل.') ?></span></div>
</form></div></div>
<?php include __DIR__.'/includes/footer.php'; ?>
