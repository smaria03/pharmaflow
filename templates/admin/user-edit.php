<?php
/**
 * Screen 12: Manage an account (M6). Only a nurse's ward is editable; username and role are fixed.
 * Reset password and Deactivate are confirmed in a disclosure (same pattern as Close order). An admin
 * can't deactivate or reset their own account (Change password is for that).
 * @var \PharmaFlow\Model\User $account
 * @var bool $isOwnAccount
 * @var list<\PharmaFlow\Model\Ward> $wards
 * @var string $wardId selected ward (as typed after an error)
 * @var array<string, string> $errors form, ward_id
 * @var string|null $temporaryPassword shown once after create or reset
 * @var string $back the user list as the admin left it (S5); Save ward, Deactivate, Reactivate return there
 * @var string $list its query, carried by every form on this page
 */
$action = with_query('/admin/user-edit.php', ['id' => $account->id, 'list' => $list]);
?>
<section class="card card--narrow">
    <?= partial('back-link', ['path' => $back, 'label' => 'Back to user accounts']) ?>
    <h1><?= e($account->username) ?></h1>
    <?php if (isset($errors['form'])): ?>
        <div class="flash flash--error" role="alert"><?= e($errors['form']) ?></div>
    <?php else: ?>
        <?= partial('error-summary', ['errors' => $errors, 'fields' => ['ward_id' => ['ward_id', 'Ward']]]) ?>
    <?php endif; ?>

    <?php if ($temporaryPassword !== null): ?>
        <?= partial('temporary-password', ['username' => $account->username, 'password' => $temporaryPassword]) ?>
    <?php endif; ?>

    <dl class="details account-details">
        <dt>Role</dt>
        <dd><?= e($account->role->label()) ?></dd>
        <?php if ($account->wardName !== null): ?>
            <dt>Ward</dt>
            <dd><?= e($account->wardName) ?></dd>
        <?php endif; ?>
        <dt>Status</dt>
        <dd>
            <?php if ($account->isActive): ?>
                <span class="badge badge--active">Active</span>
            <?php else: ?>
                <span class="badge badge--inactive">Inactive</span> Can't sign in
            <?php endif; ?>
        </dd>
        <?php if ($account->mustChangePassword): ?>
            <dt>Password</dt>
            <dd>Must be changed at next sign-in</dd>
        <?php endif; ?>
    </dl>

    <?php if ($account->role->requiresWard()): ?>
        <form method="post" action="<?= e($action) ?>" class="account-ward" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="ward">
            <div class="field">
                <label for="ward_id">Ward</label>
                <span class="field__hint" id="ward_id-hint">Changing it signs the nurse out. Existing orders keep their ward.</span>
                <select id="ward_id" name="ward_id" required
                        aria-describedby="ward_id-hint<?= isset($errors['ward_id']) ? ' ward_id-error' : '' ?>"
                        <?= isset($errors['ward_id']) ? 'aria-invalid="true"' : '' ?>>
                    <?php foreach ($wards as $ward): ?>
                        <option value="<?= e($ward->id) ?>" <?= $wardId === (string) $ward->id ? 'selected' : '' ?>>
                            <?= e($ward->name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if (isset($errors['ward_id'])): ?>
                    <span class="field__error" id="ward_id-error"><?= e($errors['ward_id']) ?></span>
                <?php endif; ?>
            </div>
            <button type="submit" class="button button--secondary">Save ward</button>
        </form>
    <?php endif; ?>

    <?php if ($isOwnAccount): ?>
        <p class="muted">This is your own account. To change your password, use
            <a href="<?= e(url('/change-password.php')) ?>">Change password</a>.</p>
    <?php else: ?>
        <details class="confirm-action">
            <summary class="confirm-action__summary">Reset password</summary>
            <form method="post" action="<?= e($action) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reset">
                <p>A new temporary password replaces the current one. <?= e($account->username) ?> is signed out
                    at once and must choose a new password at the next sign-in.</p>
                <button type="submit" class="button button--danger">Confirm reset password</button>
            </form>
        </details>

        <?php if ($account->isActive): ?>
            <details class="confirm-action">
                <summary class="confirm-action__summary">Deactivate account</summary>
                <form method="post" action="<?= e($action) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="deactivate">
                    <p><?= e($account->username) ?> can no longer sign in, and any open session ends at once.
                        The account and its history stay; you can reactivate it later.</p>
                    <button type="submit" class="button button--danger">Confirm deactivate</button>
                </form>
            </details>
        <?php else: ?>
            <form method="post" action="<?= e($action) ?>" class="confirm-action">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="reactivate">
                <button type="submit" class="button">Reactivate account</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>

</section>
