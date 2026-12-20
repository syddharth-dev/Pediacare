<?php

declare(strict_types=1);

// Expects: $appointment, $userId, $role, $canComplete, $csrfToken, $returnTo.
$changeable = \Pediacare\Services\AppointmentService::canChange($appointment, $userId, $role);

?>
<?php if ($changeable): ?>
    <div class="appointment-actions">
        <?php if ($canComplete): ?>
            <a href="<?= e('/children/' . $appointment['child_id'] . '/visits/new?appointment=' . $appointment['id']) ?>">Record visit<span class="visually-hidden"> for <?= e($appointment['child_name']) ?></span></a>
        <?php endif; ?>
        <form method="post" action="<?= e('/appointments/' . $appointment['id'] . '/status') ?>" class="inline-form">
            <?= csrf_field($csrfToken) ?>
            <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
            <label class="visually-hidden" for="<?= e('status-' . $appointment['id']) ?>">Change status for <?= e($appointment['child_name']) ?></label>
            <select id="<?= e('status-' . $appointment['id']) ?>" name="status" required>
                <option value="">Change status…</option>
                <option value="NO_SHOW">No-show</option>
                <option value="CANCELLED">Cancelled</option>
            </select>
            <button type="submit">Save</button>
        </form>
    </div>
<?php elseif ($appointment['visit_id'] !== null): ?>
    <a href="<?= e('/children/' . $appointment['child_id'] . '?tab=visits') ?>">View visit</a>
<?php endif; ?>
