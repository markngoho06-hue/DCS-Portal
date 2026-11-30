<?php
/**
 * Student: change password.
 * Default password is the LAST NAME (capitals don't matter). After a change,
 * the new password is checked exactly as typed. The registrar can always
 * reset it back to the last name (Admin → Students → Reset Password).
 */
require_once __DIR__ . '/_student.php';

$errors = [];
if (is_post()) {
    verify_csrf();
    $current = (string)($_POST['current_password'] ?? '');
    $new     = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    $stmt = db()->prepare('SELECT password_hash FROM students WHERE id = ?');
    $stmt->execute([$studentId]);
    $hash = (string)$stmt->fetchColumn();

    if (!student_password_ok($current, $hash)) {
        $errors[] = 'Your current password is not correct. If you never changed it, it is your last name.';
    }
    if (strlen($new) < 8) {
        $errors[] = 'Use at least 8 characters for the new password.';
    } elseif (!preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
        $errors[] = 'Use both letters and numbers in the new password.';
    }
    if (normalize_upper($new) === normalize_upper($student['last_name'])) {
        $errors[] = 'Choose a password that is different from your last name.';
    }
    if ($new !== $confirm) {
        $errors[] = 'The new password and the confirmation do not match.';
    }

    if (!$errors) {
        db()->prepare('UPDATE students SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($new, PASSWORD_DEFAULT), $studentId]);
        session_regenerate_id(true);
        flash('success', 'Password changed. Use your new password the next time you sign in.');
        redirect('dashboard.php');
    }
}

$pageTitle = 'Change Password';
$activeNav = 'password';
require __DIR__ . '/../includes/header.php';
?>
<div class="sx">
    <section class="sx-band sx-pw-band ax-band sx-anim-band">
        <img class="sx-seal" src="../assets/img/logo.png" alt="">
        <?= band_decor(10) ?>
        <div class="sx-hello">
            <h2 aria-label="Change password"><?= anim_words('Change password') ?></h2>
            <dl class="sx-facts">
                <div><dt>ID number</dt><dd><?= e($student['id_number']) ?></dd></div>
                <div><dt>Name</dt><dd><?= e($student['last_name'] . ', ' . $student['first_name']) ?></dd></div>
            </dl>
        </div>
    </section>

    <div class="sx-pw-grid">
        <section class="sx-pw-card ax-anim" data-ax-observe>
            <?php foreach ($errors as $err): ?>
                <div class="alert alert-error"><i class="fa-solid fa-circle-exclamation"></i> <?= e($err) ?></div>
            <?php endforeach; ?>
            <form method="post" class="sx-pw-form" data-pw-form novalidate>
                <?= csrf_field() ?>
                <label for="cur">Current password
                    <span class="sx-pw-input">
                        <input type="password" id="cur" name="current_password" required autocomplete="current-password" placeholder="Your last name, if you never changed it">
                        <button type="button" class="pw-toggle" data-toggle-password="cur" aria-label="Show password"><i class="fa-solid fa-eye"></i></button>
                    </span>
                </label>
                <label for="new">New password
                    <span class="sx-pw-input">
                        <input type="password" id="new" name="new_password" required minlength="8" autocomplete="new-password" data-pw-new>
                        <button type="button" class="pw-toggle" data-toggle-password="new" aria-label="Show password"><i class="fa-solid fa-eye"></i></button>
                    </span>
                </label>
                <div class="sx-pw-meter" aria-live="polite">
                    <span class="sx-pw-bar"><span data-pw-bar></span></span>
                    <ul class="sx-pw-rules">
                        <li data-rule="len">At least 8 characters</li>
                        <li data-rule="mix">Letters and numbers</li>
                        <li data-rule="name" data-last="<?= e(normalize_upper($student['last_name'])) ?>">Not your last name</li>
                    </ul>
                </div>
                <label for="conf">Confirm new password
                    <span class="sx-pw-input">
                        <input type="password" id="conf" name="confirm_password" required minlength="8" autocomplete="new-password" data-pw-confirm>
                    </span>
                    <small class="sx-pw-match" data-pw-match hidden></small>
                </label>
                <button type="submit" class="sx-btn sx-btn-main"><i class="fa-solid fa-floppy-disk"></i> Save new password</button>
            </form>
        </section>

        <aside class="sx-pw-note ax-anim" data-ax-observe>
            <h3>Good to know</h3>
            <ul>
                <li>Your new password is <strong>case-sensitive</strong>: type it exactly as you saved it.</li>
                <li>Forgot it? Ask the Registrar's Office to reset it. It goes back to your last name.</li>
                <li>You stay signed in after saving.</li>
            </ul>
        </aside>
    </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>   