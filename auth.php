<?php
/**
 * Session bootstrap, idle timeout, login throttling and role guards.
 * Every page includes this file first.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/functions.php';

/** 'admin' or 'student' – which session this request belongs to. */
function auth_area(): string
{
    static $area = null;
    if ($area === null) {
        $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $inAdmin = basename(dirname($script)) === 'admin';
        $area = ($inAdmin || (($_GET['as'] ?? '') === 'admin')) ? 'admin' : 'student';
    }
    return $area;
}

/** "?as=admin" / "&as=admin" suffix for shared pages opened from the admin side. */
function as_param(string $glue = '&'): string
{
    return auth_area() === 'admin' ? $glue . 'as=admin' : '';
}

/* ------------------------------------------------------------------
 * Secure session start
 * ------------------------------------------------------------------ */
if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
          || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    // Admin and student areas use SEPARATE sessions, so signing in or out on
    // one side never affects the other (even in the same browser).
    // Area = admin for scripts in /admin/, or shared scripts called with ?as=admin
    // (print.php / pdf.php / logout.php / keepalive.php opened from the admin side).
    session_name(auth_area() === 'admin' ? 'DCSGP_ADMIN' : 'DCSGP_STUDENT');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

// Basic security headers
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

/* ------------------------------------------------------------------
 * Idle timeout (30 minutes by default)
 * ------------------------------------------------------------------ */
$__timeout = (defined('SESSION_TIMEOUT_MINUTES') ? SESSION_TIMEOUT_MINUTES : 30) * 60;
if (!empty($_SESSION['role'])) {
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $__timeout) {
        $wasRole = $_SESSION['role'];
        $_SESSION = [];
        session_regenerate_id(true);
        flash('warning', 'You were logged out after 30 minutes of inactivity.');
        $_SESSION['timed_out_role'] = $wasRole;
    } else {
        $_SESSION['last_activity'] = time();
    }
}

/* ------------------------------------------------------------------
 * Login helpers
 * ------------------------------------------------------------------ */

/** Start an authenticated session (regenerates the session ID). */
function login_user(string $role, int $id, string $name): void
{
    session_regenerate_id(true);
    $_SESSION['role']          = $role;   // 'student' | 'admin'
    $_SESSION['user_id']       = $id;
    $_SESSION['user_name']     = $name;
    $_SESSION['last_activity'] = time();
    unset($_SESSION['login_fail'][$role]);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/** Destroy the session completely. */
function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function client_ip(): string
{
    return substr($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 0, 45);
}

/**
 * Seconds left in a lockout, or 0 if login is allowed.
 * Checked in BOTH the session (same browser) and the DB
 * (same account or same IP), so clearing cookies does not help.
 */
function lockout_remaining(string $userType, string $identifier): int
{
    $now = time();

    // Session-based
    $s = $_SESSION['login_fail'][$userType] ?? null;
    $sessionLeft = 0;
    if ($s && ($s['count'] ?? 0) >= MAX_LOGIN_ATTEMPTS) {
        $sessionLeft = max(0, ($s['last'] + LOCKOUT_SECONDS) - $now);
        if ($sessionLeft === 0) {
            unset($_SESSION['login_fail'][$userType]); // lock expired → reset
        }
    }

    // DB-based (attempts within the last lockout window + margin)
    $stmt = db()->prepare(
        'SELECT COUNT(*) AS c, MAX(attempted_at) AS last
         FROM login_attempts
         WHERE user_type = ? AND (identifier = ? OR ip_address = ?) AND attempted_at > ?'
    );
    $stmt->execute([$userType, $identifier, client_ip(), $now - (LOCKOUT_SECONDS * 3)]);
    $row = $stmt->fetch();
    $dbLeft = 0;
    if ($row && (int)$row['c'] >= MAX_LOGIN_ATTEMPTS) {
        $dbLeft = max(0, ((int)$row['last'] + LOCKOUT_SECONDS) - $now);
        if ($dbLeft === 0) {
            clear_login_attempts($userType, $identifier); // lock expired → reset
        }
    }

    return max($sessionLeft, $dbLeft);
}

/** Record one failed login attempt. */
function record_failed_login(string $userType, string $identifier): void
{
    $stmt = db()->prepare(
        'INSERT INTO login_attempts (user_type, identifier, ip_address, attempted_at) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$userType, substr($identifier, 0, 50), client_ip(), time()]);

    $s = $_SESSION['login_fail'][$userType] ?? ['count' => 0, 'last' => 0];
    $s['count']++;
    $s['last'] = time();
    $_SESSION['login_fail'][$userType] = $s;

    // Housekeeping: drop attempts older than 1 day (no cron on InfinityFree)
    db()->prepare('DELETE FROM login_attempts WHERE attempted_at < ?')->execute([time() - 86400]);
}

function clear_login_attempts(string $userType, string $identifier): void
{
    $stmt = db()->prepare('DELETE FROM login_attempts WHERE user_type = ? AND (identifier = ? OR ip_address = ?)');
    $stmt->execute([$userType, $identifier, client_ip()]);
}

/* ------------------------------------------------------------------
 * Role guards
 * ------------------------------------------------------------------ */

function current_role(): ?string
{
    return $_SESSION['role'] ?? null;
}

/** Student pages: only logged-in students. Returns the student's DB id. */
function require_student(): int
{
    if (current_role() !== 'student' || empty($_SESSION['user_id'])) {
        if (current_role() === 'admin') {
            redirect('../admin/dashboard.php');
        }
        redirect('../index.php');
    }
    return (int)$_SESSION['user_id'];
}

/** Admin pages: only logged-in admins; enforces first-login password change. */
function require_admin(bool $allowPasswordChangePage = false): int
{
    if (current_role() !== 'admin' || empty($_SESSION['user_id'])) {
        redirect('login.php');
    }
    if (!$allowPasswordChangePage && !empty($_SESSION['must_change_password'])) {
        flash('warning', 'Please change the default password before continuing.');
        redirect('change_password.php');
    }
    return (int)$_SESSION['user_id'];
}

/** Session-scoped student id; never trust ids from the URL. */
function current_student_id(): ?int
{
    return current_role() === 'student' ? (int)$_SESSION['user_id'] : null;
}