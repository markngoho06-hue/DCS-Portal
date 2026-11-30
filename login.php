<?php
/**
 * Admin (Registrar) login – username + password (hashed).
 * Same 5-attempt / 5-minute lockout as the student login.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/login_hero.php';

if (current_role() === 'admin') {
    redirect('dashboard.php');
}

$error    = '';
$lockLeft = 0;   // seconds left in a lockout (shown as a live countdown)
$username = '';

if (is_post()) {
    verify_csrf();
    $username = post('username');
    $password = $_POST['password'] ?? '';
    $password = is_string($password) ? $password : '';

    $locked = lockout_remaining('admin', $username);
    if ($locked > 0) {
        $error = 'Too many failed attempts. Please try again in ' . ceil($locked / 60) . ' minute(s).';
        $lockLeft = $locked;
    } else {
        $stmt = db()->prepare('SELECT id, full_name, password_hash, must_change_password FROM admins WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        $hash = $admin['password_hash'] ?? '$2y$10$e.fqTqP9B3Z57YWDXf6wOe0p3kFOGpDUjsoKYGqyY8aXq0u6o00RS';
        if ($admin && $password !== '' && password_verify($password, $hash)) {
            clear_login_attempts('admin', $username);
            login_user('admin', (int)$admin['id'], $admin['full_name']);
            $_SESSION['must_change_password'] = (int)$admin['must_change_password'] === 1;
            db()->prepare('UPDATE admins SET last_login_at = NOW() WHERE id = ?')->execute([$admin['id']]);
            redirect($_SESSION['must_change_password'] ? 'change_password.php' : 'dashboard.php');
        }
        record_failed_login('admin', $username);
        $error = 'Invalid Username or Password.';
        if (($lockLeft = lockout_remaining('admin', $username)) > 0) {
            $error = 'Too many failed attempts. Login is locked for 5 minutes.';
        }
    }
}
$flashes = get_flashes();
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login · <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/png" href="../assets/img/logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" referrerpolicy="no-referrer">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body class="login-body nl-body">
<div class="page-loader" id="pageLoader" aria-hidden="true"><img src="../assets/img/logo.png" alt=""></div>
<?php render_login_page([
    'base'    => '../',
    'variant' => 'admin',
    'action'  => 'login.php',
    'error'   => $error,
    'flashes' => $flashes,
    'value'   => $username,
    'lock'    => $lockLeft,
]); ?>
<script src="../assets/js/app.js?v=<?= @filemtime(__DIR__ . '/../assets/js/app.js') ?>"></script>
</body>
</html>