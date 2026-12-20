<?php

declare(strict_types=1);

// Spec 003 §3.1: plain descriptions of what each page is for.
$shortcutDescriptions = [
    '/doctor' => 'Your appointments today, underweight children and your recent referrals.',
    '/children' => 'Search by name, record number or guardian, then open the full record.',
    '/children/new' => 'Start a record for a child under five years old.',
    '/appointments' => 'See who is booked with which doctor, and mark cancellations or no-shows.',
    '/reports/referrals' => 'Visits where a child was sent to a hospital or another clinic.',
    '/immunizations/defaulters' => 'Children who have missed a vaccine dose, filtered by purok.',
    '/reports/malnutrition' => 'Children whose latest measurement is outside the normal WHO range.',
    '/reports/nutrition' => 'OPT Plus–style counts of nutritional status for a chosen month.',
    '/reports/immunization' => 'Doses given each month and fully immunized children.',
    '/admin/users' => 'Add staff accounts, change roles and turn off old accounts.',
    '/admin/puroks' => 'The puroks and sitios your health center serves.',
    '/admin/schedule' => 'Vaccines, dose ages and intervals used to work out due dates.',
    '/admin/audit' => 'Who created, changed or archived each health record, and when.',
];
$navigation ??= [];
$hrefs = array_column($navigation, 'href');
$groups = ['Care records' => [], 'Reports' => [], 'Administration' => []];
foreach ($navigation as $item) {
    if ($item['href'] === '/login') {
        continue;
    }
    $group = str_starts_with($item['href'], '/admin/') ? 'Administration'
        : (str_starts_with($item['href'], '/reports/') || $item['href'] === '/immunizations/defaulters' ? 'Reports' : 'Care records');
    $groups[$group][] = $item;
}
$canRegister = in_array('/children/new', $hrefs, true);
$canSearch = in_array('/children', $hrefs, true);
$summary = $workspace ?? null;
$percent = static fn (int $part, int $whole): int => $whole > 0 ? (int) round($part / $whole * 100) : 0;

