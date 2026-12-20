<?php

declare(strict_types=1);

$back = '/children/' . $child['id'] . '?tab=appointments';

?>
<p><a href="<?= e($back) ?>">Back to appointments</a></p>
<section class="account-card clinical-panel" aria-labelledby="book-heading">
    <h2 id="book-heading">Book appointment for <?= e($child['full_name']) ?></h2>
    <p>Record number: <?= e($child['record_no']) ?>. Required fields are marked “required”.</p>
    <?php if ($error !== null): ?><div id="child-error" class="notice notice-error" role="alert" tabindex="-1"><p><?= e($error) ?></p></div><?php endif; ?>
    <?php if ($doctors === []): ?>
        <div class="notice notice-warning"><p>No active doctor accounts. An Admin can give an account the Doctor role in Manage users.</p></div>
    <?php else: ?>
    <form method="post" action="<?= e('/children/' . $child['id'] . '/appointments') ?>" class="auth-form child-form">
        <?= csrf_field($csrfToken) ?>
        <div class="child-fields">
            <div><label for="doctor_id">Doctor (required)</label><select id="doctor_id" name="doctor_id" required><option value="">Choose a doctor</option>
                <?php foreach ($doctors as $doctor): ?><option value="<?= e($doctor['id']) ?>"<?= $values['doctor_id'] === (string) $doctor['id'] ? ' selected' : '' ?>><?= e($doctor['name']) ?></option><?php endforeach; ?>
            </select></div>
            <div><label for="scheduled_date">Date (required)</label><input id="scheduled_date" name="scheduled_date" type="date" min="<?= e($today) ?>" value="<?= e($values['scheduled_date']) ?>" required></div>
            <div><label for="scheduled_time">Time (required)</label><input id="scheduled_time" name="scheduled_time" type="time" value="<?= e($values['scheduled_time']) ?>" required></div>
            <div><label for="reason">Reason (required)</label><input id="reason" name="reason" maxlength="255" value="<?= e($values['reason']) ?>" autocomplete="off" required></div>
            <div><label for="notes">Notes (optional)</label><textarea id="notes" name="notes" rows="3" maxlength="65535" autocomplete="off"><?= e($values['notes']) ?></textarea></div>
        </div>
        <div class="form-actions"><a href="<?= e($back) ?>">Cancel</a><button type="submit">Book appointment</button></div>
    </form>
    <?php endif; ?>
</section>
