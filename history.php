<?php
/**
 * Grade History: every term the student was enrolled in, grouped
 * School Year → Semester, each as a collapsible accordion card that
 * shows the term exactly like the COR on bond paper.
 * The filter dropdown (School Year + Semester) filters on the client.
 */
require_once __DIR__ . '/_student.php';
require_once __DIR__ . '/../includes/cor_sheet.php';

// Build the term list (newest first) with subjects and GPA
$terms = [];
foreach (array_reverse($enrollments) as $en) {
    $rows = enrollment_subjects((int)$en['id']);
    $terms[] = [
        'en'     => $en,
        'rows'   => $rows,
        'gpa'    => compute_gpa($rows),
        'units'  => total_units($rows),
        'key'    => $en['school_year'] . '|' . $en['semester'],
        'active' => $en['school_year'] === $active['school_year'] && (int)$en['semester'] === $active['semester'],
    ];
}
$schoolYears = array_values(array_unique(array_map(fn($t) => $t['en']['school_year'], $terms)));

$pageTitle = 'Grade History';
$activeNav = 'history';
require __DIR__ . '/../includes/header.php';
?>

<section class="card reveal">
    <div class="card-head">
        <h2><i class="fa-solid fa-filter"></i> Filter Terms</h2>
    </div>
    <div class="filter-row">
        <label>School Year
            <select id="filterSy" data-history-filter>
                <option value="">All School Years</option>
                <?php foreach ($schoolYears as $sy): ?>
                    <option value="<?= e($sy) ?>">SY <?= e($sy) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label>Semester
            <select id="filterSem" data-history-filter>
                <option value="">Both Semesters</option>
                <option value="1">1st Semester</option>
                <option value="2">2nd Semester</option>
            </select>
        </label>
    </div>
</section>

<?php if (!$terms): ?>
    <section class="card reveal"><p class="muted empty-state">No grade records yet.</p></section>
<?php endif; ?>

<?php
$lastSy = null;
foreach ($terms as $i => $t):
    $en = $t['en'];
    if ($en['school_year'] !== $lastSy):
        $lastSy = $en['school_year']; ?>
        <h3 class="sy-heading reveal" data-sy="<?= e($en['school_year']) ?>"><i class="fa-solid fa-calendar"></i> School Year <?= e($en['school_year']) ?></h3>
    <?php endif; ?>
    <article id="term-<?= (int)$en['id'] ?>" class="accordion card reveal <?= $i === 0 ? 'open' : '' ?>"
             data-sy="<?= e($en['school_year']) ?>" data-sem="<?= (int)$en['semester'] ?>">
        <button class="accordion-head" type="button" aria-expanded="<?= $i === 0 ? 'true' : 'false' ?>">
            <span class="acc-title">
                <strong><?= e(year_label((int)$en['year_level']) . ' – ' . semester_label((int)$en['semester'])) ?></strong>
                <small>SY <?= e($en['school_year']) ?> · Section <?= e($en['section']) ?></small>
            </span>
            <?php if ($t['active']): ?><span class="chip chip-live">Current</span><?php endif; ?>
            <span class="acc-meta">
                <span><?= e(fmt_units($t['units'])) ?> units</span>
                <span class="acc-gpa">GPA <?= e(fmt_gpa($t['gpa'])) ?></span>
            </span>
            <i class="fa-solid fa-chevron-down acc-icon"></i>
        </button>
        <div class="accordion-body">
            <div class="accordion-inner">
                <div class="paper-desk">
                    <?php render_cor_sheet($student, $en, $t['rows'], '../', true); ?>
                </div>
                <div class="paper-actions">
                    <a class="btn btn-outline btn-sm" href="pdf.php?enrollment=<?= (int)$en['id'] ?>" download>
                        <i class="fa-solid fa-file-pdf"></i> Download PDF
                    </a>
                    <a class="btn btn-primary btn-sm" target="_blank" href="print.php?enrollment=<?= (int)$en['id'] ?>&amp;auto=1">
                        <i class="fa-solid fa-print"></i> Print this term
                    </a>
                </div>
            </div>
        </div>
    </article>
<?php endforeach; ?>

<p class="muted empty-state" id="historyEmpty" hidden>No terms match the selected filter.</p>

<?php require __DIR__ . '/_print_picker.php'; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>       