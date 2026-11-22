<?php
/**
 * Friendly error page (NF9). Never shows technical details.
 * @var string|null $heading
 * @var string|null $message
 */
$heading ??= 'Something went wrong';
$message ??= 'The problem has been logged. Please try again in a moment.';
?>
<section class="card">
    <h1><?= e($heading) ?></h1>
    <p><?= e($message) ?></p>
    <p><a class="link-standalone" href="<?= e(url('/')) ?>">Go to the start page</a></p>
</section>
