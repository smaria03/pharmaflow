<?php
/**
 * F3: Ward equipment on My ward's orders (INTEGRATION_SPEC section 6). The ward's infusion pumps from MedAsset with
 * their availability as text. When MedAsset can't answer or has no pumps for the ward, only the message shows.
 * @var \PharmaFlow\Model\WardPumps $pumps
 */
?>
<section class="card ward-equipment" aria-labelledby="ward-equipment-heading">
    <h2 id="ward-equipment-heading">Ward equipment</h2>
    <p class="equipment-status equipment-status--<?= e($pumps->state->value) ?>"><?= e($pumps->message()) ?></p>
    <?php if ($pumps->pumps !== []): ?>
        <div class="table-wrap">
            <table>
                <caption class="visually-hidden">Infusion pumps in <?= e($pumps->wardName) ?></caption>
                <thead>
                    <tr><th scope="col">Device</th><th scope="col">Location</th><th scope="col">Status</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($pumps->pumps as $pump): ?>
                        <tr>
                            <th scope="row"><?= e($pump->name) ?> <span class="muted"><?= e($pump->code) ?></span></th>
                            <td><?= e($pump->location !== '' ? $pump->location : '–') ?></td>
                            <td>
                                <span class="badge badge--<?= $pump->available ? 'available' : 'unavailable' ?>"><?= e($pump->statusLabel()) ?></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <p class="muted ward-equipment__source">From MedAsset, when this page was opened.</p>
</section>
