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
     * User login — Username or Email + Password (the account the Agent
     * created for the user). Old accounts can still log in with their
     * Login Key: enter the SM- key in the first field and leave the
     * password empty.
     */
    public static function loginUser(): array
    {
        if (!Security::verifyCsrf($_POST['_csrf'] ?? '')) {
            return ['ok' => false, 'message' => 'Invalid security token. Refresh and try again.'];
        }

        // Accept both the new field names and the old 'login_key' field.
        $identifier = trim($_POST['identifier'] ?? $_POST['login_key'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        if ($identifier === '') {
            return ['ok' => false, 'message' => 'Please enter your Username, Email or Login Key.'];
        }

        // Legacy path: an SM- Login Key logs in without a password.
        if (str_starts_with($identifier, 'SM-')) {
            return self::loginUserByKey($identifier);
        }

        $identLower = strtolower($identifier);
        if ($err = self::checkRateLimit('user', $identLower)) {
            return ['ok' => false, 'message' => $err];
        }
        if ($password === '') {
            self::recordAttempt('user', $identLower, false);
            return ['ok' => false, 'message' => 'Please enter your password.'];
        }

        $pdo = Database::getConnection();
        $user = null;
        try {
            $stmt = $pdo->prepare("SELECT id, agent_id, name, email, username, password_hash, status FROM users WHERE (username = ? OR email = ?) AND status = 'active' LIMIT 1");
            $stmt->execute([$identifier, $identLower]);
            $candidate = $stmt->fetch();
        } catch (Throwable $e) {
            $candidate = false;
        }
        if ($candidate && !empty($candidate['password_hash']) && password_verify($password, $candidate['password_hash'])) {
            $user = $candidate;
        }

        if ($user !== null) {
            self::recordAttempt('user', $identLower, true);
            self::finishUserLogin($pdo, $user);
            return ['ok' => true, 'redirect' => app_url('/dashboard')];
        }

        self::recordAttempt('user', $identLower, false);
        if ($candidate && empty($candidate['password_hash'])) {
            return ['ok' => false, 'message' => 'No password is set for this account yet. Please ask your Agent to set a password, or log in with your Login Key.'];
        }
        return ['ok' => false, 'message' => 'Invalid username/email or password.'];
    }

    /** Legacy Login Key login (kept for accounts created before passwords). */
    private static function loginUserByKey(string $loginKey): array
    {
        $fingerprint = Security::loginKeyFingerprint($loginKey);
        if ($err = self::checkRateLimit('user', $fingerprint)) {
            return ['ok' => false, 'message' => $err];
        }

        $pdo = Database::getConnection();

        // Fast path: indexed lookup by fingerprint, then bcrypt verify.
        $user = null;
        $stmt = $pdo->prepare("SELECT id, agent_id, name, email, login_key_hash, status FROM users WHERE login_key_fingerprint = ? AND status = 'active' LIMIT 1");
        $stmt->execute([$fingerprint]);
        $candidate = $stmt->fetch();
        if ($candidate && password_verify($loginKey, $candidate['login_key_hash'])) {
            $user = $candidate;
        }

        // Legacy fallback: fingerprint not yet backfilled. Scan active users once,
        // and backfill the fingerprint on success so future logins use the index.
        if ($user === null && $candidate === false) {
            $stmt = $pdo->query("SELECT id, agent_id, name, email, login_key_hash, status FROM users WHERE status = 'active' AND login_key_fingerprint IS NULL");
            foreach ($stmt->fetchAll() as $row) {
                if (password_verify($loginKey, $row['login_key_hash'])) {
                    $user = $row;
                    try {
                        $pdo->prepare("UPDATE users SET login_key_fingerprint = ? WHERE id = ?")
                            ->execute([$fingerprint, $row['id']]);
                    } catch (Throwable $e) {
                        // Unique conflict or column missing: login still succeeds.
                    }
                    break;
                }
            }
        }

        if ($user !== null) {
            self::recordAttempt('user', $fingerprint, true);
            self::finishUserLogin($pdo, $user);
            return ['ok' => true, 'redirect' => app_url('/dashboard')];
        }

        self::recordAttempt('user', $fingerprint, false);
        return ['ok' => false, 'message' => 'Invalid or inactive Login Key.'];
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

    public static function loginAgent(): array
    {
        if (!Security::verifyCsrf($_POST['_csrf'] ?? '')) {
            return ['ok' => false, 'message' => 'Invalid security token.'];
        }

        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        if ($err = self::checkRateLimit('agent', $email)) {
            return ['ok' => false, 'message' => $err];
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, name, password_hash, status FROM agents WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $agent = $stmt->fetch();

        if ($agent && $agent['status'] === 'active' && password_verify($password, $agent['password_hash'])) {
            self::recordAttempt('agent', $email, true);
            session_regenerate_id(true);
            $_SESSION['auth_role'] = 'agent';
            $_SESSION['auth_id']   = (int)$agent['id'];
            $_SESSION['auth_name'] = $agent['name'];
            self::loadTheme($pdo, 'agents', (int)$agent['id']);

            $pdo->prepare("UPDATE agents SET last_login_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$agent['id']]);
            self::logAudit('agent', (int)$agent['id'], 'agent_login');
            return ['ok' => true, 'redirect' => app_url('/agent/dashboard')];
        }

        self::recordAttempt('agent', $email, false);
        return ['ok' => false, 'message' => 'Invalid email or password.'];
    }

    public static function loginAdmin(): array
    {
        if (!Security::verifyCsrf($_POST['_csrf'] ?? '')) {
            return ['ok' => false, 'message' => 'Invalid security token.'];
        }

        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';

        if ($err = self::checkRateLimit('admin', $email)) {
            return ['ok' => false, 'message' => $err];
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, name, password_hash, status FROM admins WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $admin = $stmt->fetch();

        if ($admin && $admin['status'] === 'active' && password_verify($password, $admin['password_hash'])) {
            self::recordAttempt('admin', $email, true);
            session_regenerate_id(true);
            $_SESSION['auth_role'] = 'admin';
            $_SESSION['auth_id']   = (int)$admin['id'];
            $_SESSION['auth_name'] = $admin['name'];
            self::loadTheme($pdo, 'admins', (int)$admin['id']);

            $pdo->prepare("UPDATE admins SET last_login_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([$admin['id']]);
            self::logAudit('admin', (int)$admin['id'], 'admin_login');
            return ['ok' => true, 'redirect' => app_url('/' . ADMIN_SECRET_PATH . '/dashboard')];
        }

        self::recordAttempt('admin', $email, false);
        return ['ok' => false, 'message' => 'Invalid admin credentials.'];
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
        $role = $_SESSION['auth_role'] ?? 'user';
        session_unset();
        session_destroy();
        $target = ($role === 'admin') ? app_url('/' . ADMIN_SECRET_PATH) : (($role === 'agent') ? app_url('/agent/login') : app_url('/login'));
        header("Location: {$target}");
        exit;
    }

    public static function requireRole(string $role): void
    {
        if (($_SESSION['auth_role'] ?? '') !== $role || empty($_SESSION['auth_id'])) {
            $target = ($role === 'admin') ? app_url('/' . ADMIN_SECRET_PATH) : (($role === 'agent') ? app_url('/agent/login') : app_url('/login'));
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
