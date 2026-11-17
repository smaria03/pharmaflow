<?php
/**
 * Screen 2: Change password (M9).
 * @var bool $forced true on first sign-in (must_change_password): no other page is usable until done
 * @var array<string, string> $errors field => message
 */
$fields = [
    'current_password' => ['Current password', 'current-password', null],
    'new_password'     => ['New password', 'new-password', 'At least 10 characters, different from the current one.'],
    'confirm_password' => ['Repeat new password', 'new-password', null],
];
?>
<section class="card card--narrow">
    <h1>Change password</h1>
    <?php if ($forced): ?>
        <p>Choose your own password before you continue.</p>
    <?php endif; ?>
    <?php if (isset($errors['form'])): ?>
        <div class="flash flash--error" role="alert"><?= e($errors['form']) ?></div>
    <?php endif; ?>
    <form method="post" action="<?= e(url('/change-password.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <?php foreach ($fields as $name => [$label, $autocomplete, $hint]): ?>
            <?php
            $describedBy = trim(($hint !== null ? "$name-hint " : '') . (isset($errors[$name]) ? "$name-error" : ''));
            ?>
            <div class="field">
                <label for="<?= e($name) ?>"><?= e($label) ?></label>
                <?php if ($hint !== null): ?>
                    <span class="field__hint" id="<?= e($name) ?>-hint"><?= e($hint) ?></span>
                <?php endif; ?>
                <input type="password" id="<?= e($name) ?>" name="<?= e($name) ?>"
                       autocomplete="<?= e($autocomplete) ?>" required
                       <?= $describedBy !== '' ? 'aria-describedby="' . e($describedBy) . '"' : '' ?>
                       <?= isset($errors[$name]) ? 'aria-invalid="true"' : '' ?>>
                <?php if (isset($errors[$name])): ?>
                    <span class="field__error" id="<?= e($name) ?>-error"><?= e($errors[$name]) ?></span>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
        <button type="submit" class="button">Change password</button>
    </form>
</section>
