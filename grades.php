<?php
/**
 * Grade Encoding
 *  Mode A – Class gradebook: School Year → Semester → Course → Section.
 *           ALL subjects assigned to that class are shown at once
 *           (students down, subjects across). No subject to pick.
 *           ?subject=ID (optional) just highlights that column.
 *  Mode B – Per student: ?enrollment=ID (all subjects of one enrollment)
 *  Students view (default): every student enrolled in the term, searchable by
 *           ID number or name; ?q=ID opens that student directly.
 *
 * Grades: 1.0 – 5.0, max one decimal; blank = not yet graded.
 * Every change is written to grade_logs (old value, new value, admin, time).
 */
require_once __DIR__ . '/../includes/auth.php';
$adminId = require_admin();

$pdo     = db();
$courses = all_courses();
$active  = active_term();

$enrollmentId = (int)get('enrollment');
$sy      = get('sy', $active['school_year']);
$sem     = (int)get('sem', (string)$active['semester']);
$course  = (int)get('course', (string)($courses[0]['id'] ?? 1));
$section = normalize_upper(get('section'));
$subject = (int)get('subject');
// Which tab: 'students' (default) or 'class' (gradebook). Links that name a
// section or subject (e.g. from the dashboard) open the gradebook.
$view = get('view') === 'class' || get('section') !== '' || $subject > 0 ? 'class' : 'students';
$q    = get('q');

/* ------------------------------------------------------------------
 * Load the rows being edited (this also defines what may be saved)
 * ------------------------------------------------------------------ */
$rows = [];
$context = null;
$sections = [];

if ($enrollmentId > 0) {
    $stmt = $pdo->prepare(
        'SELECT e.*, s.id AS student_id, s.id_number, s.last_name, s.first_name, s.middle_name, c.code AS course_code
         FROM enrollments e JOIN students s ON s.id = e.student_id JOIN courses c ON c.id = s.course_id
         WHERE e.id = ?'
    );
    $stmt->execute([$enrollmentId]);
    $context = $stmt->fetch() ?: null;
    if ($context) {
        foreach (enrollment_subjects($enrollmentId) as $r) {
            $r['student_id'] = $context['student_id'];
            $r['label']      = $r['code'] . ' – ' . $r['title'];
            $rows[(int)$r['grade_id']] = $r;
        }
    }
} elseif ($view === 'class' && valid_school_year($sy) && in_array($sem, [1, 2], true)) {
    // Sections that have enrollments for this course + term
    $stmt = $pdo->prepare(
        'SELECT DISTINCT e.section FROM enrollments e JOIN students s ON s.id = e.student_id
         WHERE e.school_year = ? AND e.semester = ? AND s.course_id = ? ORDER BY e.section'
    );
    $stmt->execute([$sy, $sem, $course]);
    $sections = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // No section chosen (or not offered) → open the first one automatically
    if (!in_array($section, $sections, true)) {
        $section = $sections[0] ?? '';
    }

    if ($section !== '') {
        ensure_class_schedule($sy, $sem, $section);   // fill missing days/time automatically
        // Every grade row of every student in the class, ALL subjects
        $stmt = $pdo->prepare(
            'SELECT g.id AS grade_id, g.grade, g.gcompl, g.subject_id, g.updated_at,
                    s.id AS student_id, s.id_number, s.last_name, s.first_name, s.middle_name,
                    sub.code, sub.title, sub.units, sub.sort_order, e.year_level,
                    cs.time_slot, cs.days, cs.room
             FROM grades g
             JOIN enrollments e ON e.id = g.enrollment_id
             JOIN students s    ON s.id = e.student_id
             JOIN subjects sub  ON sub.id = g.subject_id
             LEFT JOIN class_schedules cs
                    ON cs.subject_id = g.subject_id AND cs.school_year = e.school_year
                   AND cs.semester = e.semester AND cs.section = e.section
             WHERE e.school_year = ? AND e.semester = ? AND e.section = ? AND s.course_id = ?
             ORDER BY s.last_name, s.first_name, sub.sort_order, sub.code'
        );
        $stmt->execute([$sy, $sem, $section, $course]);
        foreach ($stmt->fetchAll() as $r) {
            $r['label'] = $r['last_name'] . ', ' . $r['first_name'] . ' ' . $r['middle_name'];
            $rows[(int)$r['grade_id']] = $r;
        }
    }
}

