<?php

declare(strict_types=1);

?>
<p>Visits where the child was referred, newest first. Use this list to follow up referrals to hospitals and the RHU.</p>
<?php if ($error !== null): ?><div id="child-error" class="notice notice-error" role="alert" tabindex="-1"><p><?= e($error) ?></p></div><?php endif; ?>
<section class="account-card report-filters" aria-labelledby="filters-heading">
    <h2 id="filters-heading">Filters</h2>
    <form method="get" action="/reports/referrals" class="auth-form child-form">
        <div class="child-fields">
            <div><label for="from">Visit date from</label><input id="from" name="from" type="date" value="<?= e($values['from']) ?>" required></div>
            <div><label for="to">Visit date to</label><input id="to" name="to" type="date" value="<?= e($values['to']) ?>" required></div>
            <div><label for="purok_id">Purok or sitio</label><select id="purok_id" name="purok_id"><option value="">All puroks</option>
                <?php foreach ($puroks as $purok): ?><option value="<?= e($purok['id']) ?>"<?= $values['purok_id'] === (string) $purok['id'] ? ' selected' : '' ?>><?= e($purok['name']) ?></option><?php endforeach; ?>
            </select></div>
            <div><label for="referred_to">Referred to contains</label><input id="referred_to" name="referred_to" maxlength="100" value="<?= e($values['referred_to']) ?>" autocomplete="off"></div>
        </div>
        <label class="archive-filter" for="include_archived"><input type="checkbox" id="include_archived" name="include_archived" value="1"<?= $values['include_archived'] === '1' ? ' checked' : '' ?>> Include archived children</label>
        <button type="submit">Show referrals</button>
    </form>
</section>
<?php if ($results !== null): ?>
    <?php $view->partial('partials/report-output', ['outputLinks' => $outputLinks, 'isPrint' => $isPrint]); ?>
    <section class="account-card" aria-labelledby="results-heading">
        <h2 id="results-heading">Referrals from <?= e($results['filters']['from']) ?> to <?= e($results['filters']['to']) ?></h2>
        <p>Showing <?= e($results['from']) ?>–<?= e($results['to']) ?> of <?= e($results['total']) ?> referrals. <?= e($results['filters']['include_archived'] === '1' ? 'Archived children included.' : 'Archived children excluded.') ?></p>
        <?php if ($results['total'] === 0): ?><p>No referrals match these filters.</p><?php else: ?>
            <div class="child-table-wrap" role="region" aria-label="Referrals" tabindex="0">
                <table class="child-table">
                    <thead><tr><th scope="col">Visit date</th><th scope="col">Record number</th><th scope="col">Child</th><th scope="col">Purok or sitio</th><th scope="col">Referred to</th><th scope="col">Reason</th><th scope="col">Referred by</th></tr></thead>
                    <tbody><?php foreach ($results['referrals'] as $referral): ?><tr>
                        <td><time datetime="<?= e($referral['visit_date']) ?>"><?= e($referral['visit_date']) ?></time></td>
                        <th scope="row"><a href="<?= e('/children/' . $referral['child_id'] . '?tab=visits') ?>"><?= e($referral['record_no']) ?></a><?php if ($referral['archived_at'] !== null): ?> <span>Archived</span><?php endif; ?></th>
                        <td><?= e($referral['child_name']) ?></td><td><?= e($referral['purok_name']) ?></td>
                        <td><?= e($referral['referred_to']) ?></td><td><?= e($referral['reason']) ?></td><td><?= e($referral['referred_by']) ?></td>
                    </tr><?php endforeach; ?></tbody>
                </table>
            </div>
            <nav class="child-pagination" aria-label="Referral list pages">
                <?php if ($previousUrl !== null): ?><a href="<?= e($previousUrl) ?>" rel="prev">Previous</a><?php endif; ?>
                <span>Page <?= e($results['page']) ?> of <?= e($results['pages']) ?></span>
                <?php if ($nextUrl !== null): ?><a href="<?= e($nextUrl) ?>" rel="next">Next</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
<?php endif; ?>
