<?php

declare(strict_types=1);

$navigationGroups = ['Care records' => [], 'Reports' => [], 'Administration' => []];
foreach ($navigation as $item) {
    $group = str_starts_with($item['href'], '/admin/') ? 'Administration'
        : (str_starts_with($item['href'], '/reports/') || $item['href'] === '/immunizations/defaulters' ? 'Reports' : 'Care records');
    $navigationGroups[$group][] = $item;
}
$account ??= null;
$initials = '';
if ($account !== null) {
    foreach (array_slice(preg_split('/\s+/', trim($account['name'])) ?: [], 0, 2) as $word) {
        $initials .= mb_strtoupper(mb_substr($word, 0, 1));
    }
}

?>
<aside class="sidebar" id="app-sidebar" aria-label="Application sidebar">
    <div class="sidebar-top">
        <a class="brand" href="/login" translate="no"><img class="brand-logo" src="/assets/images/pediacare-logo.png" width="640" height="191" alt="Pediacare"><img class="brand-mark-small" src="/assets/images/pediacare-mark.png" width="128" height="128" alt=""></a>
        <button type="button" class="sidebar-toggle" aria-controls="app-sidebar" aria-expanded="true" aria-label="Hide sidebar" title="Hide sidebar" hidden>
            <svg class="ui-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M9 4v16M15 10l-2 2 2 2"/></svg>
        </button>
    </div>
    <?php if ($navigation !== []): ?>
        <details class="navigation-menu" open>
        <summary>Browse workspace <span aria-hidden="true">&#8964;</span></summary>
        <nav aria-label="Main navigation">
            <?php foreach ($navigationGroups as $group => $items): ?>
                <?php if ($items === []): continue; endif; ?>
            <p class="navigation-heading"><span><?= e($group) ?></span></p>
            <ul class="navigation">
                <?php foreach ($items as $item): ?>
                    <li>
                        <a href="<?= e($item['href']) ?>" title="<?= e($item['label']) ?>"<?php if (!empty($item['current'])): ?> aria-current="page"<?php endif; ?>><?php $view->partial('partials/navigation-icon', ['href' => $item['href']]); ?><span><?= e($item['label']) ?></span></a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php endforeach; ?>
        </nav>
        </details>
    <?php endif; ?>
    <?php if ($account !== null): ?>
        <div class="sidebar-account">
            <span class="account-initials" aria-hidden="true"><?= e($initials) ?></span>
            <div class="account-text"><p class="account-name"><?= e($account['name']) ?></p><?php if ($account['role'] !== ''): ?><p class="account-role"><?= e($account['role']) ?></p><?php endif; ?></div>
            <form method="post" action="/logout">
                <?= csrf_field($layoutCsrfToken ?? '') ?>
                <button type="submit" class="sidebar-signout" title="Sign out"><svg class="ui-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 16l-4-4 4-4M6 12h10"/></svg><span>Sign out</span></button>
            </form>
        </div>
    <?php endif; ?>
</aside>