// Gradebook matrix (class mode): subjects across, students down
$gbSubjects = [];   // subject_id => [code, title, units, sort, total, posted]
$gbStudents = [];   // student_id => [label, id_number, cells => [subject_id => row]]
if (!$enrollmentId) {
    foreach ($rows as $r) {
        $sid = (int)$r['subject_id'];
        if (!isset($gbSubjects[$sid])) {
            $gbSubjects[$sid] = ['code' => $r['code'], 'title' => $r['title'], 'units' => $r['units'],
                                 'sort' => (int)$r['sort_order'], 'total' => 0, 'posted' => 0,
                                 'time' => trim((string)($r['time_slot'] ?? '')), 'days' => trim((string)($r['days'] ?? '')),
                                 'room' => trim((string)($r['room'] ?? ''))];
            $gbYear = (int)$r['year_level'];
        }
        $gbSubjects[$sid]['total']++;
        if ($r['grade'] !== null) $gbSubjects[$sid]['posted']++;
        $stu = (int)$r['student_id'];
        $gbStudents[$stu] ??= ['label' => $r['label'], 'id_number' => $r['id_number'], 'cells' => []];
        $gbStudents[$stu]['cells'][$sid] = $r;
    }
    uasort($gbSubjects, fn($a, $b) => [$a['sort'], $a['code']] <=> [$b['sort'], $b['code']]);
}

/* ------------------------------------------------------------------
 * Save
 * ------------------------------------------------------------------ */
