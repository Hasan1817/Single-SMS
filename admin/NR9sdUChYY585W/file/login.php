<?php
declare(strict_types=1);

// One login for everyone: Admin, Agent and User all sign in at /login.
if (($_SESSION['auth_role'] ?? '') === 'admin' && !empty($_SESSION['auth_id'])) {
    header('Location: ' . app_url('/' . ADMIN_SECRET_PATH . '/dashboard'));
} else {
    header('Location: ' . app_url('/login'));
}
exit;
