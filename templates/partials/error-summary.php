<?php
/**
 * Error summary at the top of a form (UX review #6): lists every error, links each to its field, and
 * takes focus on load so it is read first. Fields further down the page are one tap away.
 * @var array<string, string> $errors field key => message
 * @var array<string, array{0: string, 1: string}> $fields field key => [input id, label]; unknown keys get no link
 * @var string|null $message first line (default "Please correct the errors below.")
 */
$message ??= 'Please correct the errors below.';
?>
<?php if ($errors !== []): ?>
    <div class="flash flash--error error-summary" role="alert" tabindex="-1" autofocus>
        <p><?= e($message) ?></p>
        <ul>
            <?php foreach ($errors as $key => $error): ?>
                <?php if (isset($fields[$key])): ?>
                    <li><a class="link-standalone" href="#<?= e($fields[$key][0]) ?>"><?= e($fields[$key][1] . ': ' . $error) ?></a></li>
                <?php else: ?>
                    <li><?= e($error) ?></li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
