<?php
declare(strict_types=1);

class AuthController
{
    private const MAX_FAILURES = 5;
    private const LOCK_MINUTES = 5;

    private static function clientIp(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }

    /**
     * DB-backed login rate limiting (login_attempts table), keyed by
     * IP + identifier. 5 failures within the lock window -> 5 minute lock.
     * Session counters are kept as an extra layer. Never logs keys/passwords:
     * for user logins the identifier stored is the key fingerprint, not the key.
     */
    private static function checkRateLimit(string $type, string $identifier): ?string
    {
        // Session layer (extra)
        $attempts = $_SESSION['_login_attempts'] ?? 0;
        $lockUntil = $_SESSION['_login_lock_until'] ?? 0;
        if ($lockUntil > time()) {
            $mins = (int)ceil(($lockUntil - time()) / 60);
            return "Too many failed attempts. Please try again in {$mins} minute(s).";
        }
        if ($attempts >= self::MAX_FAILURES) {
            $_SESSION['_login_lock_until'] = time() + self::LOCK_MINUTES * 60;
            $_SESSION['_login_attempts'] = 0;
            return "Too many failed attempts. Locked for 5 minutes.";
        }

        // Database layer
        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare("
                SELECT COUNT(*) FROM login_attempts
                WHERE ip_address = ? AND identifier = ? AND identifier_type = ? AND success = 0
                  AND attempted_at >= datetime('now', '-' || ? || ' minutes')
            ");
            $stmt->execute([self::clientIp(), $identifier, $type, self::LOCK_MINUTES]);
            $failures = (int)$stmt->fetchColumn();
            if ($failures >= self::MAX_FAILURES) {
                return "Too many failed attempts. Please try again in 5 minute(s).";
            }
        } catch (Throwable $e) {
            // If the attempts table is unavailable, session layer still applies.
        }
        return null;
    }

    private static function recordAttempt(string $type, string $identifier, bool $success): void
    {
        if ($success) {
            unset($_SESSION['_login_attempts'], $_SESSION['_login_lock_until']);
        } else {
            $_SESSION['_login_attempts'] = ($_SESSION['_login_attempts'] ?? 0) + 1;
        }
        try {
            $pdo = Database::getConnection();
            $pdo->prepare("INSERT INTO login_attempts (ip_address, identifier, identifier_type, success) VALUES (?, ?, ?, ?)")
                ->execute([self::clientIp(), $identifier, $type, $success ? 1 : 0]);
        } catch (Throwable $e) {
            // Silent fail — session counters still recorded above.
        }
    }

