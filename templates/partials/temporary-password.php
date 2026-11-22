<?php
/**
 * M6: a temporary password, shown once right after "Create account" or "Reset password" (ADR-015).
 * @var string $username
 * @var string $password
 */
?>
<section class="temporary-password" aria-labelledby="temporary-password-heading">
    <h2 id="temporary-password-heading">Temporary password for <?= e($username) ?></h2>
    <p><code class="temporary-password__value" id="temporary-password"><?= e($password) ?></code></p>
    <p>Give it to <?= e($username) ?> now. It is shown only this once. They must choose their own password
        when they first sign in.</p>
</section>
