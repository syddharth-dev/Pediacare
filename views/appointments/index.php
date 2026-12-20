<?php

declare(strict_types=1);

?>
<section class="account-card" aria-labelledby="appointment-filter-heading">
    <h2 id="appointment-filter-heading">Find appointments</h2>
    <?php if ($error !== null): ?><div class="notice notice-error" role="alert"><p><?= e($error) ?></p></div><?php endif; ?>
    <form method="get" action="/appointments" class="auth-form child-form">
        <div class="child-fields">
            <div><label for="date">Date</label><input id="date" name="date" type="date" value="<?= e($values['date']) ?>"></div>
            <div><label for="doctor_id">Doctor</label><select id="doctor_id" name="doctor_id"><option value="">All doctors</option>
                <?php foreach ($doctors as $doctor): ?><option value="<?= e($doctor['id']) ?>"<?= $values['doctor_id'] === (string) $doctor['id'] ? ' selected' : '' ?>><?= e($doctor['name']) ?></option><?php endforeach; ?>
            </select></div>
            <div><label for="status">Status</label><select id="status" name="status"><option value="">All statuses</option>
                <?php foreach ($statuses as $value => $label): ?><option value="<?= e($value) ?>"<?= $values['status'] === $value ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
            </select></div>
        </div>
        <div class="form-actions"><a href="/appointments">Today</a><button type="submit">Show appointments</button></div>
    </form>
</section>
<?php if ($results !== null): ?>
<section class="account-card profile-records" aria-labelledby="appointment-list-heading">
    <h2 id="appointment-list-heading">Appointments on <?= e($results['filters']['date']) ?></h2>
    <p>To book an appointment, open the child’s record and choose the Appointments tab. Missed appointments can be found by choosing the No-show status.</p>
    <?php if ($results['total'] === 0): ?>
        <p>No appointments match these filters.</p>
    <?php else: ?>
        <p>Showing <?= e($results['from']) ?>–<?= e($results['to']) ?> of <?= e($results['total']) ?>.</p>
        <div class="child-table-wrap" role="region" aria-label="Appointments" tabindex="0">
            <table class="child-table">
                <thead><tr><th scope="col">Time</th><th scope="col">Child</th><th scope="col">Doctor</th><th scope="col">Reason</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($results['appointments'] as $appointment): ?>
                    <tr>
                        <td><time datetime="<?= e(str_replace(' ', 'T', $appointment['scheduled_at'])) ?>"><?= e(substr($appointment['scheduled_at'], 11, 5)) ?></time></td>
                        <td><a href="<?= e('/children/' . $appointment['child_id'] . '?tab=appointments') ?>"><?= e($appointment['child_name']) ?></a><br><small><?= e($appointment['record_no']) ?></small></td>
                        <td><?= e($appointment['doctor_name']) ?></td>
                        <td><?= e($appointment['reason']) ?></td>
                        <td><span class="status-badge appointment-<?= e(strtolower($appointment['status'])) ?>"><?= e($statuses[$appointment['status']]) ?></span></td>
                        <td><?php $view->partial('appointments/actions', compact('appointment', 'userId', 'role', 'canComplete', 'csrfToken', 'returnTo')); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <nav class="child-pagination" aria-label="Appointment pages">
            <?php if ($previousUrl !== null): ?><a href="<?= e($previousUrl) ?>" rel="prev">Previous</a><?php endif; ?>
            <span>Page <?= e($results['page']) ?> of <?= e($results['pages']) ?></span>
            <?php if ($nextUrl !== null): ?><a href="<?= e($nextUrl) ?>" rel="next">Next</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
<?php endif; ?>
