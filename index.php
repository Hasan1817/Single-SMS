<?php
declare(strict_types=1);

require_once __DIR__ . '/config/app.php';
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/app/Helpers/Security.php';
require_once __DIR__ . '/app/Helpers/PaymentFields.php';
require_once __DIR__ . '/app/Services/ProviderApiService.php';
require_once __DIR__ . '/app/Services/NumberAllocationService.php';
require_once __DIR__ . '/app/Services/SmsBillingService.php';
require_once __DIR__ . '/app/Services/SmsSyncService.php';
require_once __DIR__ . '/app/Services/InvoicePdfService.php';
require_once __DIR__ . '/app/Controllers/AuthController.php';
require_once __DIR__ . '/app/Controllers/SetupController.php';

// ===== FIRST-RUN SETUP =====
// The SQLite database creates itself (storage/database.sqlite, tables
// included) — there is no database setup. This page only creates the
// first Super Admin and writes .env, and locks automatically once both
// exist.
if (!SetupController::isInstalled()) {
    $setupResult = null;
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $setupResult = SetupController::run();
    }
    require __DIR__ . '/views/setup.php';
    exit;
}

header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$route = trim($_GET['route'] ?? '', '/');
$adminBase = ADMIN_SECRET_PATH;
$adminSegment = basename(str_replace('\\', '/', $adminBase));
$adminFileDir = __DIR__ . '/admin/' . $adminSegment . '/file/';

// ===== PROVIDER WEBHOOK (no session; shared secret from env) =====
if ($route === 'webhook/provider') {
    header('Content-Type: application/json');
    $secret = function_exists('sms_env') ? sms_env('WEBHOOK_SECRET', '') : '';
    $given = $_SERVER['HTTP_X_WEBHOOK_SECRET'] ?? '';
    if ($secret === '' || !hash_equals((string)$secret, (string)$given)) {
        http_response_code(403);
        echo json_encode(['ok' => false]);
        exit;
    }
    $payload = json_decode((string)file_get_contents('php://input'), true) ?: $_POST;
    $ok = SmsSyncService::ingestMessage(
        (int)($payload['provider_id'] ?? 0),
        (string)($payload['number'] ?? $payload['phone_number'] ?? ''),
        (string)($payload['sender'] ?? $payload['from'] ?? 'SMS'),
        (string)($payload['message'] ?? $payload['body'] ?? ''),
        gmdate('Y-m-d H:i:s', strtotime((string)($payload['received_at'] ?? '')) ?: time()),
        isset($payload['id']) ? (string)$payload['id'] : null
    );
    echo json_encode(['ok' => $ok]);
    exit;
}

// ===== AUTH ROUTES — ONE login for Admin, Agent and User =====
if ($route === '' || $route === 'login') {
    // Already signed in? Go straight to the right dashboard.
    if (!empty($_SESSION['auth_id']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        $role = $_SESSION['auth_role'] ?? '';
        $target = $role === 'admin' ? app_url('/' . $adminBase . '/dashboard')
            : ($role === 'agent' ? app_url('/agent/dashboard') : app_url('/dashboard'));
        header('Location: ' . $target);
        exit;
    }
    $error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $res = AuthController::login();
        if ($res['ok']) { header('Location: ' . $res['redirect']); exit; }
        $error = $res['message'];
    }
    require __DIR__ . '/views/auth/login.php';
    exit;
}

// Old separate login addresses now go to the one login page.
if ($route === 'agent/login' || $route === $adminBase || $route === $adminBase . '/login') {
    if (($_SESSION['auth_role'] ?? '') === 'admin' && !empty($_SESSION['auth_id'])) {
        header('Location: ' . app_url('/' . $adminBase . '/dashboard'));
    } else {
        header('Location: ' . app_url('/login'));
    }
    exit;
}

if ($route === $adminBase . '/logout') {
    require $adminFileDir . 'logout.php';
    exit;
}

if ($route === 'logout') {
    AuthController::logout();
}

// ===== SUPER ADMIN ROUTES =====
if (str_starts_with($route, $adminBase . '/')) {
    AuthController::requireRole('admin');
    $sub = substr($route, strlen($adminBase) + 1);
    $map = [
        'dashboard'       => 'dashboard.php',
        'agents'          => 'agents.php',
        'cli-ranges'      => 'cli_ranges.php',
        'agent-withdrawals' => 'agent_withdrawals.php',
        'providers'       => 'smpp.php',
        'operators'       => 'operators.php',
        'numbers'         => 'numbers.php',
        'sms-monitor'     => 'sms_monitor.php',
        'danger'          => 'danger.php',
        'smpp'            => 'smpp.php',
        'reports'         => 'reports.php',
        'payments-config' => 'payments_config.php',
        'settings'        => 'settings.php',
    ];
    if (isset($map[$sub])) {
        require $adminFileDir . $map[$sub];
        exit;
    }
    http_response_code(404); exit('404 - Not Found');
}

