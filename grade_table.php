<?php
/**
 * Renders the on-screen grades table used by the student dashboard and
 * grade history: Course No. | Descriptive Title | Units | Grade | Remarks,
 * followed by Total Units and GPA (animated counter).
 */
function render_grade_table(array $rows, string $emptyText = 'No subjects enrolled for this term yet.'): void
{
    if (!$rows) {
        echo '<p class="muted empty-state"><i class="fa-regular fa-folder-open"></i> ' . e($emptyText) . '</p>';
        return;
    }
    $gpa   = compute_gpa($rows);
    $units = total_units($rows);
    ?>
    <div class="table-wrap">
        <table class="table grade-table">
            <thead>
            <tr>
                <th>Course No.</th>
                <th>Descriptive Title</th>
                <th class="num">Units</th>
                <th class="num">Grade</th>
                <th>Remarks</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $i => $r):
                $g = effective_grade($r);
                $remarks = grade_remarks($g); ?>
                <tr class="row-fade" style="--i:<?= (int)$i ?>">
                    <td data-label="Course No." class="nowrap"><strong><?= e($r['code']) ?></strong></td>
                    <td data-label="Title"><?= e($r['title']) ?></td>
                    <td data-label="Units" class="num"><?= e(fmt_units($r['units'])) ?></td>
                    <td data-label="Grade" class="num grade-cell">
                        <?= $g === null ? '<span class="muted">—</span>' : e(fmt_grade($g)) ?>
                        <?php if (!empty($r['gcompl'])): ?>
                            <small class="muted" title="Completion grade">(orig. <?= e(fmt_grade($r['grade'])) ?>)</small>
                        <?php endif; ?>
                    </td>
                    <td data-label="Remarks"><span class="badge <?= e(remarks_class($remarks)) ?>"><?= e($remarks) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="term-summary">
        <div class="summary-pill">
            <span>Total Units</span>
            <strong data-count="<?= e(fmt_units($units)) ?>" data-decimals="0"><?= e(fmt_units($units)) ?></strong>
        </div>
        <div class="summary-pill gpa">
            <span>GPA</span>
            <?php if ($gpa === null): ?>
                <strong>—</strong>
            <?php else: ?>
                <strong data-count="<?= e(fmt_gpa($gpa)) ?>" data-decimals="2"><?= e(fmt_gpa($gpa)) ?></strong>
            <?php endif; ?>
        </div>
    </div>
    <?php
}
