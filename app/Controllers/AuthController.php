<?php
declare(strict_types=1);

class AuthController
{
    private static function checkRateLimit(): ?string
    {
        $attempts = $_SESSION['_login_attempts'] ?? 0;
        $lockUntil = $_SESSION['_login_lock_until'] ?? 0;

        if ($lockUntil > time()) {
            $mins = ceil(($lockUntil - time()) / 60);
            return "Too many failed attempts. Please try again in {$mins} minute(s).";
        }
        if ($attempts >= 5) {
            $_SESSION['_login_lock_until'] = time() + 300;
            $_SESSION['_login_attempts'] = 0;
            return "Too many failed attempts. Locked for 5 minutes.";
        }
        return null;
    }

    private static function recordFailure(): void
    {
        $_SESSION['_login_attempts'] = ($_SESSION['_login_attempts'] ?? 0) + 1;
    }

    private static function clearFailures(): void
    {
        unset($_SESSION['_login_attempts'], $_SESSION['_login_lock_until']);
    }

    public static function loginUser(): array
    {
        if (!Security::verifyCsrf($_POST['_csrf'] ?? '')) {
            return ['ok' => false, 'message' => 'Invalid security token. Refresh and try again.'];
        }
        if ($err = self::checkRateLimit()) {
            return ['ok' => false, 'message' => $err];
        }

        $loginKey = trim($_POST['login_key'] ?? '');
        if ($loginKey === '') {
            return ['ok' => false, 'message' => 'Please enter your Login Key.'];
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->query("SELECT id, agent_id, name, email, login_key_hash, status FROM users WHERE status = 'active'");
        $users = $stmt->fetchAll();

        foreach ($users as $user) {
            if (password_verify($loginKey, $user['login_key_hash'])) {
                self::clearFailures();
                session_regenerate_id(true);
                $_SESSION['auth_role'] = 'user';
                $_SESSION['auth_id']   = (int)$user['id'];
                $_SESSION['agent_id']  = (int)$user['agent_id'];
                $_SESSION['auth_name'] = $user['name'];

                $pdo->prepare("UPDATE users SET last_login_at = NOW() WHERE id = ?")->execute([$user['id']]);
                self::logAudit('user', (int)$user['id'], 'user_login');
                return ['ok' => true, 'redirect' => '/dashboard'];
            }
        }

        self::recordFailure();
        return ['ok' => false, 'message' => 'Invalid or inactive Login Key.'];
    }

    public static function loginAgent(): array
    {
        if (!Security::verifyCsrf($_POST['_csrf'] ?? '')) {
            return ['ok' => false, 'message' => 'Invalid security token.'];
        }
        if ($err = self::checkRateLimit()) {
            return ['ok' => false, 'message' => $err];
        }

        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, name, password_hash, status FROM agents WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $agent = $stmt->fetch();

        if ($agent && $agent['status'] === 'active' && password_verify($password, $agent['password_hash'])) {
            self::clearFailures();
            session_regenerate_id(true);
            $_SESSION['auth_role'] = 'agent';
            $_SESSION['auth_id']   = (int)$agent['id'];
            $_SESSION['auth_name'] = $agent['name'];

            $pdo->prepare("UPDATE agents SET last_login_at = NOW() WHERE id = ?")->execute([$agent['id']]);
            self::logAudit('agent', (int)$agent['id'], 'agent_login');
            return ['ok' => true, 'redirect' => '/agent/dashboard'];
        }

        self::recordFailure();
        return ['ok' => false, 'message' => 'Invalid email or password.'];
    }

    public static function loginAdmin(): array
    {
        if (!Security::verifyCsrf($_POST['_csrf'] ?? '')) {
            return ['ok' => false, 'message' => 'Invalid security token.'];
        }
        if ($err = self::checkRateLimit()) {
            return ['ok' => false, 'message' => $err];
        }

        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, name, password_hash, status FROM admins WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $admin = $stmt->fetch();

        if ($admin && $admin['status'] === 'active' && password_verify($password, $admin['password_hash'])) {
            self::clearFailures();
            session_regenerate_id(true);
            $_SESSION['auth_role'] = 'admin';
            $_SESSION['auth_id']   = (int)$admin['id'];
            $_SESSION['auth_name'] = $admin['name'];

            $pdo->prepare("UPDATE admins SET last_login_at = NOW() WHERE id = ?")->execute([$admin['id']]);
            self::logAudit('admin', (int)$admin['id'], 'admin_login');
            return ['ok' => true, 'redirect' => '/' . ADMIN_SECRET_PATH . '/dashboard'];
        }

        self::recordFailure();
        return ['ok' => false, 'message' => 'Invalid admin credentials.'];
    }

    public static function logout(): void
    {
        $role = $_SESSION['auth_role'] ?? 'user';
        session_unset();
        session_destroy();
        $target = ($role === 'admin') ? '/' . ADMIN_SECRET_PATH : (($role === 'agent') ? '/agent/login' : '/login');
        header("Location: {$target}");
        exit;
    }

    public static function requireRole(string $role): void
    {
        if (($_SESSION['auth_role'] ?? '') !== $role || empty($_SESSION['auth_id'])) {
            $target = ($role === 'admin') ? '/' . ADMIN_SECRET_PATH : (($role === 'agent') ? '/agent/login' : '/login');
            header("Location: {$target}");
            exit;
        }
    }

    private static function logAudit(string $role, int $id, string $action): void
    {
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare("INSERT INTO audit_logs (actor_role, actor_id, action, ip_address) VALUES (?, ?, ?, ?)");
            $stmt->execute([$role, $id, $action, $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0']);
        } catch (Throwable $e) {
            // Silent fail
        }
    }
}