// ===== AGENT ROUTES =====
if (str_starts_with($route, 'agent/')) {
    AuthController::requireRole('agent');
    $sub = substr($route, 6);
    if ($sub === 'dashboard') { require __DIR__ . '/views/agent/dashboard.php'; exit; }
    if ($sub === 'users')     { require __DIR__ . '/views/agent/users.php'; exit; }
    if ($sub === 'payments')  { require __DIR__ . '/views/agent/payments.php'; exit; }
    if ($sub === 'cli-ranges') { header('Location: ' . app_url('/agent/dashboard')); exit; }
    if ($sub === 'withdrawals') { require __DIR__ . '/views/agent/withdrawals.php'; exit; }
    if ($sub === 'profile')   { require __DIR__ . '/views/agent/profile.php'; exit; }
    if ($sub === 'security')  { require __DIR__ . '/views/agent/security.php'; exit; }
    if ($sub === 'terminal')  { require __DIR__ . '/views/user/terminal.php'; exit; }
    http_response_code(404); exit('404 - Not Found');
}

// ===== THEME PREFERENCE (any logged-in role: user / agent / admin) =====
// Saves the dashboard background choice ('light' = white default, 'dark' =
// original navy) to the account so it follows the user across devices.
if ($route === 'api/theme' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Content-Type: application/json');
    $role = $_SESSION['auth_role'] ?? '';
    $uid  = (int)($_SESSION['auth_id'] ?? 0);
    if (!in_array($role, ['user', 'agent', 'admin'], true) || $uid <= 0) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'message' => 'Not logged in']);
        exit;
    }
    if (!Security::verifyCsrf($_POST['_csrf'] ?? '')) {
        echo json_encode(['ok' => false, 'message' => 'Invalid security token']);
        exit;
    }
    $theme = (($_POST['theme'] ?? '') === 'dark') ? 'dark' : 'light';
    $_SESSION['theme'] = $theme;
    try {
        $table = ['user' => 'users', 'agent' => 'agents', 'admin' => 'admins'][$role];
        Database::getConnection()
            ->prepare("UPDATE {$table} SET theme_preference = ? WHERE id = ?")
            ->execute([$theme, $uid]);
    } catch (Throwable $e) {
        // Older database without the column: session + cookie still apply.
    }
    echo json_encode(['ok' => true, 'theme' => $theme]);
    exit;
}

// ===== LIVE TERMINAL (any logged-in role: user / agent / admin) =====
// The latest 10 SMS received into user accounts across the whole panel,
// same feed in every account. Number and OTP are masked server-side:
// only the last two digits are hidden behind **, so the full number/OTP
// never reaches another account. Danger SMS never appear here.
if ($route === 'api/live-terminal') {
    header('Content-Type: application/json');
    session_write_close();
    $role = $_SESSION['auth_role'] ?? '';
    $uid  = (int)($_SESSION['auth_id'] ?? 0);
    if (!in_array($role, ['user', 'agent', 'admin'], true) || $uid <= 0) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'message' => 'Not logged in']);
        exit;
    }
    $maskLast2 = static function (?string $value): string {
        $value = (string)$value;
        $len = strlen($value);
        if ($len === 0) return '------';
        if ($len <= 2) return str_repeat('*', $len);
        return substr($value, 0, $len - 2) . '**';
    };
    try {
        $rows = Database::getConnection()->query("
            SELECT s.id, s.phone_number, s.extracted_otp, s.sender_id, s.received_at,
                   c.name AS country_name, r.name AS range_name, o.name AS operator_name
            FROM sms_messages s
            LEFT JOIN countries c ON c.id = s.country_id
            LEFT JOIN operators o ON o.id = s.operator_id
            LEFT JOIN numbers n ON n.id = s.number_id
            LEFT JOIN cli_ranges r ON r.id = n.cli_range_id
            WHERE s.attribution_status = 'matched'
              AND s.received_at > datetime('now', '-24 hours')
            ORDER BY s.id DESC
            LIMIT 10
        ")->fetchAll();
    } catch (Throwable $e) {
        $rows = [];
    }
    $items = [];
    foreach ($rows as $r) {
        $items[] = [
            'id'          => (int)$r['id'],
            'platform'    => $r['sender_id'] ?: 'SMS',
            'number'      => $maskLast2($r['phone_number']),
            'otp'         => $maskLast2($r['extracted_otp']),
            'country'     => $r['country_name'] ?: '',
            'range'       => $r['range_name'] ?: ($r['operator_name'] ?: ''),
            'received_at' => $r['received_at'],
        ];
    }
    echo json_encode(['ok' => true, 'items' => $items]);
    exit;
}

