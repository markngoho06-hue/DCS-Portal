<?php
/**
 * Settings: active School Year & Semester (controls the students'
 * "Current Semester Grades"), and registrar info for the printout.
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$errors = [];
if (is_post()) {
    verify_csrf();
    $sy       = post('active_school_year');
    $sem      = (int)post('active_semester');
    $name     = normalize_upper(post('registrar_name'));
    $title    = trim(post('registrar_title'));
    $position = trim(post('registrar_position'));

    if (!valid_school_year($sy)) $errors[] = 'School Year must look like 2025-2026 (consecutive years).';
    if (!in_array($sem, [1, 2], true)) $errors[] = 'Semester must be 1st or 2nd.';
    if ($name === '' || mb_strlen($name) > 100) $errors[] = 'Registrar name is required (max 100 characters).';
    if (mb_strlen($title) > 60) $errors[] = 'Registrar title is too long.';
    if ($position === '' || mb_strlen($position) > 60) $errors[] = 'Registrar position is required (e.g. Registrar III).';

    if (!$errors) {
        save_setting('active_school_year', $sy);
        save_setting('active_semester', (string)$sem);
        save_setting('registrar_name', $name);
        save_setting('registrar_title', $title);
        save_setting('registrar_position', $position);
        flash('success', 'Settings saved. Active term is now SY ' . $sy . ', ' . semester_label($sem) . '.');
        redirect('settings.php');
    }
}

$vals = [
    'active_school_year' => is_post() ? post('active_school_year') : setting('active_school_year', '2025-2026'),
    'active_semester'    => is_post() ? (int)post('active_semester') : (int)setting('active_semester', '1'),
    'registrar_name'     => is_post() ? post('registrar_name') : setting('registrar_name'),
    'registrar_title'    => is_post() ? post('registrar_title') : setting('registrar_title'),
    'registrar_position' => is_post() ? post('registrar_position') : setting('registrar_position', 'Registrar III'),
];

$pageTitle = 'Settings';
$activeNav = 'settings';
require __DIR__ . '/../includes/header.php';
?>
<form method="post">
    <?= csrf_field() ?>
    <?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
    <div class="grid-2">
        <section class="card reveal">
            <div class="card-head"><h2><i class="fa-solid fa-calendar-check"></i> Active Term</h2></div>
            <p class="muted small">Students see only this term under “Current Semester Grades”.</p>
            <div class="form-grid one-col">
                <label>School Year
                    <input type="text" name="active_school_year" value="<?= e($vals['active_school_year']) ?>" pattern="\d{4}-\d{4}" required placeholder="2025-2026">
                </label>
                <label>Semester
                    <select name="active_semester">
                        <option value="1" <?= $vals['active_semester'] === 1 ? 'selected' : '' ?>>1st Semester</option>
                        <option value="2" <?= $vals['active_semester'] === 2 ? 'selected' : '' ?>>2nd Semester</option>
                    </select>
                </label>
            </div>
        </section>
        <section class="card reveal">
            <div class="card-head"><h2><i class="fa-solid fa-signature"></i> Report of Grades Signatory</h2></div>
            <p class="muted small">Printed as: “Certified by : <strong>NAME</strong>, Title” with the position underneath.</p>
            <div class="form-grid one-col">
                <label>Registrar name
                    <input type="text" name="registrar_name" value="<?= e($vals['registrar_name']) ?>" required maxlength="100" class="upper">
                </label>
                <label>Title / credentials <small class="muted">(after the name, e.g. MIT, LPT – optional)</small>
                    <input type="text" name="registrar_title" value="<?= e($vals['registrar_title']) ?>" maxlength="60">
                </label>
                <label>Position <small class="muted">(line under the name)</small>
                    <input type="text" name="registrar_position" value="<?= e($vals['registrar_position']) ?>" required maxlength="60">
                </label>
            </div>
        </section>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save Settings</button></div>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
