<?php
/**
 * Student Dashboard
 *  - Navy band: greeting + the student's details + the 8-semester degree path
 *    (finished terms show GPA, the active term is highlighted, future terms
 *    are open). This is the one animated moment of the page.
 *  - Current (ACTIVE) term shown like the registrar's COR, with a summary
 *    column: GPA, units, grades posted, best grade, print / PDF.
 */
require_once __DIR__ . '/_student.php';
require_once __DIR__ . '/../includes/cor_sheet.php';

/* ------------------------------------------------------------------
 * Current (active) term
 * ------------------------------------------------------------------ */
$current = null;
foreach ($enrollments as $en) {
    if ($en['school_year'] === $active['school_year'] && (int)$en['semester'] === $active['semester']) {
        $current = $en;
    }
}
$rows   = $current ? enrollment_subjects((int)$current['id']) : [];
$gpa    = compute_gpa($rows);
$units  = total_units($rows);
$total  = count($rows);
$graded = count(array_filter($rows, fn($r) => effective_grade($r) !== null));

$best = null;
foreach ($rows as $r) {
    $g = effective_grade($r);
    if ($g !== null && ($best === null || $g < effective_grade($best))) {
        $best = $r;
    }
}

/* ------------------------------------------------------------------
 * Degree path: 4 years × 2 semesters. If a term was taken more than
 * once, the latest enrollment wins.
 * ------------------------------------------------------------------ */
$slots = [];
for ($y = 1; $y <= 4; $y++) {
    for ($s = 1; $s <= 2; $s++) {
        $slots["$y-$s"] = ['year' => $y, 'sem' => $s, 'en' => null, 'gpa' => null, 'units' => 0.0, 'state' => 'upcoming'];
    }
}
foreach ($enrollments as $en) {              // oldest → newest
    $key = (int)$en['year_level'] . '-' . (int)$en['semester'];
    if (!isset($slots[$key])) continue;
    $termRows = enrollment_subjects((int)$en['id']);
    $slots[$key]['en']    = $en;
    $slots[$key]['gpa']   = compute_gpa($termRows);
    $slots[$key]['units'] = total_units($termRows);
    $isActive = $en['school_year'] === $active['school_year'] && (int)$en['semester'] === $active['semester'];
    $slots[$key]['state'] = $isActive ? 'now' : 'done';
}
// Position of the "now" marker (or the last finished term)
$position = 0;
$i = 0;
foreach ($slots as $slot) {
    $i++;
    if ($slot['state'] !== 'upcoming') $position = $i;
}
$finishedUnits = array_sum(array_map(fn($s) => $s['state'] === 'done' ? $s['units'] : 0, $slots));

/** Plain-language standing for a GPA on the 1.0 (best) – 5.0 scale. */
function standing(?float $g): string
{
    if ($g === null) return 'No grades yet';
    if ($g <= 1.5) return 'Excellent';
    if ($g <= 2.0) return 'Very good';
    if ($g <= 2.5) return 'Good';
    if ($g <= 3.0) return 'Satisfactory';
    if ($g < 5.0)  return 'Conditional';
    return 'Failed';
}

$hour = (int)date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$firstName = ucwords(strtolower($student['first_name']));

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>

