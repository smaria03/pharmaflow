<?php
/**
 * Status history of an order from order_events (M4, M5): one entry per status change and per
 * shipment; a closed entry shows the pharmacist's reason. Each head is one text line on purpose
 * (status · time · user), so it is read as a single sentence.
 * @var list<\PharmaFlow\Model\OrderEvent> $events oldest first
 */
?>
<h2>Timeline</h2>
<ol class="timeline" aria-label="Timeline">
    <?php foreach ($events as $event): ?>
        <li class="timeline__item">
            <span class="timeline__head"><?= e($event->label()) ?> · <?= time_tag($event->createdAt) ?> · <?= e($event->username) ?></span>
            <?php if ($event->note !== null): ?>
                <p class="timeline__note"><?= e($event->note) ?></p>
            <?php endif; ?>
        </li>
    <?php endforeach; ?>
</ol>