$invalid = [];
if (is_post()) {
    verify_csrf();
    $gIn = is_array($_POST['grade'] ?? null) ? $_POST['grade'] : [];
    $cIn = is_array($_POST['gcompl'] ?? null) ? $_POST['gcompl'] : [];

    // Validate everything first; nothing is saved if any value is invalid
    $changes = [];
    foreach ($rows as $gid => $r) {
        if (!array_key_exists($gid, $gIn)) continue;
        $newG = parse_grade((string)$gIn[$gid]);
        // GCompl is no longer on the encoding forms: keep the stored value unless one is posted
        $newC = array_key_exists($gid, $cIn) ? parse_grade((string)$cIn[$gid])
                                             : ($r['gcompl'] === null ? null : (float)$r['gcompl']);
        if ($newG === false) { $invalid[$gid]['grade'] = true; }
        if ($newC === false) { $invalid[$gid]['gcompl'] = true; }
        if ($newG === false || $newC === false) continue;
        $oldG = $r['grade']  === null ? null : (float)$r['grade'];
        $oldC = $r['gcompl'] === null ? null : (float)$r['gcompl'];
        if ($oldG !== $newG || $oldC !== $newC) {
            $changes[$gid] = ['r' => $r, 'g' => [$oldG, $newG], 'c' => [$oldC, $newC]];
        }
    }

    if ($invalid) {
        flash('error', 'Some grades are invalid. Grades must be from 1.0 to 5.0 with at most one decimal (e.g. 1.5). Nothing was saved.');
    } elseif (!$changes) {
        flash('info', 'No changes to save.');
        redirect($_SERVER['REQUEST_URI']);
    } else {
        $pdo->beginTransaction();
        try {
            $upd = $pdo->prepare('UPDATE grades SET grade = ?, gcompl = ?, updated_by = ?, updated_at = NOW() WHERE id = ?');
            $log = $pdo->prepare(
                'INSERT INTO grade_logs (grade_id, student_id, subject_id, field, old_value, new_value, admin_id, admin_name)
                 VALUES (?,?,?,?,?,?,?,?)'
            );
            foreach ($changes as $gid => $ch) {
                $upd->execute([$ch['g'][1], $ch['c'][1], $adminId, $gid]);
                foreach (['grade' => $ch['g'], 'gcompl' => $ch['c']] as $field => [$old, $new]) {
                    if ($old !== $new) {
                        $log->execute([$gid, $ch['r']['student_id'], $ch['r']['subject_id'], $field, $old, $new, $adminId, $_SESSION['user_name'] ?? '']);
                    }
                }
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        flash('success', count($changes) . ' grade record(s) saved.');
        redirect($_SERVER['REQUEST_URI']);
    }
}

// Students view: everyone enrolled in the selected term, with grading progress
$enrolled = [];
if (!$enrollmentId && $view === 'students' && valid_school_year($sy) && in_array($sem, [1, 2], true)) {
    $stmt = $pdo->prepare(
        'SELECT e.id AS enrollment_id, e.section, e.year_level, s.id_number, s.last_name, s.first_name, s.middle_name,
                c.code AS course_code, COUNT(g.id) AS total,
                SUM(CASE WHEN g.grade IS NOT NULL THEN 1 ELSE 0 END) AS posted
         FROM enrollments e
         JOIN students s ON s.id = e.student_id
         JOIN courses c  ON c.id = s.course_id
         LEFT JOIN grades g ON g.enrollment_id = e.id
         WHERE e.school_year = ? AND e.semester = ?
         GROUP BY e.id, e.section, e.year_level, s.id_number, s.last_name, s.first_name, s.middle_name, c.code
         ORDER BY s.last_name, s.first_name'
    );
    $stmt->execute([$sy, $sem]);
    $enrolled = $stmt->fetchAll();

    // ?q=… with exactly one match (exact ID, or a single name match) → open that student
    if ($q !== '') {
        $needle = function_exists('mb_strtolower') ? mb_strtolower($q) : strtolower($q);
        $hits = array_values(array_filter($enrolled, function ($r) use ($q, $needle) {
            if ($r['id_number'] === $q) return true;
            $hay = $r['id_number'] . ' ' . $r['last_name'] . ' ' . $r['first_name'] . ' ' . $r['middle_name'];
            return str_contains(function_exists('mb_strtolower') ? mb_strtolower($hay) : strtolower($hay), $needle);
        }));
        $exact = array_values(array_filter($hits, fn($r) => $r['id_number'] === $q));
        if (count($exact) === 1 || count($hits) === 1) {
            redirect('grades.php?enrollment=' . (int)($exact[0]['enrollment_id'] ?? $hits[0]['enrollment_id']));
        }
    }
}

$schoolYears = $pdo->query('SELECT DISTINCT school_year FROM enrollments ORDER BY school_year DESC')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array($active['school_year'], $schoolYears, true)) array_unshift($schoolYears, $active['school_year']);

// Recent logs for the rows shown
$logs = [];
if ($rows) {
    $in = implode(',', array_fill(0, count($rows), '?'));
    $stmt = $pdo->prepare(
        "SELECT l.*, s.id_number, s.last_name, sub.code FROM grade_logs l
         LEFT JOIN students s ON s.id = l.student_id LEFT JOIN subjects sub ON sub.id = l.subject_id
         WHERE l.grade_id IN ($in) ORDER BY l.changed_at DESC, l.id DESC LIMIT 20"
    );
    $stmt->execute(array_keys($rows));
    $logs = $stmt->fetchAll();
}

$pageTitle = 'Grade Encoding';
$activeNav = 'grades';
require __DIR__ . '/../includes/header.php';

/** Value to show in an input: re-show posted (invalid) value, else DB value. */
function grade_input_value(int $gid, string $field, $dbValue): string
{
    if (is_post() && isset($_POST[$field][$gid]) && is_string($_POST[$field][$gid])) {
        return $_POST[$field][$gid];
    }
    return fmt_grade($dbValue);
}
?>

<?php if ($enrollmentId): ?>
    <section class="card reveal">
        <div class="card-head wrap">
            <h2><i class="fa-solid fa-user-pen"></i> Per-student Grades</h2>
            <a class="btn btn-ghost btn-sm" href="grades.php?<?= e(http_build_query(['sy' => $context['school_year'] ?? $sy, 'sem' => $context['semester'] ?? $sem])) ?>"><i class="fa-solid fa-users"></i> All enrolled students</a>
        </div>
        <?php if (!$context): ?>
            <p class="muted">Enrollment not found.</p>
        <?php else: ?>
            <p><strong><?= e($context['id_number']) ?></strong> · <?= e($context['last_name'] . ', ' . $context['first_name'] . ' ' . $context['middle_name']) ?>
                · <?= e($context['course_code']) ?> · <?= e(term_label((int)$context['year_level'], (int)$context['semester'], $context['school_year'])) ?> · <?= e($context['section']) ?></p>
            <div class="btn-row">
                <a class="btn btn-outline btn-sm" href="enrollment.php?student=<?= (int)$context['student_id'] ?>"><i class="fa-solid fa-arrow-left"></i> Back to enrollment</a>
                <a class="btn btn-outline btn-sm" target="_blank" href="../student/print.php?enrollment=<?= (int)$enrollmentId ?>&amp;as=admin"><i class="fa-solid fa-print"></i> Print report</a>
            </div>
        <?php endif; ?>
    </section>
<?php else: ?>
    <nav class="gx-tabs" aria-label="Grade encoding views">
        <a href="grades.php?<?= e(http_build_query(['sy' => $sy, 'sem' => $sem])) ?>" class="<?= $view === 'students' ? 'is-active' : '' ?>"><i class="fa-solid fa-id-card"></i> Students</a>
        <a href="grades.php?<?= e(http_build_query(['view' => 'class', 'sy' => $sy, 'sem' => $sem, 'course' => $course])) ?>" class="<?= $view === 'class' ? 'is-active' : '' ?>"><i class="fa-solid fa-table-cells"></i> Gradebook by class</a>
    </nav>

    <?php if ($view === 'students'): ?>
    <section class="card reveal gx-students">
        <div class="card-head wrap">
            <h2><i class="fa-solid fa-id-card"></i> Enrolled students <span class="chip"><?= count($enrolled) ?></span></h2>
            <form method="get" class="gx-term" data-autosubmit>
                <select name="sy" aria-label="School year">
                    <?php foreach ($schoolYears as $s): ?><option value="<?= e($s) ?>" <?= $sy === $s ? 'selected' : '' ?>>SY <?= e($s) ?></option><?php endforeach; ?>
                </select>
                <select name="sem" aria-label="Semester">
                    <option value="1" <?= $sem === 1 ? 'selected' : '' ?>>1st Semester</option>
                    <option value="2" <?= $sem === 2 ? 'selected' : '' ?>>2nd Semester</option>
                </select>
            </form>
        </div>

        <form method="get" class="gx-search" role="search" data-gx-search>
            <input type="hidden" name="sy" value="<?= e($sy) ?>">
            <input type="hidden" name="sem" value="<?= $sem ?>">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Type an ID number (2024-01364) or a name" autocomplete="off" autofocus aria-label="Search enrolled students">
            <span class="gx-hint">Press <kbd>Enter</kbd> to open when one student matches</span>
        </form>
        <?php if ($q !== ''): ?>
            <p class="muted small">Several students match “<?= e($q) ?>”. Pick one below.</p>
        <?php endif; ?>

        <?php if (!$enrolled): ?>
            <p class="muted empty-state">No one is enrolled in SY <?= e($sy) ?>, <?= e(semester_label($sem)) ?> yet. Enroll students first in <a href="enrollment.php">Enrollment</a>.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table gx-table" data-gx-table>
                    <thead><tr><th>ID Number</th><th>Name</th><th>Course</th><th>Section</th><th>Grades posted</th><th class="actions"></th></tr></thead>
                    <tbody>
                    <?php foreach ($enrolled as $st):
                        $tot = (int)$st['total']; $pos = (int)$st['posted'];
                        $pct = $tot ? (int)round($pos / $tot * 100) : 0;
                        $search = strtolower($st['id_number'] . ' ' . $st['last_name'] . ' ' . $st['first_name'] . ' ' . $st['middle_name'] . ' ' . $st['section']); ?>
                        <tr data-gx-row data-search="<?= e($search) ?>" data-href="grades.php?enrollment=<?= (int)$st['enrollment_id'] ?>">
                            <td data-label="ID Number" class="nowrap"><strong><?= e($st['id_number']) ?></strong></td>
                            <td data-label="Name"><?= e($st['last_name'] . ', ' . $st['first_name'] . ' ' . $st['middle_name']) ?></td>
                            <td data-label="Course"><?= e($st['course_code']) ?> <small class="muted"><?= e(year_label((int)$st['year_level'])) ?></small></td>
                            <td data-label="Section"><?= e($st['section']) ?></td>
                            <td data-label="Grades posted">
                                <div class="ax-progress"><span class="ax-bar"><span style="width:<?= $pct ?>%"></span></span><span><?= $pos ?> of <?= $tot ?></span></div>
                            </td>
                            <td class="actions"><a class="btn btn-primary btn-sm" href="grades.php?enrollment=<?= (int)$st['enrollment_id'] ?>"><i class="fa-solid fa-pen-to-square"></i> Encode</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p class="muted empty-state" data-gx-empty hidden>No enrolled student matches that ID or name in SY <?= e($sy) ?>, <?= e(semester_label($sem)) ?>.</p>
        <?php endif; ?>
    </section>
    <?php else: ?>
    <section class="card reveal">
        <div class="card-head"><h2><i class="fa-solid fa-filter"></i> Select Class</h2></div>
        <form method="get" class="filter-row" data-autosubmit>
            <input type="hidden" name="view" value="class">
            <label>School Year
                <select name="sy">
                    <?php foreach ($schoolYears as $s): ?>
                        <option value="<?= e($s) ?>" <?= $sy === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Semester
                <select name="sem">
                    <option value="1" <?= $sem === 1 ? 'selected' : '' ?>>1st</option>
                    <option value="2" <?= $sem === 2 ? 'selected' : '' ?>>2nd</option>
                </select>
            </label>
            <label>Course
                <select name="course">
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= (int)$c['id'] ?>" <?= $course === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['code']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Section
                <select name="section" <?= $sections ? '' : 'disabled' ?>>
                    <?php foreach ($sections as $sname): ?>
                        <option value="<?= e($sname) ?>" <?= $section === $sname ? 'selected' : '' ?>><?= e($sname) ?></option>
                    <?php endforeach; ?>
                    <?php if (!$sections): ?><option value="">No sections yet</option><?php endif; ?>
                </select>
            </label>
            <?php if ($gbSubjects): ?>
                <p class="gb-scope"><strong><?= count($gbSubjects) ?> subjects</strong> and <strong><?= count($gbStudents) ?> student<?= count($gbStudents) === 1 ? '' : 's' ?></strong> in <?= e($section) ?>, SY <?= e($sy) ?>, <?= e(semester_label($sem)) ?></p>
            <?php endif; ?>
        </form>
        <?php if (!$sections): ?><p class="muted small">No one in this course is enrolled in SY <?= e($sy) ?>, <?= e(semester_label($sem)) ?> yet. Enroll students first in <a href="enrollment.php">Enrollment</a>.</p><?php endif; ?>
    </section>
    <?php endif; ?>
<?php endif; ?>

<?php if ($rows && !$enrollmentId): ?>
<section class="card reveal gb-card">
    <div class="card-head wrap">
        <h2><i class="fa-solid fa-table-cells"></i> Gradebook · <?= e($section) ?></h2>
        <a class="btn btn-outline btn-sm" href="schedules.php?<?= e(http_build_query(['sy' => $sy, 'sem' => $sem, 'course' => $course, 'year' => $gbYear ?? 1, 'section' => $section])) ?>"><i class="fa-solid fa-calendar-days"></i> Edit class schedules</a>
    </div>
    <p class="muted small">Type grades from <strong>1.0</strong> to <strong>5.0</strong> (one decimal). Leave blank if not graded yet. Press <kbd>Enter</kbd> to go to the next student in the same subject. <span class="gb-key"><span class="gb-sw gb-sw-cond"></span>3.1–4.9</span> <span class="gb-key"><span class="gb-sw gb-sw-fail"></span>5.0</span></p>
    <form method="post" data-grade-form>
        <?= csrf_field() ?>
        <div class="gb-wrap">
            <table class="gb" data-gb <?= isset($gbSubjects[$subject]) ? 'data-focus-col="' . (int)$subject . '"' : '' ?>>
                <thead>
                <tr>
                    <th class="gb-stu" scope="col">Student</th>
                    <?php foreach ($gbSubjects as $sid => $sub): ?>
                        <th scope="col" class="gb-sub <?= $sid === $subject ? 'gb-hl' : '' ?>" title="<?= e($sub['title']) ?>" data-col-head="<?= $sid ?>">
                            <span class="gb-code"><?= e($sub['code']) ?></span>
                            <span class="gb-title"><?= e($sub['title']) ?></span>
                            <?php if ($sub['time'] !== '' && $sub['days'] !== ''): ?>
                                <span class="gb-sched" title="<?= e(trim($sub['days'] . ' ' . $sub['time'] . ($sub['room'] !== '' ? ', room ' . $sub['room'] : ''))) ?>">
                                    <span class="gb-days"><?= e($sub['days']) ?></span> <?= e($sub['time']) ?><?php if ($sub['room'] !== ''): ?><small><?= e($sub['room']) ?></small><?php endif; ?>
                                </span>
                            <?php endif; ?>
                            <span class="gb-count <?= $sub['posted'] === $sub['total'] ? 'is-done' : '' ?>"><?= $sub['posted'] ?>/<?= $sub['total'] ?> posted</span>
                        </th>
                    <?php endforeach; ?>
                    <th scope="col" class="gb-gpa-h">GPA</th>
                </tr>
                </thead>
                <tbody>
                <?php $rowNo = 0; foreach ($gbStudents as $stuId => $stu): $rowNo++; ?>
                    <tr data-gb-row>
                        <th scope="row" class="gb-stu">
                            <a href="enrollment.php?student=<?= (int)$stuId ?>" title="Open this student's enrollment"><?= e($stu['label']) ?></a>
                            <small><?= e($stu['id_number']) ?></small>
                        </th>
                        <?php foreach ($gbSubjects as $sid => $sub):
                            $r = $stu['cells'][$sid] ?? null; ?>
                            <?php if ($r === null): ?>
                                <td class="gb-na <?= $sid === $subject ? 'gb-hl' : '' ?>" title="Not enrolled in <?= e($sub['code']) ?>">not enrolled</td>
                            <?php else: $gid = (int)$r['grade_id']; ?>
                                <td class="gb-cell <?= $sid === $subject ? 'gb-hl' : '' ?>">
                                    <span class="grade-field">
                                        <input class="grade-input <?= isset($invalid[$gid]['grade']) ? 'is-invalid' : '' ?>" type="text" inputmode="decimal"
                                               name="grade[<?= $gid ?>]" value="<?= e(grade_input_value($gid, 'grade', $r['grade'])) ?>"
                                               maxlength="3" placeholder="—" autocomplete="off"
                                               data-grade-input data-gb-grade data-col="<?= $sid ?>" data-row="<?= $rowNo ?>"
                                               <?= $r['gcompl'] !== null ? 'data-gcompl="' . e(fmt_grade($r['gcompl'])) . '"' : '' ?>
                                               aria-label="<?= e($sub['code'] . ' grade for ' . $stu['label']) ?>">
                                    </span>
                                </td>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <td class="gb-gpa" data-gb-gpa><?= e(fmt_gpa(compute_gpa(array_values($stu['cells'])))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="form-actions sticky-actions">
            <button class="btn btn-primary" type="submit"><span class="btn-label"><i class="fa-solid fa-floppy-disk"></i> Save all grades</span><span class="spinner"></span></button>
        </div>
    </form>
</section>
<?php endif; ?>

<?php if ($rows): ?>
<?php if ($enrollmentId): ?>
<section class="card reveal">
    <div class="card-head">
        <h2><i class="fa-solid fa-pen-to-square"></i> Subjects <span class="chip"><?= count($rows) ?></span></h2>
    </div>
    <p class="muted small">Enter grades from <strong>1.0</strong> to <strong>5.0</strong> (one decimal). Leave blank if not yet graded.</p>
    <form method="post" data-grade-form>
        <?= csrf_field() ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th><?= $enrollmentId ? 'Subject' : 'Student' ?></th>
                    <?php if (!$enrollmentId): ?><th>ID Number</th><?php endif; ?>
                    <?php if ($enrollmentId): ?><th>Days</th><th>Time</th><?php endif; ?>
                    <th>Grade</th><th>Remarks</th><th>Last updated</th>
                    <?php if (!$enrollmentId): ?><th></th><?php endif; ?>
                </tr>
                </thead>
                <tbody>
                <?php $i = 0; foreach ($rows as $gid => $r): $rem = grade_remarks(effective_grade($r)); ?>
                    <tr class="row-fade" style="--i:<?= $i++ ?>">
                        <td data-label="<?= $enrollmentId ? 'Subject' : 'Student' ?>"><?= e($r['label']) ?></td>
                        <?php if (!$enrollmentId): ?><td data-label="ID Number" class="nowrap"><?= e($r['id_number']) ?></td><?php endif; ?>
                        <?php if ($enrollmentId): ?>
                            <td data-label="Days"><?= ($r['days'] ?? '') !== '' ? e($r['days']) : '<span class="muted">—</span>' ?></td>
                            <td data-label="Time" class="nowrap"><?= ($r['time_slot'] ?? '') !== '' ? e($r['time_slot']) : '<span class="muted">—</span>' ?></td>
                        <?php endif; ?>
                        <td data-label="Grade">
                            <span class="grade-field">
                                <input class="grade-input <?= isset($invalid[$gid]['grade']) ? 'is-invalid' : '' ?>" type="text" inputmode="decimal"
                                       name="grade[<?= $gid ?>]" value="<?= e(grade_input_value($gid, 'grade', $r['grade'])) ?>"
                                       maxlength="3" pattern="^([1-4](\.[0-9])?|5(\.0)?)$" placeholder="—"
                                       data-grade-input aria-label="Grade" autocomplete="off">
                            </span>
                        </td>
                        <td data-label="Remarks"><span class="badge <?= e(remarks_class($rem)) ?>"><?= e($rem) ?></span></td>
                        <td data-label="Last updated" class="small muted nowrap"><?= $r['updated_at'] ? e(date('M j, Y g:i A', strtotime($r['updated_at']))) : '—' ?></td>
                        <?php if (!$enrollmentId): ?>
                            <td class="actions"><a class="icon-btn" title="All subjects of this student" href="enrollment.php?student=<?= (int)$r['student_id'] ?>"><i class="fa-solid fa-user"></i></a></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="form-actions sticky-actions">
            <button class="btn btn-primary" type="submit"><span class="btn-label"><i class="fa-solid fa-floppy-disk"></i> Save Grades</span><span class="spinner"></span></button>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="card reveal">
    <div class="card-head"><h2><i class="fa-solid fa-clock-rotate-left"></i> Change Log</h2></div>
    <?php if (!$logs): ?>
        <p class="muted">No changes recorded for these grades yet.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>When</th><th>Student</th><th>Subject</th><th>Field</th><th class="num">Old</th><th class="num">New</th><th>By</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $l): ?>
                    <tr>
                        <td data-label="When" class="nowrap"><?= e(date('M j, Y g:i:s A', strtotime($l['changed_at']))) ?></td>
                        <td data-label="Student"><?= e($l['id_number'] . ' ' . $l['last_name']) ?></td>
                        <td data-label="Subject"><?= e($l['code']) ?></td>
                        <td data-label="Field"><?= $l['field'] === 'gcompl' ? 'GCompl' : 'Grade' ?></td>
                        <td data-label="Old" class="num"><?= $l['old_value'] === null ? '—' : e(fmt_grade($l['old_value'])) ?></td>
                        <td data-label="New" class="num"><?= $l['new_value'] === null ? '—' : e(fmt_grade($l['new_value'])) ?></td>
                        <td data-label="By"><?= e($l['admin_name']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php elseif (!$enrollmentId && $section !== ''): ?>
    <section class="card reveal"><p class="muted empty-state">Students in <?= e($section) ?> have no subjects loaded yet. Open <a href="enrollment.php">Enrollment</a> and use “Load subjects from prospectus”.</p></section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>