    /**
     * ONE login for everyone — Super Admin, Agent and User all sign in
     * from the same page with Username/Email + Password, and land on
     * their own dashboard by role. Old user accounts can still log in
     * with their SM- Login Key (password left empty).
     */
    public static function login(): array
    {
        if (!Security::verifyCsrf($_POST['_csrf'] ?? '')) {
            return ['ok' => false, 'message' => 'Invalid security token. Refresh and try again.'];
        }

        $identifier = trim($_POST['identifier'] ?? $_POST['email'] ?? $_POST['login_key'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        if ($identifier === '') {
            return ['ok' => false, 'message' => 'Please enter your Username or Email.'];
        }

        $identLower = strtolower($identifier);
        if ($err = self::checkRateLimit('login', $identLower)) {
            return ['ok' => false, 'message' => $err];
        }
        if ($password === '') {
            self::recordAttempt('login', $identLower, false);
            return ['ok' => false, 'message' => 'Please enter your password.'];
        }

        $pdo = Database::getConnection();

        // 1) Super Admin (email or username + password)
        $stmt = $pdo->prepare("SELECT id, name, password_hash, status FROM admins WHERE email = ? OR username = ? LIMIT 1");
        $stmt->execute([$identLower, $identLower]);
        $admin = $stmt->fetch();
        if ($admin && $admin['status'] === 'active' && password_verify($password, $admin['password_hash'])) {
            self::recordAttempt('login', $identLower, true);
            self::finishRoleLogin($pdo, 'admin', $admin, 'admins');
            return ['ok' => true, 'redirect' => app_url('/' . ADMIN_SECRET_PATH . '/dashboard')];
        }

        // 2) Agent (email + password). A blocked or deleted Agent can
        // never log in, by any route.
        $stmt = $pdo->prepare("SELECT id, name, password_hash, status, is_deleted FROM agents WHERE email = ? LIMIT 1");
        $stmt->execute([$identLower]);
        $agent = $stmt->fetch();
        if ($agent && password_verify($password, $agent['password_hash'])
            && ($agent['status'] !== 'active' || !empty($agent['is_deleted']))) {
            self::recordAttempt('login', $identLower, false);
            return ['ok' => false, 'message' => 'Your account is blocked. Please contact the Admin.'];
        }
        if ($agent && $agent['status'] === 'active' && empty($agent['is_deleted']) && password_verify($password, $agent['password_hash'])) {
            self::recordAttempt('login', $identLower, true);
            self::finishRoleLogin($pdo, 'agent', $agent, 'agents');
            return ['ok' => true, 'redirect' => app_url('/agent/dashboard')];
        }

        // 3) User (username or email + password, created by their Agent)
        $candidate = false;
        try {
            $stmt = $pdo->prepare("SELECT u.id, u.agent_id, u.name, u.email, u.username, u.password_hash, u.status,
                                          a.status AS agent_status, a.is_deleted AS agent_deleted
                                   FROM users u JOIN agents a ON a.id = u.agent_id
                                   WHERE (u.username = ? OR u.email = ?) AND u.status = 'active' LIMIT 1");
            $stmt->execute([$identifier, $identLower]);
            $candidate = $stmt->fetch();
        } catch (Throwable $e) {
            $candidate = false;
        }
        if ($candidate && !empty($candidate['password_hash']) && password_verify($password, $candidate['password_hash'])) {
            // Agent blocked/deleted: none of its users can log in either.
            if (($candidate['agent_status'] ?? '') !== 'active' || !empty($candidate['agent_deleted'])) {
                self::recordAttempt('login', $identLower, false);
                return ['ok' => false, 'message' => 'Your account is blocked. Please contact your Agent.'];
            }
            self::recordAttempt('login', $identLower, true);
            self::finishUserLogin($pdo, $candidate);
            return ['ok' => true, 'redirect' => app_url('/dashboard')];
        }

        self::recordAttempt('login', $identLower, false);
        if ($candidate && empty($candidate['password_hash'])) {
            return ['ok' => false, 'message' => 'No password is set for this account yet. Please ask your Agent to set a password.'];
        }
        return ['ok' => false, 'message' => 'Invalid username/email or password.'];
    }

    private static function finishRoleLogin(PDO $pdo, string $role, array $account, string $table): void
    {
        session_regenerate_id(true);
        $_SESSION['auth_role'] = $role;
        $_SESSION['auth_id']   = (int)$account['id'];
        $_SESSION['auth_name'] = $account['name'];
        unset($_SESSION['agent_id']);
        self::loadTheme($pdo, $table, (int)$account['id']);
        $pdo->prepare("UPDATE {$table} SET last_login_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$account['id']]);
        self::logAudit($role, (int)$account['id'], $role . '_login');
    }

    private static function finishUserLogin(PDO $pdo, array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['auth_role'] = 'user';
        $_SESSION['auth_id']   = (int)$user['id'];
        $_SESSION['agent_id']  = (int)$user['agent_id'];
        $_SESSION['auth_name'] = $user['name'];
        self::loadTheme($pdo, 'users', (int)$user['id']);

        $pdo->prepare("UPDATE users SET last_login_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$user['id']]);
        self::logAudit('user', (int)$user['id'], 'user_login');
    }

    // Load the account's saved background theme into the session.
    // Defensive: on an older database without the theme_preference column
    // the query fails and the cookie / white default applies instead.
    private static function loadTheme(PDO $pdo, string $table, int $id): void
    {
        if (!in_array($table, ['users', 'agents', 'admins'], true)) {
            return;
        }
        try {
            $stmt = $pdo->prepare("SELECT theme_preference FROM {$table} WHERE id = ? LIMIT 1");
            $stmt->execute([$id]);
            $theme = $stmt->fetchColumn();
            $_SESSION['theme'] = ($theme === 'dark') ? 'dark' : 'light';
        } catch (Throwable $e) {
            $_SESSION['theme'] = (($_COOKIE['sms_theme'] ?? '') === 'dark') ? 'dark' : 'light';
        }
    }

    public static function logout(): void
    {
        session_unset();
        session_destroy();
        header('Location: ' . app_url('/login'));
        exit;
    }

    public static function requireRole(string $role): void
    {
        if (($_SESSION['auth_role'] ?? '') !== $role || empty($_SESSION['auth_id'])) {
            header('Location: ' . app_url('/login'));
            exit;
        }
        // Live status: if the account (or, for a user, their Agent) was
        // blocked or deleted after login, the session ends immediately.
        try {
            $pdo = Database::getConnection();
            $id = (int)$_SESSION['auth_id'];
            $active = false;
            if ($role === 'admin') {
                $st = $pdo->prepare("SELECT status FROM admins WHERE id = ? LIMIT 1");
                $st->execute([$id]);
                $active = $st->fetchColumn() === 'active';
            } elseif ($role === 'agent') {
                $st = $pdo->prepare("SELECT status, is_deleted FROM agents WHERE id = ? LIMIT 1");
                $st->execute([$id]);
                $row = $st->fetch();
                $active = $row && $row['status'] === 'active' && empty($row['is_deleted']);
            } elseif ($role === 'user') {
                $st = $pdo->prepare("SELECT u.status, a.status AS agent_status, a.is_deleted AS agent_deleted
                                     FROM users u JOIN agents a ON a.id = u.agent_id
                                     WHERE u.id = ? LIMIT 1");
                $st->execute([$id]);
                $row = $st->fetch();
                $active = $row && $row['status'] === 'active'
                    && $row['agent_status'] === 'active' && empty($row['agent_deleted']);
            }
            if (!$active) {
                session_unset();
                session_destroy();
                header('Location: ' . app_url('/login?blocked=1'));
                exit;
            }
        } catch (Throwable $e) {
            // Never lock everyone out over a status-check error.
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
