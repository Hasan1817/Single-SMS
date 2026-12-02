<?php
declare(strict_types=1);

// ইতিমধ্যে লগইন করা থাকলে সরাসরি ড্যাশবোর্ডে পাঠাবে
if (($_SESSION['auth_role'] ?? '') === 'admin' && !empty($_SESSION['auth_id'])) {
    header('Location: ' . app_url('/' . ADMIN_SECRET_PATH . '/dashboard'));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $res = AuthController::loginAdmin();
    if ($res['ok']) {
        header('Location: ' . $res['redirect']);
        exit;
    }
    $error = $res['message'];
}

$mode = 'admin';
require __DIR__ . '/../../../views/auth/login.php';