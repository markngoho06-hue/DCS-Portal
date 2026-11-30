<?php
/**
 * Shared layout header for student and admin pages (pages live one
 * folder deep: /student/* and /admin/*, so assets are at ../assets).
 *
 * Expects before include:
 *   $pageTitle  string  page heading
 *   $activeNav  string  key of the active sidebar link
 */
$pageTitle = $pageTitle ?? APP_NAME;
$activeNav = $activeNav ?? '';
$role      = current_role();

$nav = $role === 'admin'
    ? [
        'dashboard'  => ['dashboard.php',  'fa-gauge-high',        'Dashboard'],
        'students'   => ['students.php',   'fa-user-graduate',     'Students'],
        'subjects'   => ['subjects.php',   'fa-book',              'Subjects / Prospectus'],
        'schedules'  => ['schedules.php',  'fa-calendar-days',     'Class Schedules'],
        'enrollment' => ['enrollment.php', 'fa-clipboard-list',    'Enrollment'],
        'grades'     => ['grades.php',     'fa-pen-to-square',     'Grade Encoding'],
        'settings'   => ['settings.php',   'fa-gear',              'Settings'],
        'password'   => ['change_password.php', 'fa-key',          'Change Password'],
      ]
    : [
        'dashboard'  => ['dashboard.php',  'fa-house',             'Dashboard'],
        'history'    => ['history.php',    'fa-clock-rotate-left', 'Grade History'],
        'password'   => ['change_password.php', 'fa-key',           'Change Password'],
      ];
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/png" href="../assets/img/logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <?php if (in_array($role, ['student', 'admin'], true)): ?>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400..700&display=swap" rel="stylesheet">
    <?php endif; ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" referrerpolicy="no-referrer">
    <link rel="stylesheet" href="../assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <script>document.documentElement.classList.add('js');</script>
</head>
<body class="app-body role-<?= e($role) ?> theme-nemsu">

<!-- First-load page loader -->
<div class="page-loader" id="pageLoader" aria-hidden="true">
    <img src="../assets/img/logo.png" alt="">
</div>

<div class="app-bg" aria-hidden="true"></div>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <img src="../assets/img/logo.png" alt="NEMSU logo">
        <div>
            <strong>DCS Grade Portal</strong>
            <small>NEMSU – Cantilan</small>
        </div>
    </div>
    <nav class="sidebar-nav">
        <?php foreach ($nav as $key => [$href, $icon, $label]): ?>
            <a href="<?= e($href) ?>" class="<?= $key === $activeNav ? 'active' : '' ?>">
                <i class="fa-solid <?= e($icon) ?>"></i><span><?= e($label) ?></span>
            </a>
        <?php endforeach; ?>
        <a href="../logout.php<?= $role === 'admin' ? '?as=admin' : '' ?>" class="logout-link"><i class="fa-solid fa-right-from-bracket"></i><span>Logout</span></a>
    </nav>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<div class="main">
    <header class="topbar">
        <button class="icon-btn" id="sidebarToggle" aria-label="Toggle menu"><i class="fa-solid fa-bars"></i></button>
        <img class="topbar-logo" src="../assets/img/logo.png" alt="">
        <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
        <div class="topbar-user">
            <i class="fa-solid <?= $role === 'admin' ? 'fa-user-shield' : 'fa-user' ?>"></i>
            <span><?= e($_SESSION['user_name'] ?? '') ?></span>
        </div>
    </header>
    <main class="content page-transition">
<?php
/* Admin pages (all except the dashboard, which has its own band):
   the same animated navy band with the page title and what the page is for. */
if ($role === 'admin' && $activeNav !== 'dashboard'):
    $__leads = [
        'students'   => 'Register, search and edit students, or reset a password to the last name.',
        'subjects'   => 'The prospectus of BSIT, BSCpE and BSCS by year level and semester.',
        'schedules'  => 'Days, time and room of each subject per section. Missing ones are filled in automatically.',
        'enrollment' => 'Enroll a student in a term and load their subjects from the prospectus.',
        'grades'     => 'Search a student by ID number, or open the gradebook of a whole class.',
        'settings'   => 'The active school year and semester, and the registrar on the printed report.',
        'password'   => 'Change the password of this admin account.',
    ];
    $__term = active_term();
?>
    <section class="sx-band ax-band ax-anim ax-page-band">
        <img class="sx-seal" src="../assets/img/logo.png" alt="">
        <span class="ax-band-sweep" aria-hidden="true"></span>
        <span class="ax-motes" aria-hidden="true"><?php for ($m = 0; $m < 10; $m++): ?><i style="--x:<?= mt_rand(4, 96) ?>%;--d:<?= mt_rand(7, 14) ?>s;--delay:-<?= mt_rand(0, 12) ?>s;--s:<?= mt_rand(2, 5) ?>px"></i><?php endfor; ?></span>
        <div class="ax-page-band-row">
            <div class="sx-hello">
                <h2 aria-label="<?= e($pageTitle) ?>"><?php foreach (preg_split('/\s+/', $pageTitle) as $wi => $word): ?><span class="ax-w" style="--w:<?= $wi ?>"><?= e($word) ?></span> <?php endforeach; ?></h2>
                <p class="ax-lead"><?= e($__leads[$activeNav] ?? '') ?></p>
            </div>
            <span class="ax-term-chip"><i class="fa-solid fa-calendar-check"></i> SY <?= e($__term['school_year']) ?>, <?= e(semester_label($__term['semester'])) ?></span>
        </div>
    </section>
<?php endif; ?>