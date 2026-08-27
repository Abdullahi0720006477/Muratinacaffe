<?php
/**
 * Authentication & role-based access control.
 */
require_once __DIR__ . '/functions.php';

/* ---------- Session timeout enforcement ---------- */
function enforce_timeout(): void
{
    if (isset($_SESSION['user'])) {
        $mins  = (int) (settings()['session_timeout'] ?? 0);
        $limit = $mins > 0 ? $mins * 60 : SESSION_TIMEOUT;
        $last  = $_SESSION['last_activity'] ?? time();
        if (time() - $last > $limit) {
            logout_user();
            redirect('index.php?timeout=1');
        }
        $_SESSION['last_activity'] = time();
    }
}

/* ---------- Current user ---------- */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return isset($_SESSION['user']);
}

function user_role(): string
{
    return $_SESSION['user']['role'] ?? '';
}

/* ---------- Guards ---------- */
function require_login(): void
{
    enforce_timeout();
    if (!is_logged_in()) {
        redirect('index.php');
    }
}

/**
 * Permission map per role. Manager has everything.
 */
function can(string $permission): bool
{
    $role = user_role();
    $matrix = [
        // Manager (Admin / System Manager) keeps full access, including order
        // deletion, expenses and the deleted-records audit.
        'manager'   => ['*'],
        // Supervisor role is not part of the current users ENUM, but the mapping
        // is defined here so the feature works immediately if the role is added.
        // Supervisors may review orders, delete them (password-protected),
        // record expenses and review the deleted-records audit.
        'supervisor' => ['dashboard', 'pos', 'tables', 'sales_own', 'customers', 'receipt',
                          'customer_accounts', 'account_charge', 'account_payment',
                          'orders', 'order_delete', 'expenses', 'deleted_records'],
        // Cashiers can view the orders list (scoped to their own sales) but are
        // deliberately NOT granted 'order_delete' — deletion stays with managers
        // and supervisors.
        'cashier'   => ['dashboard', 'pos', 'tables', 'sales_own', 'customers', 'receipt',
                        'customer_accounts', 'account_charge', 'account_payment', 'orders'],
        'waiter'    => ['dashboard', 'pos', 'tables', 'sales_own', 'customers', 'receipt',
                        'account_charge'],
        'inventory' => ['inventory', 'products', 'categories', 'tables', 'suppliers', 'stock', 'customers'],
    ];
    $perms = $matrix[$role] ?? [];
    return in_array('*', $perms, true) || in_array($permission, $perms, true);
}

function require_permission(string $permission): void
{
    require_login();
    if (!can($permission)) {
        http_response_code(403);
        die('<h2 style="font-family:sans-serif;padding:2rem">403 — You do not have permission to access this page.</h2>');
    }
}

/** Basic database-backed throttling for public authentication actions. */
function login_throttled(string $username, int $maxAttempts = 5, int $minutes = 15): bool
{
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM login_history
         WHERE success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)
           AND (username = ? OR ip_address = ?)'
    );
    $stmt->execute([$minutes, mb_substr($username, 0, 60), $_SERVER['REMOTE_ADDR'] ?? '']);
    return (int) $stmt->fetchColumn() >= $maxAttempts;
}

function record_login_attempt(?int $userId, string $username, bool $success): void
{
    db()->prepare(
        'INSERT INTO login_history (user_id, username, ip_address, user_agent, success) VALUES (?,?,?,?,?)'
    )->execute([
        $userId,
        mb_substr($username, 0, 60),
        $_SERVER['REMOTE_ADDR'] ?? null,
        mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
        $success ? 1 : 0,
    ]);
}

/* ---------- Login / logout ---------- */
function attempt_login(string $username, string $password): bool
{
    if (login_throttled($username)) {
        return false;
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    $ok = $user && (int) $user['is_active'] === 1
        && password_verify($password, $user['password_hash']);

    // record attempt
    record_login_attempt(isset($user['id']) ? (int) $user['id'] : null, $username, $ok);

    if (!$ok) {
        return false;
    }

    establish_session($user);
    return true;
}

/**
 * Waiter / staff quick login by passcode (PIN).
 * Passcodes are stored hashed, so we verify against each active account
 * that has one set. PINs are kept unique at registration time so the match
 * is unambiguous — each waiter is identified by their own passcode.
 */
/** Find the active user whose passcode (PIN) matches, or null. */
function user_by_passcode(string $passcode): ?array
{
    $passcode = trim($passcode);
    if ($passcode === '') {
        return null;
    }
    $rows = db()->query('SELECT * FROM users WHERE passcode IS NOT NULL AND is_active = 1');
    foreach ($rows as $u) {
        if (password_verify($passcode, $u['passcode'])) {
            return $u;
        }
    }
    return null;
}

function attempt_passcode_login(string $passcode): bool
{
    if (login_throttled('passcode')) {
        return false;
    }
    $matched = user_by_passcode($passcode);
    record_login_attempt(isset($matched['id']) ? (int) $matched['id'] : null, 'passcode', (bool) $matched);

    if (!$matched) {
        return false;
    }

    establish_session($matched);
    return true;
}

/**
 * True if the given plain passcode is already in use by another user.
 * Pass $excludeId to skip a user when editing.
 */
function passcode_in_use(string $passcode, ?int $excludeId = null): bool
{
    $rows = db()->query('SELECT id, passcode FROM users WHERE passcode IS NOT NULL');
    foreach ($rows as $u) {
        if ((int) $u['id'] === $excludeId) {
            continue;
        }
        if (password_verify($passcode, $u['passcode'])) {
            return true;
        }
    }
    return false;
}

/** Populate the session for an authenticated user row. */
function establish_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'        => (int) $user['id'],
        'full_name' => $user['full_name'],
        'username'  => $user['username'],
        'role'      => $user['role'],
    ];
    $_SESSION['last_activity'] = time();

    db()->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute([$user['id']]);
    audit('login', 'Logged in as ' . $user['role']);
}

function logout_user(): void
{
    audit('logout', 'User logged out');
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
