<?php

declare(strict_types=1);

$back = '/children/' . $child['id'] . '?tab=medical';
$select = static function (string $name, string $label, array $options, string $current): void {
    ?><div><label for="<?= e($name) ?>"><?= e($label) ?> (required)</label><select id="<?= e($name) ?>" name="<?= e($name) ?>" required><?php
    foreach ($options as $value => $text): ?><option value="<?= e($value) ?>"<?= $current === $value ? ' selected' : '' ?>><?= e($text) ?></option><?php endforeach;
    ?></select></div><?php
};
$input = static function (string $name, string $label, string $current, bool $required, int $max = 255, string $type = 'text', ?string $min = null, ?string $maxDate = null): void {
    ?><div><label for="<?= e($name) ?>"><?= e($label) ?> (<?= $required ? 'required' : 'optional' ?>)</label><input id="<?= e($name) ?>" name="<?= e($name) ?>" type="<?= e($type) ?>"<?= $type === 'text' ? ' maxlength="' . e($max) . '"' : '' ?><?= $min !== null ? ' min="' . e($min) . '"' : '' ?><?= $maxDate !== null ? ' max="' . e($maxDate) . '"' : '' ?> value="<?= e($current) ?>" autocomplete="off"<?= $required ? ' required' : '' ?>></div><?php
};
$textarea = static function (string $name, string $label, string $current): void {
    ?><div><label for="<?= e($name) ?>"><?= e($label) ?> (optional)</label><textarea id="<?= e($name) ?>" name="<?= e($name) ?>" rows="3" maxlength="65535" autocomplete="off"><?= e($current) ?></textarea></div><?php
};

?>
<p><a href="<?= e($back) ?>">Back to medical records</a></p>
<section class="account-card clinical-panel" aria-labelledby="medical-heading">
    <h2 id="medical-heading"><?= e(($entry === null ? 'Add ' : 'Edit ') . $singular) ?> for <?= e($child['full_name']) ?></h2>
    <p>Record number: <?= e($child['record_no']) ?>. Required fields are marked “required”.</p>
    <?php if ($error !== null): ?><div id="child-error" class="notice notice-error" role="alert" tabindex="-1"><p><?= e($error) ?></p></div><?php endif; ?>
    <form method="post" action="<?= e($action) ?>" class="auth-form child-form">
        <?= csrf_field($csrfToken) ?>
        <div class="child-fields">
        <?php if ($type === 'allergies'):
            $input('allergen', 'Allergen', $values['allergen'], true);
            $select('allergy_type', 'Type', $allergyTypes, $values['allergy_type']);
            $select('severity', 'Severity', $severities, $values['severity']);
            $input('noted_on', 'Date noted', $values['noted_on'], false, 0, 'date', $child['date_of_birth'], $today);
            $textarea('reaction', 'Reaction', $values['reaction']);
        elseif ($type === 'conditions'):
            $input('name', 'Condition or diagnosis', $values['name'], true);
            $select('status', 'Status', $conditionStatuses, $values['status']);
            $input('diagnosed_on', 'Date diagnosed', $values['diagnosed_on'], false, 0, 'date', $child['date_of_birth'], $today);
            $textarea('notes', 'Notes', $values['notes']);
        else:
            $input('medicine', 'Medicine', $values['medicine'], true);
            $input('dose', 'Dose, including unit', $values['dose'], true, 100);
            $input('frequency', 'How often', $values['frequency'], true, 100);
            $input('start_date', 'Start date', $values['start_date'], true, 0, 'date', $child['date_of_birth']);
            $input('end_date', 'End date', $values['end_date'], false, 0, 'date', $child['date_of_birth']);
            $input('prescribed_by', 'Prescribed by', $values['prescribed_by'], false);
        endif; ?>
        </div>
        <div class="form-actions"><a href="<?= e($back) ?>">Cancel</a><button type="submit"><?= e($entry === null ? 'Save ' . $singular : 'Save changes') ?></button></div>
    </form>
</section>
<?php if ($archiveAction !== null): ?>
<section class="account-card profile-records record-status" aria-label="Archive entry">
    <details class="deactivate-confirm">
        <summary>Archive this <?= e($singular) ?></summary>
        <p>Archiving hides this entry from the child’s medical records. It is kept in the database and the audit log.</p>
        <form method="post" action="<?= e($archiveAction) ?>" class="auth-form child-form">
            <?= csrf_field($csrfToken) ?>
            <label class="duplicate-check" for="archive-confirm"><input type="checkbox" id="archive-confirm" name="confirm" value="1" required> Confirm archive of this <?= e($singular) ?>.</label>
            <button type="submit">Archive <?= e($singular) ?></button>
        </form>
    </details>
</section>
<?php endif; ?>
