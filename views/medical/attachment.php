<?php

declare(strict_types=1);

$back = '/children/' . $child['id'] . '?tab=medical';

?>
<p><a href="<?= e($back) ?>">Back to medical records</a></p>
<section class="account-card clinical-panel" aria-labelledby="attachment-heading">
    <h2 id="attachment-heading">Upload attachment for <?= e($child['full_name']) ?></h2>
    <p>Record number: <?= e($child['record_no']) ?>. Upload a lab result, discharge summary or other document as a PDF, JPG or PNG file of up to 5 MB.</p>
    <?php if ($error !== null): ?><div id="child-error" class="notice notice-error" role="alert" tabindex="-1"><p><?= e($error) ?></p></div><?php endif; ?>
    <form method="post" action="<?= e('/children/' . $child['id'] . '/attachments') ?>" enctype="multipart/form-data" class="auth-form child-form">
        <?= csrf_field($csrfToken) ?>
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= e($maxBytes) ?>">
        <div class="child-fields">
            <div><label for="title">Title (required)</label><input id="title" name="title" maxlength="255" value="<?= e($values['title']) ?>" autocomplete="off" required></div>
            <div><label for="document_date">Document date (optional)</label><input id="document_date" name="document_date" type="date" min="<?= e($child['date_of_birth']) ?>" max="<?= e($today) ?>" value="<?= e($values['document_date']) ?>" autocomplete="off"></div>
            <div><label for="file">File (required)</label><input id="file" name="file" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required aria-describedby="file-help"><p id="file-help">PDF, JPG or PNG, up to 5 MB.</p></div>
        </div>
        <div class="form-actions"><a href="<?= e($back) ?>">Cancel</a><button type="submit">Upload attachment</button></div>
    </form>
</section>