?>
<?php if ($signedIn): ?>
    <section class="welcome-panel workspace-home" aria-label="Workspace">
        <div class="workspace-intro-row">
            <p class="workspace-greeting">
                <strong><?= e(($summary['greeting'] ?? 'Welcome') . ', ' . ($userName ?? 'there') . '.') ?></strong>
                <span>It’s <?= e($summary['date'] ?? '') ?>.</span>
            </p>
            <?php if ($canSearch || $canRegister): ?>
                <div class="workspace-actions">
                    <?php if ($canSearch): ?><a class="button-secondary" href="/children">Find a child</a><?php endif; ?>
                    <?php if ($canRegister): ?><a class="button-primary" href="/children/new">Register child</a><?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if (($summary['growth'] ?? null) !== null): ?>
            <?php $growth = $summary['growth']; $offset = 0.0; ?>
            <section class="center-glance" aria-labelledby="glance-heading">
                <div class="glance-growth">
                    <div class="glance-heading">
                        <h2 id="glance-heading">Growth status</h2>
                        <?php if ($summary['canOpenRecords']): ?><a href="/reports/malnutrition">Malnutrition list</a><?php else: ?><a href="/reports/nutrition">Nutritional summary</a><?php endif; ?>
                    </div>
                    <p class="glance-note">Latest weight-for-age of the <strong class="figure-value" data-count="<?= e($growth['total']) ?>"><?= e(number_format($growth['total'])) ?></strong> children on file</p>
                    <svg class="growth-bar" viewBox="0 0 100 10" preserveAspectRatio="none" role="img"
                        aria-label="<?= e(implode(', ', array_map(static fn (array $s): string => $s['label'] . ' ' . $s['count'], $growth['segments']))) ?>">
                        <?php foreach ($growth['segments'] as $segment): ?>
                            <?php if ($segment['count'] === 0 || $growth['total'] === 0): continue; endif; ?>
                            <?php $width = $segment['count'] / $growth['total'] * 100; ?>
                            <rect class="seg seg-<?= e($segment['key']) ?>" x="<?= e(round($offset, 3)) ?>" y="0" width="<?= e(round($width, 3)) ?>" height="10"/>
                            <?php $offset += $width; ?>
                        <?php endforeach; ?>
                    </svg>
                    <ul class="growth-legend">
                        <?php foreach ($growth['segments'] as $segment): ?>
                            <li class="legend-<?= e($segment['key']) ?>">
                                <span class="legend-label"><?= e($segment['label']) ?></span>
                                <span class="legend-count"><?= e(number_format($segment['count'])) ?></span>
                                <span class="legend-share"><?= e($percent($segment['count'], $growth['total'])) ?>%</span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php $counts = array_column($growth['segments'], 'count', 'key'); $low = $counts['underweight'] + $counts['severely-underweight']; ?>
                    <p class="glance-callout">
                        <?= e($low === 0 ? 'No child is underweight by their latest measurement.' : ($low === 1 ? '1 child is' : $low . ' children are') . ' underweight by their latest measurement and need follow-up.') ?>
                        <?php if ($counts['none'] > 0): ?><?= e(' ' . ($counts['none'] === 1 ? '1 child has' : $counts['none'] . ' children have') . ' not been weighed yet.') ?><?php endif; ?>
                    </p>
                </div>
                <div class="glance-columns">
                    <?php if ($summary['vaccines'] !== null): ?>
                        <?php $onTime = max(0, $summary['vaccines']['total'] - $summary['vaccines']['overdue']); ?>
                        <a class="glance-column" href="/immunizations/defaulters">
                            <span class="glance-label">Vaccines</span>
                            <span class="glance-figure"><strong class="figure-value" data-count="<?= e($summary['vaccines']['overdue']) ?>"><?= e(number_format($summary['vaccines']['overdue'])) ?></strong> missed a dose</span>
                            <svg class="mini-bar" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true">
                                <rect class="mini-track" x="0" y="0" width="100" height="4"/>
                                <rect class="mini-fill" x="0" y="0" width="<?= e($percent($onTime, $summary['vaccines']['total'])) ?>" height="4"/>
                            </svg>
                            <span class="glance-detail"><?= e($percent($onTime, $summary['vaccines']['total'])) ?>% of children are on schedule</span>
                        </a>
                    <?php endif; ?>
                    <?php if ($summary['appointmentsToday'] !== null): ?>
                        <a class="glance-column" href="/appointments">
                            <span class="glance-label">Appointments today</span>
                            <span class="glance-figure"><strong class="figure-value" data-count="<?= e($summary['appointmentsToday']['total']) ?>"><?= e($summary['appointmentsToday']['total']) ?></strong> booked</span>
                            <span class="appointment-tally">
                                <?php foreach ($summary['appointmentsToday']['statuses'] as $status): ?>
                                    <span class="tally-<?= e($status['key']) ?>"><?= e($status['label']) ?> <b><?= e($status['count']) ?></b></span>
                                <?php endforeach; ?>
                            </span>
                        </a>
                    <?php endif; ?>
                    <?php $recordsTag = $summary['canOpenRecords'] ? 'a' : 'div'; ?>
                    <<?= e($recordsTag) ?> class="glance-column"<?php if ($summary['canOpenRecords']): ?> href="/children"<?php endif; ?>>
                        <span class="glance-label">This month</span>
                        <span class="glance-figure"><strong class="figure-value" data-count="<?= e($summary['measuredThisMonth']) ?>"><?= e(number_format($summary['measuredThisMonth'])) ?></strong> measurements</span>
                        <span class="glance-detail"><?= e(number_format($summary['children']['newThisMonth'])) ?> new <?= $summary['children']['newThisMonth'] === 1 ? 'child' : 'children' ?> registered</span>
                    </<?= e($recordsTag) ?>>
                </div>
            </section>
        <?php endif; ?>

        <?php $showUnderweight = $summary !== null && $summary['canOpenRecords']; ?>
        <?php $showAppointments = $summary !== null && $summary['appointmentsToday'] !== null; ?>
        <?php if ($showUnderweight || $showAppointments): ?>
            <div class="attention-grid">
                <?php if ($showUnderweight): ?>
                    <section class="attention-card" aria-labelledby="attention-underweight">
                        <header><h2 id="attention-underweight">Most underweight</h2><a href="/reports/malnutrition">See all</a></header>
                        <?php if ($summary['underweight'] === []): ?>
                            <p class="attention-empty">No child’s latest measurement is underweight.</p>
                        <?php else: ?>
                            <ul class="attention-list">
                                <?php foreach ($summary['underweight'] as $child): ?>
                                    <li>
                                        <a href="<?= e('/children/' . $child['id'] . '?tab=growth') ?>"><?= e($child['child_name']) ?></a>
                                        <span class="attention-meta"><span><?= e($child['record_no']) ?></span><span>z-score <?= e($child['alert']->zScore) ?></span><span>Measured <?= e($child['alert']->measuredAt) ?></span></span>
                                        <span class="status-badge <?= e($child['alert']->severe ? 'status-severe' : 'status-warning') ?>"><?= e($child['alert']->status) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
                <?php if ($showAppointments): ?>
                    <section class="attention-card" aria-labelledby="attention-appointments">
                        <header><h2 id="attention-appointments">Still to be seen today</h2><a href="/appointments">See all</a></header>
                        <?php if ($summary['appointments'] === []): ?>
                            <p class="attention-empty">Nobody is waiting. To book a visit, open the child’s record.</p>
                        <?php else: ?>
                            <ul class="attention-list">
                                <?php foreach ($summary['appointments'] as $appointment): ?>
                                    <li>
                                        <a href="<?= e('/children/' . $appointment['child_id'] . '?tab=appointments') ?>"><?= e($appointment['child_name']) ?></a>
                                        <span class="attention-meta"><time datetime="<?= e(str_replace(' ', 'T', $appointment['scheduled_at'])) ?>"><?= e(date('g:i A', (int) strtotime($appointment['scheduled_at']))) ?></time><span><?= e($appointment['doctor_name']) ?></span><span><?= e($appointment['reason']) ?></span></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php if ($summary['appointmentsTotal'] > count($summary['appointments'])): ?>
                                <p class="attention-more"><?= e($summary['appointmentsTotal'] - count($summary['appointments'])) ?> more waiting.</p>
                            <?php endif; ?>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <nav class="page-index" aria-label="All pages">
            <?php foreach ($groups as $group => $items): ?>
                <?php if ($items === []): continue; endif; ?>
                <div class="page-index-group">
                    <h2><?= e($group) ?></h2>
                    <ul>
                        <?php foreach ($items as $item): ?>
                            <li><a href="<?= e($item['href']) ?>"><span class="page-index-icon"><?php $view->partial('partials/navigation-icon', ['href' => $item['href']]); ?></span><span class="page-index-text"><strong><?= e($item['label']) ?></strong><span><?= e($shortcutDescriptions[$item['href']] ?? '') ?></span></span></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>
        </nav>
    </section>
    <script src="/assets/js/workspace.js" defer></script>
