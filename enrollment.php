<?php
/**
 * Enrollment: enroll a student into a School Year + Semester and load the
 * subjects from the prospectus (or add/remove subjects individually).
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$pdo    = db();
$active = active_term();

$studentId = (int)get('student', (string)(int)post('student_id'));

/** Fetch a student with course info. */
function load_student(int $id): ?array
{
    $stmt = db()->prepare('SELECT s.*, c.code AS course_code, c.print_label FROM students s JOIN courses c ON c.id = s.course_id WHERE s.id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/** Add all prospectus subjects for the enrollment's course/year/semester. Returns rows added. */
function load_prospectus(int $enrollmentId): int
{
    $stmt = db()->prepare(
        'INSERT IGNORE INTO grades (enrollment_id, subject_id)
         SELECT e.id, sub.id
         FROM enrollments e
         JOIN students st ON st.id = e.student_id
         JOIN subjects sub ON sub.course_id = st.course_id AND sub.year_level = e.year_level AND sub.semester = e.semester
         WHERE e.id = ?'
    );
    $stmt->execute([$enrollmentId]);
    return $stmt->rowCount();
}

if (is_post()) {
    verify_csrf();
    $action = post('action');
    $back   = 'enrollment.php?student=' . $studentId;

    if ($action === 'enroll') {
        $student = load_student($studentId);
        $sy   = post('school_year');
        $sem  = (int)post('semester');
        $yl   = (int)post('year_level');
        $sec  = normalize_upper(post('section'));
        $errs = [];
        if (!$student) $errs[] = 'Student not found.';
        if (!valid_school_year($sy)) $errs[] = 'School Year must look like 2025-2026.';
        if (!in_array($sem, [1, 2], true)) $errs[] = 'Invalid semester.';
        if ($yl < 1 || $yl > 4) $errs[] = 'Invalid year level.';
        if ($student && !section_matches($student['course_code'], $yl, $sec) && $sec !== $student['section']) {
            $errs[] = 'Choose a section from the list (' . section_prefix($student['course_code']) . $yl . 'A to ' . section_prefix($student['course_code']) . $yl . 'Z).';
        }
        if ($errs) {
            flash('error', implode(' ', $errs));
            redirect($back);
        }
        try {
            $pdo->prepare('INSERT INTO enrollments (student_id, school_year, semester, year_level, section) VALUES (?,?,?,?,?)')
                ->execute([$studentId, $sy, $sem, $yl, $sec]);
        } catch (PDOException $ex) {
            if ($ex->getCode() === '23000') {
                flash('error', 'This student is already enrolled in SY ' . $sy . ', ' . semester_label($sem) . '.');
                redirect($back);
            }
            throw $ex;
        }
        $eid = (int)$pdo->lastInsertId();
        $msg = 'Enrolled in SY ' . $sy . ', ' . semester_label($sem) . '.';
        if (post('load_subjects') === '1') {
            $msg .= ' ' . load_prospectus($eid) . ' subject(s) loaded from the prospectus.';
        }
        if (post('update_student') === '1') {
            $pdo->prepare('UPDATE students SET year_level = ?, section = ? WHERE id = ?')->execute([$yl, $sec, $studentId]);
            $msg .= ' Student year level/section updated.';
        }
        flash('success', $msg);
        redirect($back);
    }

    // Actions on an existing enrollment: verify it belongs to this student
    $eid = (int)post('enrollment_id');
    $stmt = $pdo->prepare('SELECT * FROM enrollments WHERE id = ? AND student_id = ?');
    $stmt->execute([$eid, $studentId]);
    $en = $stmt->fetch();
    if (!$en) {
        flash('error', 'Enrollment not found.');
        redirect($back);
    }

    if ($action === 'load') {
        $n = load_prospectus($eid);
        flash($n ? 'success' : 'info', $n ? "$n subject(s) loaded from the prospectus." : 'All prospectus subjects are already loaded.');
    } elseif ($action === 'add_subject') {
        $subId = (int)post('subject_id');
        $stmt = $pdo->prepare('SELECT s.id FROM subjects s JOIN students st ON st.course_id = s.course_id WHERE s.id = ? AND st.id = ?');
        $stmt->execute([$subId, $studentId]);
        if ($stmt->fetch()) {
            $pdo->prepare('INSERT IGNORE INTO grades (enrollment_id, subject_id) VALUES (?, ?)')->execute([$eid, $subId]);
            flash('success', 'Subject added to the enrollment.');
        } else {
            flash('error', 'Invalid subject.');
        }
    } elseif ($action === 'remove_subject') {
        $pdo->prepare('DELETE FROM grades WHERE id = ? AND enrollment_id = ?')->execute([(int)post('grade_id'), $eid]);
        flash('success', 'Subject removed from the enrollment.');
    } elseif ($action === 'delete_enrollment') {
        $pdo->prepare('DELETE FROM enrollments WHERE id = ?')->execute([$eid]);
        flash('success', 'Enrollment and its grades were deleted.');
    }
    redirect($back);
}

/* ------------------------------------------------------------------
 * View data
 * ------------------------------------------------------------------ */
$student = $studentId ? load_student($studentId) : null;

// Student search
$q = get('q');
$results = [];
if (!$student && $q !== '') {
    $like = '%' . $q . '%';
    $stmt = $pdo->prepare(
        'SELECT s.id, s.id_number, s.last_name, s.first_name, s.year_level, s.section, c.code AS course_code
         FROM students s JOIN courses c ON c.id = s.course_id
         WHERE s.id_number LIKE ? OR s.last_name LIKE ? OR s.first_name LIKE ?
         ORDER BY s.last_name LIMIT 25'
    );
    $stmt->execute([$like, $like, $like]);
    $results = $stmt->fetchAll();
}

$enrollments = [];
$courseSubjects = [];
if ($student) {
    $stmt = $pdo->prepare('SELECT * FROM enrollments WHERE student_id = ? ORDER BY school_year DESC, semester DESC');
    $stmt->execute([$studentId]);
    foreach ($stmt->fetchAll() as $en) {
        $en['rows'] = enrollment_subjects((int)$en['id']);
        $enrollments[] = $en;
    }
    $stmt = $pdo->prepare('SELECT id, code, title, year_level, semester FROM subjects WHERE course_id = ? ORDER BY year_level, semester, sort_order, code');
    $stmt->execute([$student['course_id']]);
    $courseSubjects = $stmt->fetchAll();
}

$pageTitle = 'Enrollment';
$activeNav = 'enrollment';
require __DIR__ . '/../includes/header.php';
?>

<section class="card reveal">
    <div class="card-head"><h2><i class="fa-solid fa-magnifying-glass"></i> Find Student</h2></div>
    <form method="get" class="filter-row">
        <label class="grow">ID Number or Name
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="2024-01364 or NGOHO" required>
        </label>
        <div class="filter-actions"><button class="btn btn-primary" type="submit">Search</button></div>
    </form>
    <?php if ($q !== '' && !$student): ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>ID Number</th><th>Name</th><th>Course</th><th>Year / Section</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($results as $r): ?>
                    <tr>
                        <td data-label="ID Number"><?= e($r['id_number']) ?></td>
                        <td data-label="Name"><?= e($r['last_name'] . ', ' . $r['first_name']) ?></td>
                        <td data-label="Course"><?= e($r['course_code']) ?></td>
                        <td data-label="Year / Section"><?= (int)$r['year_level'] ?> · <?= e($r['section']) ?></td>
                        <td class="actions"><a class="btn btn-outline btn-sm" href="enrollment.php?student=<?= (int)$r['id'] ?>">Select</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$results): ?><tr><td colspan="5" class="muted center">No matching students.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($student): ?>
<section class="card profile-card reveal">
    <div class="avatar"><?= e(initials($student['first_name'], $student['last_name'])) ?></div>
    <div class="profile-main">
        <h2><?= e($student['last_name'] . ', ' . $student['first_name'] . ' ' . $student['middle_name']) ?></h2>
        <p class="muted"><?= e($student['id_number']) ?> · <?= e($student['course_code']) ?> · <?= e(year_label((int)$student['year_level'])) ?> · <?= e($student['section']) ?></p>
    </div>
    <a class="btn btn-ghost btn-sm" href="students.php?edit=<?= (int)$student['id'] ?>#studentForm"><i class="fa-solid fa-pen"></i> Edit student</a>
</section>

<section class="card reveal">
    <div class="card-head"><h2><i class="fa-solid fa-user-plus"></i> New Enrollment</h2></div>
    <form method="post" class="form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="enroll">
        <input type="hidden" name="student_id" value="<?= (int)$student['id'] ?>">
        <label>School Year
            <input type="text" name="school_year" value="<?= e($active['school_year']) ?>" pattern="\d{4}-\d{4}" required>
        </label>
        <label>Semester
            <select name="semester">
                <option value="1" <?= $active['semester'] === 1 ? 'selected' : '' ?>>1st Semester</option>
                <option value="2" <?= $active['semester'] === 2 ? 'selected' : '' ?>>2nd Semester</option>
            </select>
        </label>
        <label>Year Level
            <select name="year_level" data-section-year>
                <?php for ($y = 1; $y <= 4; $y++): ?>
                    <option value="<?= $y ?>" <?= (int)$student['year_level'] === $y ? 'selected' : '' ?>><?= e(year_label($y)) ?></option>
                <?php endfor; ?>
            </select>
        </label>
        <label>Section
            <select name="section" required data-section-select data-prefix="<?= e(section_prefix($student['course_code'])) ?>" data-current="<?= e($student['section']) ?>">
                <?= section_options($student['course_code'], (int)$student['year_level'], $student['section']) ?>
            </select>
        </label>
        <label class="check span-2"><input type="checkbox" name="load_subjects" value="1" checked> Load subjects from prospectus</label>
        <label class="check span-2"><input type="checkbox" name="update_student" value="1"> Also set this as the student's current year level / section</label>
        <div class="form-actions span-all"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-check"></i> Enroll</button></div>
    </form>
</section>

<?php foreach ($enrollments as $en):
    $isActive = $en['school_year'] === $active['school_year'] && (int)$en['semester'] === $active['semester']; ?>
    <section class="card reveal">
        <div class="card-head wrap">
            <h2><i class="fa-solid fa-clipboard-list"></i> <?= e(term_label((int)$en['year_level'], (int)$en['semester'], $en['school_year'])) ?>
                <span class="chip"><?= e($en['section']) ?></span>
                <?php if ($isActive): ?><span class="chip chip-live">Active term</span><?php endif; ?>
            </h2>
            <div class="btn-row">
                <a class="btn btn-primary btn-sm" href="grades.php?enrollment=<?= (int)$en['id'] ?>"><i class="fa-solid fa-pen-to-square"></i> Encode grades</a>
                <a class="btn btn-outline btn-sm" target="_blank" href="../student/print.php?enrollment=<?= (int)$en['id'] ?>&amp;as=admin"><i class="fa-solid fa-print"></i> Print</a>
                <a class="btn btn-outline btn-sm" href="../student/pdf.php?enrollment=<?= (int)$en['id'] ?>&amp;as=admin" download><i class="fa-solid fa-file-pdf"></i> PDF</a>
                <a class="btn btn-outline btn-sm" href="schedules.php?<?= e(http_build_query(['sy' => $en['school_year'], 'sem' => (int)$en['semester'], 'course' => (int)$student['course_id'], 'year' => (int)$en['year_level'], 'section' => $en['section']])) ?>"><i class="fa-solid fa-calendar-days"></i> Schedule</a>
                <form method="post" class="inline">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="load">
                    <input type="hidden" name="student_id" value="<?= (int)$student['id'] ?>">
                    <input type="hidden" name="enrollment_id" value="<?= (int)$en['id'] ?>">
                    <button class="btn btn-outline btn-sm" type="submit"><i class="fa-solid fa-download"></i> Load subjects from prospectus</button>
                </form>
                <form method="post" class="inline" data-confirm="Delete this enrollment and ALL its grades?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_enrollment">
                    <input type="hidden" name="student_id" value="<?= (int)$student['id'] ?>">
                    <input type="hidden" name="enrollment_id" value="<?= (int)$en['id'] ?>">
                    <button class="btn btn-danger btn-sm" type="submit"><i class="fa-solid fa-trash"></i></button>
                </form>
            </div>
        </div>

        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Course No.</th><th>Descriptive Title</th><th>Days</th><th>Time</th><th class="num">Units</th><th class="num">Grade</th><th class="actions"></th></tr></thead>
                <tbody>
                <?php foreach ($en['rows'] as $r): ?>
                    <tr>
                        <td data-label="Course No." class="nowrap"><strong><?= e($r['code']) ?></strong></td>
                        <td data-label="Title"><?= e($r['title']) ?></td>
                        <td data-label="Days"><?= ($r['days'] ?? '') !== '' ? e($r['days']) : '<span class="muted">—</span>' ?></td>
                        <td data-label="Time" class="nowrap"><?= ($r['time_slot'] ?? '') !== '' ? e($r['time_slot']) : '<span class="muted">—</span>' ?></td>
                        <td data-label="Units" class="num"><?= e(fmt_units($r['units'])) ?></td>
                        <td data-label="Grade" class="num"><?php $eg = effective_grade($r); echo $eg === null ? '<span class="muted">—</span>' : e(fmt_grade($eg)); ?></td>
                        <td class="actions">
                            <form method="post" class="inline" data-confirm="Remove <?= e($r['code']) ?> from this enrollment? Its grade will be deleted.">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="remove_subject">
                                <input type="hidden" name="student_id" value="<?= (int)$student['id'] ?>">
                                <input type="hidden" name="enrollment_id" value="<?= (int)$en['id'] ?>">
                                <input type="hidden" name="grade_id" value="<?= (int)$r['grade_id'] ?>">
                                <button class="icon-btn danger" title="Remove" type="submit"><i class="fa-solid fa-xmark"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$en['rows']): ?><tr><td colspan="7" class="muted center">No subjects yet – use “Load subjects from prospectus”.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="term-summary">
            <div class="summary-pill"><span>Total Units</span><strong><?= e(fmt_units(total_units($en['rows']))) ?></strong></div>
            <div class="summary-pill gpa"><span>GPA</span><strong><?= e(fmt_gpa(compute_gpa($en['rows']))) ?></strong></div>
        </div>

        <form method="post" class="inline-form mt">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_subject">
            <input type="hidden" name="student_id" value="<?= (int)$student['id'] ?>">
            <input type="hidden" name="enrollment_id" value="<?= (int)$en['id'] ?>">
            <select name="subject_id" required aria-label="Subject to add">
                <option value="">Add a subject (irregular / back subject)…</option>
                <?php foreach ($courseSubjects as $cs): ?>
                    <option value="<?= (int)$cs['id'] ?>"><?= e($cs['code'] . ' – ' . $cs['title'] . ' (Y' . $cs['year_level'] . ' S' . $cs['semester'] . ')') ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-outline btn-sm" type="submit"><i class="fa-solid fa-plus"></i> Add</button>
        </form>
    </section>
<?php endforeach; ?>
<?php if (!$enrollments): ?>
    <section class="card reveal"><p class="muted empty-state">This student has no enrollments yet.</p></section>
<?php endif; ?>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>