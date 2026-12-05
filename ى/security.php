<?php
require_once __DIR__ . '/includes/auth.php';
require_login();
admin_redirect('profile.php#security');
