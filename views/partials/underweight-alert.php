<?php

declare(strict_types=1);

?>
<div class="notice <?= e($alert->severe ? 'notice-error underweight-alert-severe' : 'notice-warning') ?> underweight-alert" role="note" aria-label="Underweight alert">
    <p><strong><?= e($alert->status) ?>:</strong> weight-for-age z-score <?= e($alert->zScore ?? 'not available') ?> on the latest measurement (<?= e($alert->measuredAt) ?>). WHO Child Growth Standards.</p>
</div>