<?php else: ?>
    <div class="login-screen">
        <section class="login-story" aria-labelledby="care-heading">
            <div class="login-art" aria-hidden="true">
                <span class="login-floor"></span>
                <svg class="login-waves" viewBox="0 0 1600 300" preserveAspectRatio="none">
                    <g class="wave wave-back"><path d="M0 170C200 110 400 230 600 170S1000 110 1200 170 1600 230 1600 170V300H0Z"/><path d="M1600 170C1800 110 2000 230 2200 170S2600 110 2800 170 3200 230 3200 170V300H1600Z"/></g>
                    <g class="wave wave-front"><path d="M0 200C200 250 400 140 600 200S1000 250 1200 200 1600 140 1600 200V300H0Z"/><path d="M1600 200C1800 250 2000 140 2200 200S2600 250 2800 200 3200 140 3200 200V300H1600Z"/></g>
                </svg>
                <span class="login-art-word" translate="no"><span>P</span><span>e</span><span>d</span><span>i</span><span>a</span><span>C</span><span>a</span><span>r</span><span>e</span></span>
                <span class="login-heart-stage"><img class="login-art-orb" src="/assets/images/glass-heart.svg" width="240" height="220" alt=""></span><span class="login-art-glow"></span>
            </div>
            <div class="login-story-text">
                <h2 id="care-heading">Child health records</h2>
                <p>Weights, heights, vaccines and visits for every child under five in the barangay, kept in one place for the health center team.</p>
            </div>
        </section>
        <div class="login-side">
            <section class="auth-panel login-panel" aria-labelledby="login-heading">
                <a class="login-mark" href="/login" translate="no"><img src="/assets/images/pediacare-mark.png" width="128" height="128" alt="Pediacare"></a>
                <h1 id="login-heading">Welcome back</h1>
                <p>Sign in with the account the health center Admin gave you.</p>
                <?php if ($error !== null): ?>
                    <div class="notice notice-error" id="login-error" role="alert" tabindex="-1"><p><?= e($error) ?></p></div>
                <?php endif; ?>
                <form method="post" action="/login" class="auth-form">
                    <?= csrf_field($csrfToken) ?>
                    <div>
                        <label for="email">Email</label>
                        <div class="login-field">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="m4 7 8 6 8-6"/></svg>
                            <input id="email" name="email" type="email" autocomplete="username" spellcheck="false" autocapitalize="none" maxlength="254" required
                                placeholder="Your work email"<?php if ($error !== null): ?> aria-describedby="login-error"<?php endif; ?>>
                        </div>
                    </div>
                    <div>
                        <label for="password">Password</label>
                        <div class="login-field">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2.5"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5"/></svg>
                            <input id="password" name="password" type="password" autocomplete="current-password" required
                                <?php if ($error !== null): ?>aria-describedby="login-error"<?php endif; ?>>
                        </div>
                    </div>
                    <button type="submit">Sign in</button>
                </form>
                <p class="login-help">No account yet? Ask the health center Admin to create one.</p>
            </section>
            <aside class="login-note">
                <span class="login-note-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 3 5 6v5.5c0 4.3 3 7.9 7 9.5 4-1.6 7-5.2 7-9.5V6l-7-3Z"/><path d="m9 12 2 2 4-4"/></svg></span>
                <p><strong>Staff access only</strong>Children’s health records are protected under the Data Privacy Act of 2012 (RA 10173).</p>
            </aside>
        </div>
    </div>
<?php endif; ?>
<script src="/assets/js/auth.js" defer></script>