// ===== USER SSE STREAM =====
if ($route === 'api/stream') {
    AuthController::requireRole('user');
    $streamUid = (int)($_SESSION['auth_id'] ?? 0);
    session_write_close(); // never block other requests while streaming
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    header('X-Accel-Buffering: no');
    $pdo = Database::getConnection();
    $uid = $streamUid;
    $lastId = (int)($_GET['last_id'] ?? 0);
    $deadline = time() + 25;
    echo ": connected\n\n";
    if (ob_get_level()) { ob_flush(); }
    flush();
    while (time() < $deadline && !connection_aborted()) {
        $st = $pdo->prepare("SELECT id, extracted_otp, sender_id, received_at, allocation_id FROM sms_messages WHERE user_id = ? AND id > ? ORDER BY id ASC LIMIT 20");
        $st->execute([$uid, $lastId]);
        $rows = $st->fetchAll();
        foreach ($rows as $r) {
            $lastId = (int)$r['id'];
            echo 'event: sms' . "\n" . 'data: ' . json_encode($r) . "\n\n";
        }
        if ($rows) {
            if (ob_get_level()) { ob_flush(); }
            flush();
        }
        sleep(3);
    }
    exit;
}

// ===== USER AJAX API ROUTES =====
if (str_starts_with($route, 'api/')) {
    AuthController::requireRole('user');
    header('Content-Type: application/json');
    $pdo = Database::getConnection();
    $uid = (int)$_SESSION['auth_id'];
    $aid = (int)$_SESSION['agent_id'];
    session_write_close(); // fast parallel requests, no session-lock queue

    if ($route === 'api/operators') {
        $cid = (int)($_GET['country_id'] ?? 0);
        $st = $pdo->prepare("SELECT id, name FROM operators WHERE country_id = ? AND status = 'active' ORDER BY name ASC");
        $st->execute([$cid]);
        echo json_encode(['operators' => $st->fetchAll()]);
        exit;
    }

    if ($route === 'api/ranges') {
        $cid = (int)($_GET['country_id'] ?? 0);
        try {
            $st = $pdo->prepare("
                SELECT r.id, r.name, r.prefix,
                  (SELECT COUNT(*) FROM numbers n
                   WHERE n.country_id = r.country_id
                     AND ((n.status = 'available' AND n.last_used_at IS NULL)
                          OR (n.status IN ('available','used','allocated') AND n.last_used_at <= datetime('now', '-6 hours')))
                     AND (n.cli_range_id = r.id OR (n.cli_range_id IS NULL AND REPLACE(REPLACE(n.phone_number, '+', ''), ' ', '') LIKE r.prefix || '%'))) AS available_count
                FROM cli_ranges r
                WHERE r.country_id = ? AND r.status = 'active'
                ORDER BY r.name ASC
            ");
            $st->execute([$cid]);
            echo json_encode(['ranges' => $st->fetchAll()]);
        } catch (Throwable $e) {
            echo json_encode(['ranges' => []]);
        }
        exit;
    }

    if ($route === 'api/get-number' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!Security::verifyCsrf($_POST['_csrf'] ?? '')) {
            echo json_encode(['ok' => false, 'message' => 'Invalid CSRF token']); exit;
        }
        $rangeId = (int)($_POST['range_id'] ?? 0);
        if ($rangeId > 0) {
            $res = NumberAllocationService::allocateNumberByRange(
                $uid, $aid, $rangeId, (string)($_POST['format'] ?? 'national')
            );
        } else {
            $res = NumberAllocationService::allocateNumber(
                $uid, $aid, (int)($_POST['country_id'] ?? 0), (int)($_POST['operator_id'] ?? 0), (string)($_POST['format'] ?? 'national')
            );
        }
        echo json_encode($res);
        exit;
    }

    if ($route === 'api/my-numbers') {
        NumberAllocationService::releaseExpiredAllocations();
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = 20;
        $offset = ($page - 1) * $perPage;
        $total = 0;
        try {
            $cnt = $pdo->prepare("SELECT COUNT(*) FROM number_allocations WHERE user_id = ? AND allocated_at > datetime('now', '-24 hours')");
            $cnt->execute([$uid]);
            $total = (int)$cnt->fetchColumn();
        } catch (Throwable $e) {}
        try {
            $st = $pdo->prepare("
                SELECT a.id AS alloc_id, a.number_format, a.expires_at, a.allocated_at, a.status AS alloc_status,
                       n.provider_id, n.phone_number, n.local_number, c.name AS country_name, o.name AS operator_name,
                       r.name AS range_name,
                       (SELECT extracted_otp FROM sms_messages s WHERE s.allocation_id = a.id ORDER BY s.received_at DESC LIMIT 1) AS latest_otp,
                       (SELECT sender_id FROM sms_messages s WHERE s.allocation_id = a.id ORDER BY s.received_at DESC LIMIT 1) AS sender_id,
                       (SELECT received_at FROM sms_messages s WHERE s.allocation_id = a.id ORDER BY s.received_at DESC LIMIT 1) AS last_time
                FROM number_allocations a
                JOIN numbers n ON n.id = a.number_id
                JOIN countries c ON c.id = n.country_id
                JOIN operators o ON o.id = n.operator_id
                LEFT JOIN cli_ranges r ON r.id = n.cli_range_id
                WHERE a.user_id = ? AND a.allocated_at > datetime('now', '-24 hours')
                ORDER BY a.id DESC
                LIMIT {$perPage} OFFSET {$offset}
            ");
            $st->execute([$uid]);
            $rows = $st->fetchAll();
        } catch (Throwable $e) {
            $st = $pdo->prepare("
                SELECT a.id AS alloc_id, a.number_format, a.expires_at, a.allocated_at, a.status AS alloc_status,
                       n.provider_id, n.phone_number, n.local_number, c.name AS country_name, o.name AS operator_name,
                       NULL AS range_name,
                       (SELECT extracted_otp FROM sms_messages s WHERE s.allocation_id = a.id ORDER BY s.received_at DESC LIMIT 1) AS latest_otp,
                       (SELECT sender_id FROM sms_messages s WHERE s.allocation_id = a.id ORDER BY s.received_at DESC LIMIT 1) AS sender_id,
                       (SELECT received_at FROM sms_messages s WHERE s.allocation_id = a.id ORDER BY s.received_at DESC LIMIT 1) AS last_time
                FROM number_allocations a
                JOIN numbers n ON n.id = a.number_id
                JOIN countries c ON c.id = n.country_id
                JOIN operators o ON o.id = n.operator_id
                WHERE a.user_id = ? AND a.allocated_at > datetime('now', '-24 hours')
                ORDER BY a.id DESC
                LIMIT {$perPage} OFFSET {$offset}
            ");
            $st->execute([$uid]);
            $rows = $st->fetchAll();
        }

        $out = [];
        foreach ($rows as $r) {
            $remSec = strtotime($r['expires_at']) - time();
            $label = $r['alloc_status'] === 'active' && $remSec > 0
                ? sprintf('Expires in %dh %dm', floor($remSec / 3600), floor(($remSec % 3600) / 60))
                : ucfirst($r['alloc_status']);
            $out[] = [
                'display_number'    => $r['number_format'] === 'remove_plus' ? $r['local_number'] : $r['phone_number'],
                'country_name'      => $r['country_name'],
                'operator_name'     => $r['operator_name'],
                'range_name'        => $r['range_name'] ?? null,
                'latest_otp'        => $r['latest_otp'],
                'sender_id'         => $r['sender_id'],
                'last_time'         => $r['last_time'],
                'allocated_at'      => $r['allocated_at'],
                'reservation_label' => $label,
            ];
        }
        echo json_encode([
            'numbers' => $out,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ]);
        exit;
    }
    http_response_code(404); echo json_encode(['error' => 'Not found']); exit;
}

// ===== USER PAGE ROUTES =====
AuthController::requireRole('user');
switch ($route) {
    case 'dashboard':    require __DIR__ . '/views/user/dashboard.php'; break;
    case 'terminal':     require __DIR__ . '/views/user/terminal.php'; break;
    case 'profile':      require __DIR__ . '/views/user/profile.php'; break;
    case 'bank':         require __DIR__ . '/views/user/bank.php'; break;
    case 'transactions': require __DIR__ . '/views/user/transactions.php'; break;
    case 'invoice':      require __DIR__ . '/views/user/invoice.php'; break;
    case 'notifications': header('Location: ' . app_url('/dashboard')); break;
    default:             http_response_code(404); echo '404 - Page Not Found'; break;
}