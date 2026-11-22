<?php
/**
 * M2: the pharmacy queue list. Also returned on its own as the polled fragment (?fragment=1).
 * Each order link has a stable id so poll.js can restore keyboard focus after a refresh.
 * @var list<\PharmaFlow\Model\QueueEntry> $entries in queue order
 */
use PharmaFlow\Model\OrderStatus;

?>
<?php if ($entries === []): ?>
    <p class="queue__empty">No pending orders</p>
<?php else: ?>
    <?php $count = count($entries); ?>
    <p class="queue__summary"><strong><?= e($count) ?> pending <?= $count === 1 ? 'order' : 'orders' ?></strong> · Urgent first, then oldest first</p>
    <ol class="queue" aria-label="Pending orders">
        <?php foreach ($entries as $entry): ?>
            <li class="queue__item<?= $entry->isUrgent ? ' queue__item--urgent' : '' ?>"
                data-order-id="<?= e($entry->id) ?>">
                <div class="queue__head">
                    <a class="queue__link link-standalone" id="queue-order-<?= e($entry->id) ?>"
                       href="<?= e(url('/pharmacy/order.php?id=' . $entry->id)) ?>">Order <?= e($entry->number()) ?></a>
                    <?php if ($entry->isUrgent): ?>
                        <span class="badge badge--urgent"><span aria-hidden="true">⚠</span> Urgent</span>
                    <?php endif; ?>
                    <span class="badge badge--<?= e($entry->status->value) ?>"><?= e($entry->status->label()) ?></span>
                </div>
                <p class="queue__meta">
                    <strong><?= e($entry->wardName) ?></strong>
                    · Received <?= time_tag($entry->createdAt, inSentence: true) ?>
                    · <?= e($entry->itemCountLabel()) ?>
                </p>
                <?php if ($entry->isUrgent && $entry->urgentReason !== null): ?>
                    <p class="queue__reason"><?= e($entry->urgentReason) ?></p>
                <?php endif; ?>
                <?php if ($entry->status === OrderStatus::InPreparation && $entry->preparedBy !== null && $entry->preparingSince !== null): ?>
                    <p class="queue__preparing">
                        In preparation by <?= e($entry->preparedBy) ?> since <?= time_tag($entry->preparingSince, inSentence: true) ?>
                    </p>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ol>
<?php endif; ?>
