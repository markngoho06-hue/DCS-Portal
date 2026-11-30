<?php
/**
 * Student Management (CRUD)
 *  - Register / edit students (ID Number YYYY-NNNNN, unique)
 *  - Password is always the hashed UPPERCASE last name; re-hashed when the
 *    last name changes; "Reset Password to Last Name" button
 *  - Search, filter by course / year / section, pagination
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$pdo     = db();
$courses = all_courses();
$courseIds = array_map(fn($c) => (int)$c['id'], $courses);

/* ------------------------------------------------------------------
 * POST actions
 * ------------------------------------------------------------------ */
$formErrors = [];
$form = null; // sticky values after a failed save

if (is_post()) {
    verify_csrf();
    $action = post('action');
    $id     = (int)post('id');

    if ($action === 'delete' && $id > 0) {
        $pdo->prepare('DELETE FROM students WHERE id = ?')->execute([$id]);
        flash('success', 'Student record deleted (including enrollments and grades).');
        redirect('students.php');
    }

    if ($action === 'reset' && $id > 0) {
        $stmt = $pdo->prepare('SELECT last_name FROM students WHERE id = ?');
        $stmt->execute([$id]);
        $ln = $stmt->fetchColumn();
        if ($ln !== false) {
            $pdo->prepare('UPDATE students SET password_hash = ? WHERE id = ?')
                ->execute([password_hash(student_password_from_last_name($ln), PASSWORD_DEFAULT), $id]);
            flash('success', 'Password reset to the student\'s last name (' . normalize_upper($ln) . ').');
        }
        redirect('students.php?edit=' . $id);
    }

    if ($action === 'save') {
        $form = [
            'id'          => $id,
            'id_number'   => post('id_number'),
            'last_name'   => normalize_upper(post('last_name')),
            'first_name'  => normalize_upper(post('first_name')),
            'middle_name' => normalize_upper(post('middle_name')),
            'sex'         => post('sex'),
            'course_id'   => (int)post('course_id'),
            'year_level'  => (int)post('year_level'),
            'section'     => normalize_upper(post('section')),
        ];

        if (!valid_id_number($form['id_number'])) $formErrors[] = 'ID Number must follow the format YYYY-NNNNN (e.g. 2024-01364).';
        if ($form['last_name'] === '' || mb_strlen($form['last_name']) > 60) $formErrors[] = 'Last Name is required (max 60 characters).';
        if ($form['first_name'] === '' || mb_strlen($form['first_name']) > 80) $formErrors[] = 'First Name is required (max 80 characters).';
        if (mb_strlen($form['middle_name']) > 60) $formErrors[] = 'Middle Name is too long.';
        foreach (['last_name', 'first_name', 'middle_name'] as $f) {
            if ($form[$f] !== '' && !preg_match("/^[\\p{L} .'\\-]+$/u", $form[$f])) {
                $formErrors[] = ucwords(str_replace('_', ' ', $f)) . ' contains invalid characters.';
            }
        }
        if (!in_array($form['sex'], ['M', 'F'], true)) $formErrors[] = 'Please select Sex.';
        if (!in_array($form['course_id'], $courseIds, true)) $formErrors[] = 'Please select a Course.';
        if ($form['year_level'] < 1 || $form['year_level'] > 4) $formErrors[] = 'Year Level must be 1 to 4.';
        $oldSection = '';
        if ($id > 0) {
            $st = $pdo->prepare('SELECT section FROM students WHERE id = ?');
            $st->execute([$id]);
            $oldSection = (string)$st->fetchColumn();
        }
        $courseCode = course_code_by_id($form['course_id']);
        if ($courseCode !== '' && $form['year_level'] >= 1 && $form['year_level'] <= 4
            && !section_matches($courseCode, $form['year_level'], $form['section'])
            && !($id > 0 && $form['section'] === $oldSection)) {
            $formErrors[] = 'Choose a section from the list. For ' . $courseCode . ' ' . year_label($form['year_level'])
                . ' the sections are ' . section_prefix($courseCode) . $form['year_level'] . 'A to '
                . section_prefix($courseCode) . $form['year_level'] . 'Z.';
        }

        // Unique ID number
        $stmt = $pdo->prepare('SELECT id FROM students WHERE id_number = ? AND id <> ?');
        $stmt->execute([$form['id_number'], $id]);
        if ($stmt->fetch()) $formErrors[] = 'That ID Number is already registered.';

        if (!$formErrors) {
            if ($id > 0) {
                $stmt = $pdo->prepare('SELECT last_name FROM students WHERE id = ?');
                $stmt->execute([$id]);
                $oldLast = $stmt->fetchColumn();
                if ($oldLast === false) {
                    flash('error', 'Student not found.');
                    redirect('students.php');
                }
                $pdo->prepare(
                    'UPDATE students SET id_number=?, last_name=?, first_name=?, middle_name=?, sex=?,
                            course_id=?, year_level=?, section=? WHERE id=?'
                )->execute([
                    $form['id_number'], $form['last_name'], $form['first_name'], $form['middle_name'],
                    $form['sex'], $form['course_id'], $form['year_level'], $form['section'], $id,
                ]);
                // Last name changed → password must follow
                if (normalize_upper($oldLast) !== $form['last_name']) {
                    $pdo->prepare('UPDATE students SET password_hash=? WHERE id=?')
                        ->execute([password_hash(student_password_from_last_name($form['last_name']), PASSWORD_DEFAULT), $id]);
                    flash('info', 'Last name changed – the password was updated to the new last name.');
                }
                flash('success', 'Student updated.');
                redirect('students.php?edit=' . $id);
            } else {
                $pdo->prepare(
                    'INSERT INTO students (id_number, last_name, first_name, middle_name, sex, course_id, year_level, section, password_hash)
                     VALUES (?,?,?,?,?,?,?,?,?)'
                )->execute([
                    $form['id_number'], $form['last_name'], $form['first_name'], $form['middle_name'],
                    $form['sex'], $form['course_id'], $form['year_level'], $form['section'],
                    password_hash(student_password_from_last_name($form['last_name']), PASSWORD_DEFAULT),
                ]);
                $newId = (int)$pdo->lastInsertId();
                flash('success', 'Student registered. Initial password: ' . $form['last_name']);
                redirect('enrollment.php?student=' . $newId);
            }
        }
    }
}

