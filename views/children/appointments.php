<?php

declare(strict_types=1);

$statuses = \Pediacare\Domain\Enums\AppointmentStatus::labels();
$returnTo = '/children/' . $child['id'] . '?tab=appointments';
$now = date('Y-m-d H:i:s');
$groups = ['Upcoming' => array_filter($appointments, static fn (array $a): bool => $a['status'] === 'SCHEDULED'),
    'Past and closed' => array_filter($appointments, static fn (array $a): bool => $a['status'] !== 'SCHEDULED')];

?>
<?php if ($appointments === []): ?>
    <p>No appointments booked.</p>
<?php endif; ?>
<?php foreach ($groups as $heading => $rows): if ($rows === []) { continue; } ?>
    <h3><?= e($heading) ?></h3>
    <div class="child-table-wrap" role="region" aria-label="<?= e($heading . ' appointments') ?>" tabindex="0">
        <table class="child-table">
            <thead><tr><th scope="col">Date and time</th><th scope="col">Doctor</th><th scope="col">Reason</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
            <tbody>
            <?php foreach ($heading === 'Upcoming' ? array_reverse($rows) : $rows as $appointment): ?>
                <tr>
                    <td><time datetime="<?= e(str_replace(' ', 'T', $appointment['scheduled_at'])) ?>"><?= e(substr($appointment['scheduled_at'], 0, 16)) ?></time><?= $appointment['status'] === 'SCHEDULED' && $appointment['scheduled_at'] < $now ? ' <small>(time passed)</small>' : '' ?></td>
                    <td><?= e($appointment['doctor_name']) ?></td>
                    <td><?= e($appointment['reason']) ?><?php if ($appointment['notes'] !== null): ?><br><small><?= e($appointment['notes']) ?></small><?php endif; ?></td>
                    <td><span class="status-badge appointment-<?= e(strtolower($appointment['status'])) ?>"><?= e($statuses[$appointment['status']]) ?></span></td>
                    <td><?php if ($child['archived_at'] === null) { $view->partial('appointments/actions', ['appointment' => $appointment,
                        'userId' => $userId, 'role' => $role, 'canComplete' => $canVisit, 'csrfToken' => $csrfToken, 'returnTo' => $returnTo]); } ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endforeach; ?>
