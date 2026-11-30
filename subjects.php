<?php
/**
 * Subject / Prospectus Management – CRUD of subjects per course,
 * year level and semester (Course No., Descriptive Title, Units).
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$pdo       = db();
$courses   = all_courses();
$courseIds = array_map(fn($c) => (int)$c['id'], $courses);

$fCourse = (int)get('course', (string)($courses[0]['id'] ?? 1));
$fYear   = (int)get('year');
$fSem    = (int)get('sem');
$back    = 'subjects.php?' . http_build_query(['course' => $fCourse, 'year' => $fYear ?: '', 'sem' => $fSem ?: '']);

$errors = [];
$form   = null;

if (is_post()) {
    verify_csrf();
    $action = post('action');
    $id     = (int)post('id');

    if ($action === 'delete' && $id > 0) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM grades WHERE subject_id = ?');
        $stmt->execute([$id]);
        if ((int)$stmt->fetchColumn() > 0) {
            flash('error', 'Cannot delete: students are already enrolled in this subject. Remove it from their enrollments first.');
        } else {
            $pdo->prepare('DELETE FROM subjects WHERE id = ?')->execute([$id]);
            flash('success', 'Subject deleted.');
        }
        redirect($back);
    }

    if ($action === 'save') {
        $form = [
            'id'         => $id,
            'course_id'  => (int)post('course_id'),
            'year_level' => (int)post('year_level'),
            'semester'   => (int)post('semester'),
            'code'       => normalize_upper(post('code')),
            'title'      => trim(preg_replace('/\s+/', ' ', post('title'))),
            'units'      => post('units'),
            'sort_order' => (int)post('sort_order'),
        ];
        if (!in_array($form['course_id'], $courseIds, true)) $errors[] = 'Select a course.';
        if ($form['year_level'] < 1 || $form['year_level'] > 4) $errors[] = 'Year level must be 1–4.';
        if (!in_array($form['semester'], [1, 2], true)) $errors[] = 'Semester must be 1st or 2nd.';
        if (!preg_match('/^[A-Z0-9 \-]{2,20}$/', $form['code'])) $errors[] = 'Course No. is required (e.g. IT 211).';
        if ($form['title'] === '' || mb_strlen($form['title']) > 150) $errors[] = 'Descriptive Title is required (max 150 characters).';
        if (!preg_match('/^\d{1,2}(\.\d)?$/', $form['units']) || (float)$form['units'] <= 0) $errors[] = 'Units must be a positive number (e.g. 3 or 1.5).';

        $stmt = $pdo->prepare('SELECT id FROM subjects WHERE course_id = ? AND code = ? AND id <> ?');
        $stmt->execute([$form['course_id'], $form['code'], $id]);
        if ($stmt->fetch()) $errors[] = 'That Course No. already exists in this course\'s prospectus.';

        if (!$errors) {
            $vals = [$form['course_id'], $form['year_level'], $form['semester'], $form['code'], $form['title'], (float)$form['units'], $form['sort_order']];
            if ($id > 0) {
                $vals[] = $id;
                $pdo->prepare('UPDATE subjects SET course_id=?, year_level=?, semester=?, code=?, title=?, units=?, sort_order=? WHERE id=?')->execute($vals);
                flash('success', 'Subject updated.');
            } else {
                $pdo->prepare('INSERT INTO subjects (course_id, year_level, semester, code, title, units, sort_order) VALUES (?,?,?,?,?,?,?)')->execute($vals);
                flash('success', 'Subject added to the prospectus.');
            }
            redirect('subjects.php?' . http_build_query(['course' => $form['course_id'], 'year' => $form['year_level'], 'sem' => $form['semester']]));
        }
    }
}

$editId = (int)get('edit');
if ($form === null && $editId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM subjects WHERE id = ?');
    $stmt->execute([$editId]);
    $form = $stmt->fetch() ?: null;
}
$form = $form ?? ['id' => 0, 'course_id' => $fCourse, 'year_level' => $fYear ?: 1, 'semester' => $fSem ?: 1,
                  'code' => '', 'title' => '', 'units' => '3', 'sort_order' => 0];

// List
$where = ['course_id = ?'];
$params = [$fCourse];
if ($fYear) { $where[] = 'year_level = ?'; $params[] = $fYear; }
if ($fSem)  { $where[] = 'semester = ?';   $params[] = $fSem; }
$stmt = $pdo->prepare('SELECT * FROM subjects WHERE ' . implode(' AND ', $where) . ' ORDER BY year_level, semester, sort_order, code');
$stmt->execute($params);
$subjects = $stmt->fetchAll();

// Group by year/semester for display
$groups = [];
foreach ($subjects as $s) {
    $groups[$s['year_level'] . '-' . $s['semester']][] = $s;
}

$pageTitle = 'Subjects / Prospectus';
$activeNav = 'subjects';
require __DIR__ . '/../includes/header.php';
?>

<section class="card reveal" id="subjectForm">
    <div class="card-head">
        <h2><i class="fa-solid fa-book-medical"></i> <?= $form['id'] ? 'Edit Subject' : 'Add Subject' ?></h2>
        <?php if ($form['id']): ?><a class="btn btn-ghost btn-sm" href="<?= e($back) ?>">Cancel</a><?php endif; ?>
    </div>
    <?php foreach ($errors as $err): ?><div class="alert alert-error"><?= e($err) ?></div><?php endforeach; ?>
    <form method="post" class="form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int)$form['id'] ?>">
        <label>Course
            <select name="course_id" required>
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= (int)$form['course_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['code']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Year Level
            <select name="year_level">
                <?php for ($y = 1; $y <= 4; $y++): ?>
                    <option value="<?= $y ?>" <?= (int)$form['year_level'] === $y ? 'selected' : '' ?>><?= e(year_label($y)) ?></option>
                <?php endfor; ?>
            </select>
        </label>
        <label>Semester
            <select name="semester">
                <option value="1" <?= (int)$form['semester'] === 1 ? 'selected' : '' ?>>1st Semester</option>
                <option value="2" <?= (int)$form['semester'] === 2 ? 'selected' : '' ?>>2nd Semester</option>
            </select>
        </label>
        <label>Course No.
            <input type="text" name="code" value="<?= e($form['code']) ?>" required maxlength="20" placeholder="IT 211" class="upper">
        </label>
        <label class="span-2">Descriptive Title
            <input type="text" name="title" value="<?= e($form['title']) ?>" required maxlength="150">
        </label>
        <label>Units
            <input type="number" name="units" value="<?= e(fmt_units($form['units'])) ?>" min="0.5" max="30" step="0.5" required>
        </label>
        <label>Display order
            <input type="number" name="sort_order" value="<?= (int)$form['sort_order'] ?>" min="0" max="999">
        </label>
        <div class="form-actions span-all">
            <button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> <?= $form['id'] ? 'Save Changes' : 'Add Subject' ?></button>
        </div>
    </form>
</section>

<section class="card reveal">
    <div class="card-head"><h2><i class="fa-solid fa-book"></i> Prospectus</h2></div>
    <form method="get" class="filter-row" data-autosubmit>
        <label>Course
            <select name="course">
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $fCourse === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['code'] . ' – ' . $c['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Year Level
            <select name="year">
                <option value="">All</option>
                <?php for ($y = 1; $y <= 4; $y++): ?>
                    <option value="<?= $y ?>" <?= $fYear === $y ? 'selected' : '' ?>><?= e(year_label($y)) ?></option>
                <?php endfor; ?>
            </select>
        </label>
        <label>Semester
            <select name="sem">
                <option value="">Both</option>
                <option value="1" <?= $fSem === 1 ? 'selected' : '' ?>>1st</option>
                <option value="2" <?= $fSem === 2 ? 'selected' : '' ?>>2nd</option>
            </select>
        </label>
    </form>

    <?php if (!$groups): ?><p class="muted">No subjects found.</p><?php endif; ?>
    <?php foreach ($groups as $key => $list):
        [$y, $s] = array_map('intval', explode('-', $key)); ?>
        <h3 class="group-title"><?= e(year_label($y) . ' – ' . semester_label($s)) ?>
            <span class="chip"><?= e(fmt_units(total_units($list))) ?> units</span></h3>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Course No.</th><th>Descriptive Title</th><th class="num">Units</th><th class="actions">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($list as $i => $sub): ?>
                    <tr class="row-fade" style="--i:<?= $i ?>">
                        <td data-label="Course No." class="nowrap"><strong><?= e($sub['code']) ?></strong></td>
                        <td data-label="Title"><?= e($sub['title']) ?></td>
                        <td data-label="Units" class="num"><?= e(fmt_units($sub['units'])) ?></td>
                        <td data-label="Actions" class="actions">
                            <a class="icon-btn" title="Edit" href="subjects.php?<?= e(http_build_query(['course' => $fCourse, 'year' => $fYear ?: '', 'sem' => $fSem ?: '', 'edit' => $sub['id']])) ?>#subjectForm"><i class="fa-solid fa-pen"></i></a>
                            <form method="post" class="inline" action="<?= e($back) ?>" data-confirm="Delete <?= e($sub['code']) ?> from the prospectus?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$sub['id'] ?>">
                                <button class="icon-btn danger" title="Delete" type="submit"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endforeach; ?>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
