<?php
/**
 * On-screen "Report of Grades" sheet laid out like the registrar's COR.
 * Columns: Course No. | Section | Descriptive Title | Time | Days | Room |
 *          Grade | Units  (+ Remarks on the dashboard)
 *
 * @param array  $student  student row incl. print_label (course label)
 * @param array  $en       enrollment row (school_year, semester, year_level, section, id)
 * @param array  $rows     enrollment_subjects() result
 * @param string $base     relative path to site root ('../' from /student)
 * @param bool   $paper    true = exact COR on "bond paper" (no Remarks column,
 *                         with the Certified by footer) – used by Grade History
 */
function render_cor_sheet(array $student, array $en, array $rows, string $base = '../', bool $paper = false): void
{
    $gpa   = compute_gpa($rows);
    $units = total_units($rows);
    $cols  = $paper ? 8 : 9;
    ?>
    <div class="cor-sheet<?= $paper ? ' cor-paper' : '' ?>">
        <!-- Header -->
        <header class="cor-head">
            <img src="<?= e($base) ?>assets/img/logo.png" alt="NEMSU seal" class="cor-logo">
            <div class="cor-head-text">
                <div class="cor-univ">NORTH EASTERN MINDANAO STATE UNIVERSITY</div>
                <div class="cor-i">Cantilan Campus</div>
                <div class="cor-i">Cantilan, Surigao del Sur</div>
                <div class="cor-title">Report of Grades</div>
                <div>SY: <?= e($en['school_year']) ?> Term : <?= (int)$en['semester'] ?></div>
            </div>
        </header>

        <!-- Student info -->
        <div class="cor-scroll">
            <table class="cor-info">
                <thead>
                <tr><th>IDNO</th><th>Last Name</th><th>First Name</th><th>Middle Name</th><th>Sex</th></tr>
                </thead>
                <tbody>
                <tr>
                    <td><?= e($student['id_number']) ?></td>
                    <td><?= e(normalize_upper($student['last_name'])) ?></td>
                    <td><?= e(normalize_upper($student['first_name'])) ?></td>
                    <td><?= e(normalize_upper($student['middle_name'])) ?></td>
                    <td><?= e($student['sex']) ?></td>
                </tr>
                </tbody>
            </table>
        </div>
        <div class="cor-meta">
            <span>Course : <b><?= e($student['print_label']) ?></b></span>
            <span>Year Level : <b><?= (int)$en['year_level'] ?></b></span>
            <span>GPA : <b class="cor-gpa" <?= $gpa !== null ? 'data-count="' . e(fmt_gpa($gpa)) . '" data-decimals="2"' : '' ?>><?= e($gpa === null ? '—' : fmt_gpa($gpa)) ?></b></span>
        </div>

        <!-- Grades -->
        <div class="cor-scroll">
            <table class="cor-grades">
                <thead>
                <tr>
                    <th>Course No.</th><th>Section</th><th>Descriptive Title</th><th>Time</th><th>Days</th><th>Room</th>
                    <th class="c">Grade</th><th class="c">Units</th><?php if (!$paper): ?><th class="cor-rem-h">Remarks</th><?php endif; ?>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $i => $r):
                    $g = effective_grade($r);
                    $remarks = grade_remarks($g); ?>
                    <tr style="--i:<?= (int)$i ?>">
                        <td class="nowrap"><?= e($r['code']) ?></td>
                        <td><?= e($r['section']) ?></td>
                        <td class="cor-desc"><?= e($r['title']) ?></td>
                        <td class="nowrap"><?= e($r['time_slot'] ?? '') ?></td>
                        <td><?= e($r['days'] ?? '') ?></td>
                        <td><?= e($r['room'] ?? '') ?></td>
                        <td class="c cor-grade"><?= $g === null ? '<span class="muted">—</span>' : e(fmt_grade($g)) ?></td>
                        <td class="c"><?= e(number_format((float)$r['units'], 1)) ?></td>
                        <?php if (!$paper): ?><td class="cor-rem"><span class="badge <?= e(remarks_class($remarks)) ?>"><?= e($remarks) ?></span></td><?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$rows): ?>
                    <tr><td colspan="<?= $cols ?>" class="c muted">No subjects enrolled for this term yet.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($paper): ?>
            <div class="cor-total cor-total-paper">Total Units : <?= e(fmt_units($units)) ?></div>
            <div class="cor-cert">
                <div>Certified by : <span class="cor-signatory"><?= e(setting('registrar_name', 'REGISTRAR NAME')) ?><?php $t = setting('registrar_title', ''); echo $t !== '' ? ', ' . e($t) : ''; ?></span></div>
                <div class="cor-position"><?= e(setting('registrar_position', 'Registrar III')) ?></div>
            </div>
        <?php else: ?>
            <div class="cor-foot">
                <div class="btn-row">
                    <a class="btn btn-outline btn-sm" target="_blank" href="print.php?enrollment=<?= (int)$en['id'] ?>&amp;auto=1">
                        <i class="fa-solid fa-print"></i> Print
                    </a>
                    <a class="btn btn-outline btn-sm" href="pdf.php?enrollment=<?= (int)$en['id'] ?>" download>
                        <i class="fa-solid fa-file-pdf"></i> Download PDF
                    </a>
                </div>
                <div class="cor-total">Total Units : <b data-count="<?= e(fmt_units($units)) ?>"><?= e(fmt_units($units)) ?></b></div>
            </div>
        <?php endif; ?>
    </div>
    <?php
}