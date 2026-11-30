<?php
/**
 * Split-screen login (student + registrar):
 *  left  = campus photo hero with headline and feature pills
 *  right = floating white card with the sign-in form
 *
 * render_login_page([
 *   'base' => '' | '../', 'variant' => 'student' | 'admin', 'action' => form action,
 *   'error' => message, 'flashes' => [...], 'value' => ID / username, 'lock' => seconds locked
 * ]);
 */
function render_login_hero(string $base, string $variant = 'student'): void
{
    $isAdmin = $variant === 'admin';
    ?>
    <aside class="lx-hero">
        <div class="lx-hero-bg" style="background-image:url('<?= e($base) ?>assets/img/bg.png')"></div>
        <div class="lx-hero-grid"></div>
        <img class="lx-hero-watermark" src="<?= e($base) ?>assets/img/logo.png" alt="">

        <div class="lx-brand">
            <img src="<?= e($base) ?>assets/img/logo.png" alt="NEMSU seal">
            <div>
                <strong>DCS Grade Portal</strong>
                <span>Department of Computer Studies</span>
            </div>
        </div>

        <div class="lx-hero-copy">
            <span class="lx-pill"><span class="lx-dot"></span> NEMSU · Cantilan Campus</span>
            <?php if ($isAdmin): ?>
                <h2>Registrar<br><span class="lx-grad">Console.</span></h2>
                <p>Encode grades, manage the prospectus, and publish reports in one secure workspace.</p>
            <?php else: ?>
                <h2>Your grades,<br><span class="lx-grad">one login away.</span></h2>
                <p>Check your current semester, review every term you've taken, and print your official Report of Grades anytime.</p>
            <?php endif; ?>

            <ul class="lx-features">
                <?php if ($isAdmin): ?>
                    <li><i class="fa-solid fa-pen-to-square"></i><span>Fast grade encoding</span></li>
                    <li><i class="fa-solid fa-clock-rotate-left"></i><span>Full audit log</span></li>
                    <li><i class="fa-solid fa-shield-halved"></i><span>Role-protected</span></li>
                <?php else: ?>
                    <li><i class="fa-solid fa-chart-line"></i><span>Live GPA</span></li>
                    <li><i class="fa-solid fa-layer-group"></i><span>Grade history</span></li>
                    <li><i class="fa-solid fa-print"></i><span>Printable COR</span></li>
                <?php endif; ?>
            </ul>
        </div>

        <p class="lx-hero-foot">North Eastern Mindanao State University · Cantilan, Surigao del Sur</p>
    </aside>
    <?php
}

/** Student / Registrar switch at the top of the card. */
function render_login_tabs(string $base, string $active): void
{
    ?>
    <nav class="lx-tabs" data-active="<?= e($active) ?>" aria-label="Login type">
        <span class="lx-tab-indicator" aria-hidden="true"></span>
        <a href="<?= e($base) ?>index.php" class="<?= $active === 'student' ? 'is-active' : '' ?>"><i class="fa-solid fa-user-graduate"></i> Student</a>
        <a href="<?= e($base) ?>admin/login.php" class="<?= $active === 'admin' ? 'is-active' : '' ?>"><i class="fa-solid fa-user-shield"></i> Registrar</a>
    </nav>
    <?php
}