/* ------------------------------------------------------------------
 * Edit form data
 * ------------------------------------------------------------------ */
$editId = (int)get('edit');
if ($form === null && $editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM students WHERE id = ?');
    $stmt->execute([$editId]);
    $form = $stmt->fetch() ?: null;
}
$showForm = $form !== null || get('new') === '1';
$form = $form ?? ['id' => 0, 'id_number' => '', 'last_name' => '', 'first_name' => '', 'middle_name' => '',
                  'sex' => '', 'course_id' => 0, 'year_level' => 1, 'section' => ''];

/* ------------------------------------------------------------------
 * List with search / filters / pagination
 * ------------------------------------------------------------------ */
$q       = get('q');
$fCourse = (int)get('course');
$fYear   = (int)get('year');
$fSect   = normalize_upper(get('section'));
$perPage = 10;
$page    = max(1, (int)get('page', '1'));

$where  = [];
$params = [];
if ($q !== '') {
    $where[] = '(s.id_number LIKE ? OR s.last_name LIKE ? OR s.first_name LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($fCourse) { $where[] = 's.course_id = ?';  $params[] = $fCourse; }
if ($fYear)   { $where[] = 's.year_level = ?'; $params[] = $fYear; }
if ($fSect !== '') { $where[] = 's.section = ?'; $params[] = $fSect; }
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("SELECT COUNT(*) FROM students s $whereSql");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();
$pages = max(1, (int)ceil($total / $perPage));
$page  = min($page, $pages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT s.*, c.code AS course_code FROM students s JOIN courses c ON c.id = s.course_id
     $whereSql ORDER BY s.last_name, s.first_name LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$students = $stmt->fetchAll();

$sections = $pdo->query('SELECT DISTINCT section FROM students ORDER BY section')->fetchAll(PDO::FETCH_COLUMN);

/** Keep current filters in pagination links. */
function page_url(int $p): string
{
    $qs = $_GET;
    $qs['page'] = $p;
    unset($qs['edit'], $qs['new']);
    return 'students.php?' . http_build_query($qs);
}

$pageTitle = 'Student Management';
$activeNav = 'students';
require __DIR__ . '/../includes/header.php';
?>

<?php if ($showForm): ?>
<section class="card reveal" id="studentForm">
    <div class="card-head">
        <h2><i class="fa-solid fa-user-pen"></i> <?= $form['id'] ? 'Edit Student' : 'Register Student' ?></h2>
        <a href="students.php" class="btn btn-ghost btn-sm"><i class="fa-solid fa-xmark"></i> Close</a>
    </div>
    <?php foreach ($formErrors as $err): ?>
        <div class="alert alert-error"><?= e($err) ?></div>
    <?php endforeach; ?>
    <form method="post" class="form-grid" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
        <label>ID Number
            <input type="text" name="id_number" value="<?= e($form['id_number']) ?>" required maxlength="10"
                   pattern="\d{4}-\d{5}" placeholder="2024-01364" data-id-mask inputmode="numeric">
        </label>
        <label>Last Name <small class="muted">(becomes the password)</small>
            <input type="text" name="last_name" value="<?= e($form['last_name']) ?>" required maxlength="60" class="upper">
        </label>
        <label>First Name
            <input type="text" name="first_name" value="<?= e($form['first_name']) ?>" required maxlength="80" class="upper">
        </label>
        <label>Middle Name
            <input type="text" name="middle_name" value="<?= e($form['middle_name']) ?>" maxlength="60" class="upper">
        </label>
        <label>Sex
            <select name="sex" required>
                <option value="">Select…</option>
                <option value="M" <?= $form['sex'] === 'M' ? 'selected' : '' ?>>M – Male</option>
                <option value="F" <?= $form['sex'] === 'F' ? 'selected' : '' ?>>F – Female</option>
            </select>
        </label>
        <label>Course
            <select name="course_id" required data-section-course>
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" data-prefix="<?= e(section_prefix($c['code'])) ?>" <?= (int)$form['course_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['code'] . ' – ' . $c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Year Level
            <select name="year_level" required data-section-year>
                <?php for ($y = 1; $y <= 4; $y++): ?>
                    <option value="<?= $y ?>" <?= (int)$form['year_level'] === $y ? 'selected' : '' ?>><?= e(year_label($y)) ?></option>
                <?php endfor; ?>
            </select>
        </label>
        <label>Section
            <select name="section" required data-section-select data-current="<?= e($form['section']) ?>">
                <?= section_options(course_code_by_id((int)($form['course_id'] ?: ($courses[0]['id'] ?? 1))), (int)$form['year_level'], (string)$form['section']) ?>
            </select>
        </label>
        <div class="form-actions span-all">
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> <?= $form['id'] ? 'Save Changes' : 'Register Student' ?></button>
            <?php if ($form['id']): ?>
                <a class="btn btn-outline" href="enrollment.php?student=<?= (int)$form['id'] ?>"><i class="fa-solid fa-clipboard-list"></i> Enrollment &amp; Grades</a>
            <?php endif; ?>
        </div>
    </form>
    <?php if ($form['id']): ?>
        <form method="post" class="inline-form mt" data-confirm="Reset this student's password to their last name?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reset">
            <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
            <button type="submit" class="btn btn-warning btn-sm"><i class="fa-solid fa-rotate"></i> Reset Password to Last Name</button>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>

<datalist id="sectionList">
    <?php foreach ($sections as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?>
</datalist>

<section class="card reveal">
    <div class="card-head">
        <h2><i class="fa-solid fa-user-graduate"></i> Students <span class="chip"><?= $total ?></span></h2>
        <a href="students.php?new=1#studentForm" class="btn btn-primary btn-sm"><i class="fa-solid fa-user-plus"></i> Register Student</a>
    </div>

    <form method="get" class="filter-row">
        <label class="grow">Search
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="ID number or name">
        </label>
        <label>Course
            <select name="course">
                <option value="">All</option>
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $fCourse === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['code']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Year
            <select name="year">
                <option value="">All</option>
                <?php for ($y = 1; $y <= 4; $y++): ?>
                    <option value="<?= $y ?>" <?= $fYear === $y ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </label>
        <label>Section
            <select name="section">
                <option value="">All</option>
                <?php foreach ($sections as $s): ?>
                    <option value="<?= e($s) ?>" <?= $fSect === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <div class="filter-actions">
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass"></i> Filter</button>
            <a class="btn btn-ghost" href="students.php">Clear</a>
        </div>
    </form>

    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr><th>ID Number</th><th>Name</th><th>Sex</th><th>Course</th><th>Year</th><th>Section</th><th class="actions">Actions</th></tr>
            </thead>
            <tbody>
            <?php foreach ($students as $i => $s): ?>
                <tr class="row-fade" style="--i:<?= $i ?>">
                    <td data-label="ID Number" class="nowrap"><strong><?= e($s['id_number']) ?></strong></td>
                    <td data-label="Name"><?= e($s['last_name'] . ', ' . $s['first_name'] . ' ' . $s['middle_name']) ?></td>
                    <td data-label="Sex"><?= e($s['sex']) ?></td>
                    <td data-label="Course"><?= e($s['course_code']) ?></td>
                    <td data-label="Year"><?= (int)$s['year_level'] ?></td>
                    <td data-label="Section"><?= e($s['section']) ?></td>
                    <td data-label="Actions" class="actions">
                        <a class="icon-btn" title="Edit" href="students.php?edit=<?= (int)$s['id'] ?>#studentForm"><i class="fa-solid fa-pen"></i></a>
                        <a class="icon-btn" title="Enrollment & grades" href="enrollment.php?student=<?= (int)$s['id'] ?>"><i class="fa-solid fa-clipboard-list"></i></a>
                        <form method="post" class="inline" data-confirm="Delete <?= e($s['id_number']) ?> and ALL their enrollments and grades? This cannot be undone.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                            <button class="icon-btn danger" title="Delete" type="submit"><i class="fa-solid fa-trash"></i></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$students): ?>
                <tr><td colspan="7" class="muted center">No students found.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($pages > 1): ?>
        <nav class="pagination" aria-label="Pages">
            <a class="<?= $page <= 1 ? 'disabled' : '' ?>" href="<?= e(page_url(max(1, $page - 1))) ?>">&laquo;</a>
            <?php for ($p = max(1, $page - 3); $p <= min($pages, $page + 3); $p++): ?>
                <a class="<?= $p === $page ? 'active' : '' ?>" href="<?= e(page_url($p)) ?>"><?= $p ?></a>
            <?php endfor; ?>
            <a class="<?= $page >= $pages ? 'disabled' : '' ?>" href="<?= e(page_url(min($pages, $page + 1))) ?>">&raquo;</a>
        </nav>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>