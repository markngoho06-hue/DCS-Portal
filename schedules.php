<?php
/**
 * Class Schedules per term: Time / Days / Room for each subject of a
 * School Year + Semester + Section (shown on the printed Report of Grades).
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$pdo     = db();
$courses = all_courses();
$active  = active_term();

$sy      = get('sy', $active['school_year']);
$sem     = (int)get('sem', (string)$active['semester']);
$course  = (int)get('course', (string)($courses[0]['id'] ?? 1));
$year    = (int)get('year', '1');
$section = normalize_upper(get('section'));

if ($section === '') {
    $section = section_list(course_code_by_id($course) ?: 'BSIT', max(1, min(4, $year)))[0];
}
$validSel = valid_school_year($sy) && in_array($sem, [1, 2], true) && $year >= 1 && $year <= 4 && valid_section($section);

if (is_post()) {
    verify_csrf();
    $sy      = post('sy');
    $sem     = (int)post('sem');
    $section = normalize_upper(post('section'));
    if (!valid_school_year($sy) || !in_array($sem, [1, 2], true) || !valid_section($section)) {
        flash('error', 'Invalid school year, semester or section.');
        redirect('schedules.php');
    }
    $times = $_POST['time'] ?? [];
    $days  = $_POST['days'] ?? [];
    $rooms = $_POST['room'] ?? [];
    $stmt = $pdo->prepare(
        'INSERT INTO class_schedules (subject_id, school_year, semester, section, time_slot, days, room)
         VALUES (?,?,?,?,?,?,?)
         ON DUPLICATE KEY UPDATE time_slot = VALUES(time_slot), days = VALUES(days), room = VALUES(room)'
    );
    $saved = 0;
    $bad   = 0;
    if (is_array($times)) {
        foreach ($times as $subjectId => $time) {
            $subjectId = (int)$subjectId;
            $time = trim((string)$time);
            $d    = normalize_upper((string)($days[$subjectId] ?? ''));
            $r    = normalize_upper((string)($rooms[$subjectId] ?? ''));
            if ($subjectId <= 0) continue;
            if (mb_strlen($time) > 30 || mb_strlen($d) > 15 || mb_strlen($r) > 30
                || ($time !== '' && !preg_match('/^([0-9: \-APMapm]+|TBA)$/i', $time))
                || ($d !== '' && !preg_match('/^[A-Z\/ ]+$/', $d))) {
                $bad++;
                continue;
            }
            $stmt->execute([$subjectId, $sy, $sem, $section, $time, $d, $r]);
            $saved++;
        }
    }
    flash($bad ? 'warning' : 'success', "Saved $saved schedule row(s)." . ($bad ? " $bad row(s) skipped (invalid time/days format)." : ''));
    redirect('schedules.php?' . http_build_query(['sy' => $sy, 'sem' => $sem, 'course' => (int)post('course'), 'year' => (int)post('year'), 'section' => $section]));
}

$rows = [];
if ($validSel) {
    // Fill in days/time automatically for any subject of this class that has none yet
    $pros = $pdo->prepare('SELECT id, code, title, units, sort_order FROM subjects WHERE course_id = ? AND year_level = ? AND semester = ?');
    $pros->execute([$course, $year, $sem]);
    ensure_class_schedule($sy, $sem, $section, $pros->fetchAll());

    $stmt = $pdo->prepare(
        'SELECT s.id, s.code, s.title, s.units, cs.time_slot, cs.days, cs.room
         FROM subjects s
         LEFT JOIN class_schedules cs
                ON cs.subject_id = s.id AND cs.school_year = ? AND cs.semester = ? AND cs.section = ?
         WHERE s.course_id = ?
           AND ( (s.year_level = ? AND s.semester = ?)
              OR s.id IN (SELECT g.subject_id FROM grades g JOIN enrollments e ON e.id = g.enrollment_id
                          WHERE e.school_year = ? AND e.semester = ? AND e.section = ?) )
         ORDER BY s.year_level, s.sort_order, s.code'
    );
    $stmt->execute([$sy, $sem, $section, $course, $year, $sem, $sy, $sem, $section]);
    $rows = $stmt->fetchAll();
}

$sections = $pdo->query(
    'SELECT section FROM enrollments UNION SELECT section FROM students ORDER BY section'
)->fetchAll(PDO::FETCH_COLUMN);
$schoolYears = $pdo->query('SELECT DISTINCT school_year FROM enrollments ORDER BY school_year DESC')->fetchAll(PDO::FETCH_COLUMN);
if (!in_array($active['school_year'], $schoolYears, true)) array_unshift($schoolYears, $active['school_year']);

$pageTitle = 'Class Schedules';
$activeNav = 'schedules';
require __DIR__ . '/../includes/header.php';
?>

<section class="card reveal">
    <div class="card-head"><h2><i class="fa-solid fa-filter"></i> Select Term &amp; Section</h2></div>
    <form method="get" class="filter-row">
        <label>School Year
            <input type="text" name="sy" value="<?= e($sy) ?>" pattern="\d{4}-\d{4}" list="syList" required placeholder="2025-2026">
        </label>
        <label>Semester
            <select name="sem">
                <option value="1" <?= $sem === 1 ? 'selected' : '' ?>>1st</option>
                <option value="2" <?= $sem === 2 ? 'selected' : '' ?>>2nd</option>
            </select>
        </label>
        <label>Course
            <select name="course" data-section-course>
                <?php foreach ($courses as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" data-prefix="<?= e(section_prefix($c['code'])) ?>" <?= $course === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['code']) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Year Level
            <select name="year" data-section-year>
                <?php for ($y = 1; $y <= 4; $y++): ?>
                    <option value="<?= $y ?>" <?= $year === $y ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </label>
        <label>Section
            <select name="section" required data-section-select data-current="<?= e($section) ?>">
                <?= section_options(course_code_by_id($course) ?: 'BSIT', $year, $section) ?>
            </select>
        </label>
        <div class="filter-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-arrow-right"></i> Load</button></div>
    </form>
    <datalist id="syList"><?php foreach ($schoolYears as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
    <datalist id="sectionList"><?php foreach ($sections as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
</section>

<?php if ($validSel): ?>
<section class="card reveal">
    <div class="card-head">
        <h2><i class="fa-solid fa-calendar-days"></i> <?= e($section) ?> · SY <?= e($sy) ?> · <?= e(semester_label($sem)) ?></h2>
    </div>
    <?php if (!$rows): ?>
        <p class="muted">No subjects found for this course / year level / semester.</p>
    <?php else: ?>
        <p class="muted small">Days and time were filled in automatically where they were missing. Change any of them and click Save. Time example: <code>7:00-8:30</code> · Days example: <code>MW</code>, <code>TTH</code>, <code>FRI</code> · Room example: <code>CL 1</code></p>
        <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="sy" value="<?= e($sy) ?>">
            <input type="hidden" name="sem" value="<?= $sem ?>">
            <input type="hidden" name="course" value="<?= $course ?>">
            <input type="hidden" name="year" value="<?= $year ?>">
            <input type="hidden" name="section" value="<?= e($section) ?>">
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Course No.</th><th>Descriptive Title</th><th>Time</th><th>Days</th><th>Room</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $i => $r): $sid = (int)$r['id']; ?>
                        <tr class="row-fade" style="--i:<?= $i ?>">
                            <td data-label="Course No." class="nowrap"><strong><?= e($r['code']) ?></strong></td>
                            <td data-label="Title"><?= e($r['title']) ?></td>
                            <td data-label="Time"><input class="input-sm" type="text" name="time[<?= $sid ?>]" value="<?= e($r['time_slot'] ?? '') ?>" maxlength="30" placeholder="7:00-8:30"></td>
                            <td data-label="Days"><input class="input-sm upper" type="text" name="days[<?= $sid ?>]" value="<?= e($r['days'] ?? '') ?>" maxlength="15" placeholder="MW"></td>
                            <td data-label="Room"><input class="input-sm upper" type="text" name="room[<?= $sid ?>]" value="<?= e($r['room'] ?? '') ?>" maxlength="30" placeholder="CL 1"></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="form-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk"></i> Save Schedules</button></div>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