<div class="sx">

    <!-- ================= Navy band: greeting + degree path ================= -->
    <section class="sx-band ax-band sx-anim-band" style="--pos:<?= $position ?>">
        <img class="sx-seal" src="../assets/img/logo.png" alt="">
        <?= band_decor() ?>

        <div class="sx-hello">
            <h2 aria-label="<?= e($greeting . ', ' . $firstName . '.') ?>"><?= anim_words($greeting . ', ' . $firstName . '.') ?></h2>
            <dl class="sx-facts">
                <div><dt>ID number</dt><dd><?= e($student['id_number']) ?></dd></div>
                <div><dt>Program</dt><dd><?= e($student['print_label']) ?></dd></div>
                <div><dt>Year</dt><dd><?= e(year_label((int)$student['year_level'])) ?></dd></div>
                <div><dt>Section</dt><dd><?= e($student['section']) ?></dd></div>
            </dl>
        </div>

        <div class="sx-path" aria-label="Degree path">
            <div class="sx-path-head">
                <h3>Your four years</h3>
                <p><?php if ($position): ?>Term <?= $position ?> of 8<?php if ($finishedUnits > 0): ?>, <?= e(fmt_units($finishedUnits)) ?> units completed before this term<?php endif; ?><?php else: ?>Your terms appear here once you are enrolled<?php endif; ?></p>
            </div>

            <ol class="sx-track">
                <?php $n = 0; foreach ($slots as $slot): $n++;
                    $label = $slot['sem'] === 1 ? '1st sem' : '2nd sem';
                    $tag = $slot['en'] ? 'a' : 'div';
                    $href = $slot['en'] ? ' href="history.php#term-' . (int)$slot['en']['id'] . '"' : ''; ?>
                    <?php if ($slot['sem'] === 1): ?>
                        <li class="sx-year"><span><?= e(year_label($slot['year'])) ?></span><ol>
                    <?php endif; ?>
                    <li class="sx-term is-<?= e($slot['state']) ?>" style="--n:<?= $n ?>">
                        <<?= $tag ?> class="sx-term-in"<?= $href ?>>
                            <span class="sx-sem"><?= e($label) ?></span>
                            <?php if ($slot['state'] === 'upcoming'): ?>
                                <span class="sx-gpa sx-gpa-empty">—</span>
                                <span class="sx-meta">Upcoming</span>
                            <?php else: ?>
                                <span class="sx-gpa"><?= e(fmt_gpa($slot['gpa'])) ?></span>
                                <span class="sx-meta"><?= $slot['state'] === 'now' ? 'Now' : 'SY ' . e($slot['en']['school_year']) ?></span>
                            <?php endif; ?>
                        </<?= $tag ?>>
                    </li>
                    <?php if ($slot['sem'] === 2): ?>
                        </ol></li>
                    <?php endif; ?>
                <?php endforeach; ?>
            </ol>
        </div>
    </section>

    <!-- ================= This term ================= -->
    <div class="sx-term-area">
        <section class="sx-report ax-anim" data-ax-observe>
            <header class="sx-report-head">
                <h2>This term</h2>
                <p>SY <?= e($active['school_year']) ?>, <?= e(semester_label($active['semester'])) ?></p>
            </header>
            <?php if (!$current): ?>
                <div class="sx-empty">
                    <p><strong>You are not enrolled in this term yet.</strong></p>
                    <p>Your grades will show here once the registrar enrolls you for SY <?= e($active['school_year']) ?>, <?= e(semester_label($active['semester'])) ?>. Earlier terms are in <a href="history.php">Grade History</a>.</p>
                </div>
            <?php else: ?>
                <?php render_cor_sheet($student, $current, $rows); ?>
            <?php endif; ?>
        </section>

        <aside class="sx-summary ax-anim" data-ax-observe>
            <div class="sx-gpa-block">
                <span>Semester GPA</span>
                <strong <?= $gpa !== null ? 'data-count="' . e(fmt_gpa($gpa)) . '" data-decimals="2"' : '' ?>><?= e(fmt_gpa($gpa)) ?></strong>
                <em><?= e(standing($gpa)) ?></em>
                <small>1.0 is the highest grade. Only posted grades are counted.</small>
            </div>

            <dl class="sx-list">
                <div><dt>Units enrolled</dt><dd><?= e(fmt_units($units)) ?></dd></div>
                <div><dt>Grades posted</dt><dd><?= $graded ?> of <?= $total ?></dd></div>
                <div>
                    <dt>Best grade</dt>
                    <dd><?php if ($best): ?><?= e(fmt_grade(effective_grade($best))) ?> <small><?= e($best['code']) ?></small><?php else: ?>—<?php endif; ?></dd>
                </div>
            </dl>
            <?php if ($total): ?>
                <div class="sx-posted" role="img" aria-label="<?= $graded ?> of <?= $total ?> grades posted">
                    <?php for ($k = 0; $k < $total; $k++): ?><span class="<?= $k < $graded ? 'on' : '' ?>" style="--i:<?= $k ?>"></span><?php endfor; ?>
                </div>
            <?php endif; ?>

            <a class="sx-pw-link" href="change_password.php">
                <i class="fa-solid fa-key" aria-hidden="true"></i>
                <span><strong>Change password</strong><small>Use your own password instead of your last name.</small></span>
                <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
            </a>

            <?php if ($enrollments): ?>
                <form action="print.php" method="get" target="_blank" class="sx-print">
                    <label for="sxTerm">Report of Grades</label>
                    <select name="enrollment" id="sxTerm">
                        <?php foreach (array_reverse($enrollments) as $en):
                            $isActive = $en['school_year'] === $active['school_year'] && (int)$en['semester'] === $active['semester']; ?>
                            <option value="<?= (int)$en['id'] ?>" <?= $isActive ? 'selected' : '' ?>>
                                <?= e(year_label((int)$en['year_level']) . ', ' . semester_label((int)$en['semester']) . ' (SY ' . $en['school_year'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="hidden" name="auto" value="1">
                    <button type="submit" class="sx-btn sx-btn-main"><i class="fa-solid fa-print"></i> Print report</button>
                    <button type="submit" class="sx-btn" formaction="pdf.php" formtarget="_self"><i class="fa-solid fa-file-arrow-down"></i> Download PDF</button>
                </form>
            <?php endif; ?>
        </aside>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>