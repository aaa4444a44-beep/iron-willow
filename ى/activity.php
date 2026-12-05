<?php
require_once __DIR__ . '/includes/auth.php';
require_login();

// Activity history is no longer available in the admin panel.
admin_redirect('dashboard.php');
