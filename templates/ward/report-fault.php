<?php
/**
 * F4: Report a fault to MedAsset (ADR-020). The device comes from MedAsset (E1) when the page opens; after a POST
 * only its code is shown, so an error never costs another call. The description is always given back as typed.
 * @var string $code device code from the URL (format checked)
 * @var \PharmaFlow\Model\Equipment|null $device
 * @var string $description as typed
 * @var array<string, string> $errors 'description' (the field) or 'form'
 * @var bool $showForm
 */
use PharmaFlow\Service\FaultReportRules;

$describedBy = 'description-hint' . (isset($errors['description']) ? ' description-error' : '');
?>
<?= partial('back-link', ['path' => '/ward/orders.php#ward-equipment', 'label' => "Back to my ward's orders"]) ?>
<h1>Report a fault</h1>
<?= partial('error-summary', [
    'errors'  => $errors,
    'fields'  => ['description' => ['description', 'Describe the fault']],
    'message' => 'Your report was not sent.',
]) ?>

<section class="card fault-report" aria-labelledby="fault-device-heading">
    <h2 id="fault-device-heading" class="visually-hidden">Device</h2>
    <dl class="details">
        <dt>Device</dt>
        <dd><?= $device !== null ? e($device->name) . ' ' : '' ?><span class="muted"><?= e($code) ?></span></dd>
        <?php if ($device !== null && $device->location !== ''): ?>
            <dt>Location</dt>
            <dd><?= e($device->location) ?></dd>
        <?php endif; ?>
    </dl>

    <?php if ($showForm): ?>
        <form method="post" action="<?= e(with_query('/ward/report-fault.php', ['equipment' => $code])) ?>" novalidate>
            <?= csrf_field() ?>
            <div class="field">
                <label for="description">Describe the fault</label>
                <span class="field__hint" id="description-hint">
                    What happens and since when, <?= e(FaultReportRules::DESCRIPTION_MIN) ?> to
                    <?= e(FaultReportRules::DESCRIPTION_MAX) ?> characters. MedAsset receives it with your username and ward.
                </span>
                <textarea id="description" name="description" rows="6" required
                          minlength="<?= e(FaultReportRules::DESCRIPTION_MIN) ?>" maxlength="<?= e(FaultReportRules::DESCRIPTION_MAX) ?>"
                          aria-describedby="<?= e($describedBy) ?>"
                          <?= isset($errors['description']) ? 'aria-invalid="true"' : '' ?>><?= e($description) ?></textarea>
                <?php if (isset($errors['description'])): ?>
                    <span class="field__error" id="description-error"><?= e($errors['description']) ?></span>
                <?php endif; ?>
            </div>
            <div class="form-actions">
                <button type="submit" class="button">Report fault</button>
                <a class="link-standalone" href="<?= e(url('/ward/orders.php#ward-equipment')) ?>">Cancel</a>
            </div>
        </form>
    <?php endif; ?>
</section>
