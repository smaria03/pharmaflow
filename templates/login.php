<?php
/**
 * Screen 1: Sign in (M9).
 * @var string $username value typed before (never the password)
 * @var array<string, string> $errors field => message; 'form' holds the generic sign-in error
 */
?>
<section class="card card--narrow">
    <h1>Sign in</h1>
    <?php if (isset($errors['form'])): ?>
        <div class="flash flash--error" role="alert"><?= e($errors['form']) ?></div>
    <?php endif; ?>
    <form method="post" action="<?= e(url('/login.php')) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field">
            <label for="username">Username</label>
            <input type="text" id="username" name="username" value="<?= e($username) ?>"
                   autocomplete="username" autocapitalize="none" spellcheck="false" required
                   <?= isset($errors['username']) ? 'aria-invalid="true" aria-describedby="username-error"' : '' ?>>
            <?php if (isset($errors['username'])): ?>
                <span class="field__error" id="username-error"><?= e($errors['username']) ?></span>
            <?php endif; ?>
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" autocomplete="current-password" required
                   <?= isset($errors['password']) ? 'aria-invalid="true" aria-describedby="password-error"' : '' ?>>
            <?php if (isset($errors['password'])): ?>
                <span class="field__error" id="password-error"><?= e($errors['password']) ?></span>
            <?php endif; ?>
        </div>
        <button type="submit" class="button">Sign in</button>
    </form>
</section>
