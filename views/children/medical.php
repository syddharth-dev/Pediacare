<?php

declare(strict_types=1);

$labels = ['FOOD' => 'Food', 'DRUG' => 'Drug', 'OTHER' => 'Other', 'MILD' => 'Mild', 'MODERATE' => 'Moderate',
    'SEVERE' => 'Severe', 'ACTIVE' => 'Active', 'RESOLVED' => 'Resolved'];
$columns = [
    'allergies' => ['allergen' => 'Allergen', 'allergy_type' => 'Type', 'severity' => 'Severity', 'reaction' => 'Reaction', 'noted_on' => 'Noted on'],
    'conditions' => ['name' => 'Condition or diagnosis', 'status' => 'Status', 'diagnosed_on' => 'Diagnosed on', 'notes' => 'Notes'],
    'medications' => ['medicine' => 'Medicine', 'dose' => 'Dose', 'frequency' => 'How often', 'start_date' => 'Start', 'end_date' => 'End', 'prescribed_by' => 'Prescribed by'],
];
$canAdd = $canManageMedical && $child['archived_at'] === null;

?>
<?php foreach ($medicalTypes as $type => $meta): ?>
    <section class="medical-section" aria-labelledby="<?= e($type . '-heading') ?>">
        <header class="care-section-header">
            <h3 id="<?= e($type . '-heading') ?>"><?= e($meta['label']) ?></h3>
            <?php if ($canAdd): ?><a class="profile-edit" href="<?= e('/children/' . $child['id'] . '/medical/' . $type . '/new') ?>">Add <?= e($meta['singular']) ?></a><?php endif; ?>
        </header>
        <?php if ($medical[$type] === []): ?>
            <p>No <?= e(strtolower($meta['label'])) ?> recorded.</p>
        <?php else: ?>
            <div class="child-table-wrap" role="region" aria-label="<?= e($meta['label']) ?>" tabindex="0">
                <table class="child-table">
                    <thead><tr>
                        <?php foreach ($columns[$type] as $label): ?><th scope="col"><?= e($label) ?></th><?php endforeach; ?>
                        <th scope="col">Recorded by</th><?php if ($canAdd): ?><th scope="col"><span class="visually-hidden">Actions</span></th><?php endif; ?>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($medical[$type] as $row): ?>
                        <tr>
                            <?php foreach (array_keys($columns[$type]) as $field): ?>
                                <td><?= e($row[$field] === null ? '—' : ($labels[$row[$field]] ?? $row[$field])) ?></td>
                            <?php endforeach; ?>
                            <td><?= e($row['recorded_by_name']) ?></td>
                            <?php if ($canAdd): ?><td><a href="<?= e('/children/' . $child['id'] . '/medical/' . $type . '/' . $row['id'] . '/edit') ?>">Edit<span class="visually-hidden"> <?= e($meta['singular']) ?></span></a></td><?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
<section class="medical-section" aria-labelledby="attachments-heading">
    <header class="care-section-header">
        <h3 id="attachments-heading">Attachments</h3>
        <?php if ($canAdd): ?><a class="profile-edit" href="<?= e('/children/' . $child['id'] . '/attachments/new') ?>">Upload attachment</a><?php endif; ?>
    </header>
    <?php if ($attachments === []): ?>
        <p>No attachments uploaded.</p>
    <?php else: ?>
        <div class="child-table-wrap" role="region" aria-label="Attachments" tabindex="0">
            <table class="child-table">
                <thead><tr><th scope="col">Title</th><th scope="col">Document date</th><th scope="col">File</th><th scope="col">Uploaded by</th><?php if ($canAdd): ?><th scope="col"><span class="visually-hidden">Actions</span></th><?php endif; ?></tr></thead>
                <tbody>
                <?php foreach ($attachments as $attachment): ?>
                    <tr>
                        <td><a href="<?= e('/children/' . $child['id'] . '/attachments/' . $attachment['id']) ?>"><?= e($attachment['title']) ?></a></td>
                        <td><?= e($attachment['document_date'] ?? '—') ?></td>
                        <td><?= e($attachment['original_name']) ?> (<?= e(number_format($attachment['size_bytes'] / 1024, 0)) ?> KB)</td>
                        <td><?= e($attachment['uploaded_by_name']) ?></td>
                        <?php if ($canAdd): ?><td>
                            <details class="deactivate-confirm"><summary>Archive<span class="visually-hidden"> <?= e($attachment['title']) ?></span></summary>
                                <form method="post" action="<?= e('/children/' . $child['id'] . '/attachments/' . $attachment['id'] . '/archive') ?>" class="auth-form child-form">
                                    <?= csrf_field($csrfToken) ?>
                                    <label class="duplicate-check"><input type="checkbox" name="confirm" value="1" required> Confirm archive. The file is kept.</label>
                                    <button type="submit">Archive attachment</button>
                                </form>
                            </details>
                        </td><?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
