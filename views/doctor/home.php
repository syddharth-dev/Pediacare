<?php

declare(strict_types=1);

?>
<section class="account-card profile-records doctor-panel" aria-labelledby="today-heading">
    <header class="care-section-header"><h2 id="today-heading">Today’s appointments</h2><a class="profile-edit" href="/appointments">All appointments</a></header>
    <p><time datetime="<?= e($home['today']) ?>"><?= e($home['today']) ?></time>. Scheduled appointments booked with you, in time order.</p>
    <?php if ($home['appointments'] === []): ?>
        <p>No appointments scheduled with you today.</p>
    <?php else: ?>
        <div class="child-table-wrap" role="region" aria-label="Today’s appointments" tabindex="0">
            <table class="child-table">
                <thead><tr><th scope="col">Time</th><th scope="col">Child</th><th scope="col">Reason</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                <?php foreach ($home['appointments'] as $appointment): ?>
                    <tr>
                        <td><time datetime="<?= e(str_replace(' ', 'T', $appointment['scheduled_at'])) ?>"><?= e(substr($appointment['scheduled_at'], 11, 5)) ?></time></td>
                        <td><a href="<?= e('/children/' . $appointment['child_id']) ?>"><?= e($appointment['child_name']) ?></a><br><small><?= e($appointment['record_no']) ?></small></td>
                        <td><?= e($appointment['reason']) ?></td>
                        <td><?php $view->partial('appointments/actions', ['appointment' => $appointment, 'userId' => $userId, 'role' => $role,
                            'canComplete' => true, 'csrfToken' => $csrfToken, 'returnTo' => '/appointments']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<section class="account-card profile-records doctor-panel" aria-labelledby="underweight-heading">
    <header class="care-section-header"><h2 id="underweight-heading">Underweight children</h2><a class="profile-edit" href="/reports/malnutrition">Malnutrition list</a></header>
    <p>Active children whose latest measurement is Underweight or Severely underweight (WHO weight-for-age). Most severe first<?= count($home['underweight']) === \Pediacare\Services\DoctorHomeService::UNDERWEIGHT_LIMIT ? '; showing the first ' . e(\Pediacare\Services\DoctorHomeService::UNDERWEIGHT_LIMIT) : '' ?>.</p>
    <?php if ($home['underweight'] === []): ?>
        <p>No children are currently flagged underweight.</p>
    <?php else: ?>
        <ul class="underweight-list">
            <?php foreach ($home['underweight'] as $child): ?>
                <li class="notice <?= e($child['alert']->severe ? 'notice-error underweight-alert-severe' : 'notice-warning') ?>">
                    <a href="<?= e('/children/' . $child['id'] . '?tab=growth') ?>"><?= e($child['child_name']) ?></a> (<?= e($child['record_no']) ?>):
                    <?= e($child['alert']->message()) ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<section class="account-card profile-records doctor-panel" aria-labelledby="referrals-heading">
    <header class="care-section-header"><h2 id="referrals-heading">Your recent referrals</h2><a class="profile-edit" href="/reports/referrals">Referral list</a></header>
    <?php if ($home['referrals'] === []): ?>
        <p>You have not recorded any referrals.</p>
    <?php else: ?>
        <div class="child-table-wrap" role="region" aria-label="Your recent referrals" tabindex="0">
            <table class="child-table">
                <thead><tr><th scope="col">Visit date</th><th scope="col">Child</th><th scope="col">Referred to</th><th scope="col">Reason</th></tr></thead>
                <tbody>
                <?php foreach ($home['referrals'] as $referral): ?>
                    <tr>
                        <td><?= e($referral['visit_date']) ?></td>
                        <td><a href="<?= e('/children/' . $referral['child_id'] . '?tab=visits') ?>"><?= e($referral['child_name']) ?></a></td>
                        <td><?= e($referral['referred_to']) ?></td>
                        <td><?= e($referral['reason']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