function render_login_page(array $o): void
{
    $base    = $o['base'] ?? '';
    $variant = ($o['variant'] ?? 'student') === 'admin' ? 'admin' : 'student';
    $isAdmin = $variant === 'admin';
    $error   = (string)($o['error'] ?? '');
    $flashes = $o['flashes'] ?? [];
    $value   = (string)($o['value'] ?? '');
    $lock    = (int)($o['lock'] ?? 0);
    ?>
<div class="lx-shell">
    <?php render_login_hero($base, $variant); ?>

    <main class="lx-panel">
        <div class="lx-blob lx-blob-a"></div>
        <div class="lx-blob lx-blob-b"></div>

        <!-- Headline above the centered card -->
        <div class="lx-center-head">
            <span class="lx-pill"><span class="lx-dot"></span> NEMSU · Cantilan Campus</span>
            <?php if ($isAdmin): ?>
                <h2>Registrar <span class="lx-grad">Console.</span></h2>
            <?php else: ?>
                <h2>Your grades, <span class="lx-grad">one login away.</span></h2>
            <?php endif; ?>
        </div>

        <section class="login-card lx-card <?= $error ? 'shake' : '' ?>">
            <span class="lx-card-mark" aria-hidden="true" style="background-image:url('<?= e($base) ?>assets/img/logo.png')"></span>
            <span class="lx-card-sweep" aria-hidden="true"></span>
            <span class="lx-sparkles" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i><i></i></span>
            <div class="lx-seal"><img src="<?= e($base) ?>assets/img/logo.png" alt="NEMSU official seal" class="login-logo"></div>

            <?php render_login_tabs($base, $variant); ?>

            <header class="lx-head">
                <?php if ($isAdmin): ?>
                    <h1><span class="lx-hw" style="--w:0">Registrar</span> <span class="lx-hw" style="--w:1">sign</span> <span class="lx-hw" style="--w:2">in<span class="lx-wave">.</span></span></h1>
                    <p>Authorized personnel only.</p>
                <?php else: ?>
                    <h1><span class="lx-hw" style="--w:0">Welcome</span> <span class="lx-hw" style="--w:1">back<span class="lx-wave">.</span></span></h1>
                    <p>Sign in with your school ID to view your grades.</p>
                <?php endif; ?>
            </header>

            <?php if ($error): ?>
                <div class="alert alert-error" role="alert" <?= $lock > 0 ? 'data-lock="' . $lock . '"' : '' ?>>
                    <i class="fa-solid fa-<?= $lock > 0 ? 'hourglass-half' : 'circle-exclamation' ?>"></i>
                    <span><?php if ($lock > 0): ?>Too many failed attempts. Try again in <strong data-lock-left><?= e(sprintf('%d:%02d', intdiv($lock, 60), $lock % 60)) ?></strong>.<?php else: ?><?= e($error) ?><?php endif; ?></span>
                </div>
            <?php endif; ?>
            <?php foreach ($flashes as $f): ?>
                <div class="alert alert-<?= e($f['type']) ?>"><i class="fa-solid fa-circle-info"></i> <span><?= e($f['message']) ?></span></div>
            <?php endforeach; ?>

            <form method="post" action="<?= e($o['action']) ?>" class="login-form" data-loading-form novalidate>
                <?= csrf_field() ?>
                <?php if ($isAdmin): ?>
                    <div class="float-field lx-field">
                        <i class="fa-solid fa-user-shield lx-icon" aria-hidden="true"></i>
                        <input type="text" id="username" name="username" value="<?= e($value) ?>" placeholder=" " required maxlength="50"
                               autocomplete="username" autocapitalize="off" spellcheck="false">
                        <label for="username">Username</label>
                    </div>
                <?php else: ?>
                    <div class="float-field lx-field">
                        <i class="fa-solid fa-id-card lx-icon" aria-hidden="true"></i>
                        <input type="text" id="id_number" name="id_number" value="<?= e($value) ?>"
                               placeholder=" " required maxlength="10" inputmode="numeric" autocomplete="username"
                               pattern="\d{4}-\d{5}" data-id-mask title="Format: YYYY-NNNNN (e.g. 2024-01364)" class="lx-mono">
                        <label for="id_number">ID Number</label>
                        <span class="lx-progress" aria-hidden="true"><span data-id-progress></span></span>
                        <small class="field-hint"><i class="fa-solid fa-circle-info"></i> Format <b>YYYY-NNNNN</b> · e.g. 2024-01364</small>
                        <small class="lx-idhint" data-id-hint hidden><i class="fa-solid fa-circle-info"></i> Enter all 9 digits, like 2024-01364.</small>
                    </div>
                <?php endif; ?>
                <div class="float-field lx-field">
                    <i class="fa-solid fa-lock lx-icon" aria-hidden="true"></i>
                    <input type="password" id="password" name="password" placeholder=" " required maxlength="100" autocomplete="current-password" data-capslock>
                    <label for="password">Password</label>
                    <button type="button" class="pw-toggle" data-toggle-password="password" aria-label="Show password"><i class="fa-solid fa-eye"></i></button>
                    <?php if (!$isAdmin): ?><small class="field-hint"><i class="fa-solid fa-key"></i> Your password is your <b>last name</b>, unless you changed it.</small><?php endif; ?>
                    <small class="lx-caps" hidden><i class="fa-solid fa-triangle-exclamation"></i> Caps Lock is on<?= $isAdmin ? '.' : ' (that’s okay, case doesn’t matter).' ?></small>
                </div>
                <button type="submit" class="btn btn-primary btn-block lx-submit">
                    <span class="btn-label" data-busy-label="Signing in…">Sign in</span>
                    <i class="fa-solid fa-arrow-right lx-arrow" aria-hidden="true"></i>
                    <span class="spinner" aria-hidden="true"></span>
                </button>
            </form>

            <p class="lx-secure"><span class="lx-secure-chip"><i class="fa-solid fa-shield-halved"></i>
                <?= $isAdmin ? '5 failed attempts lock sign-in for 5 minutes' : 'Secured session · auto sign-out after 30 min idle' ?></span></p>
        </section>

        <ul class="lx-features lx-center-features">
            <?php if ($isAdmin): ?>
                <li><i class="fa-solid fa-pen-to-square"></i><span>Fast grade encoding</span></li>
                <li><i class="fa-solid fa-clock-rotate-left"></i><span>Full audit log</span></li>
                <li><i class="fa-solid fa-shield-halved"></i><span>Role-protected</span></li>
            <?php else: ?>
                <li><i class="fa-solid fa-chart-line"></i><span>Live GPA</span></li>
                <li><i class="fa-solid fa-layer-group"></i><span>Grade history</span></li>
                <li><i class="fa-solid fa-print"></i><span>Printable COR</span></li>
            <?php endif; ?>
        </ul>
        <p class="lx-copy">&copy; <?= date('Y') ?> NEMSU – Cantilan · Department of Computer Studies</p>
    </main>
</div>
    <?php
}