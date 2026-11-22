<?php
/**
 * Screen 12: Add account (M6). Username and role are fixed after creation; the ward is for nurses only.
 * @var list<\PharmaFlow\Model\Ward> $wards
 * @var array{username: string, role: string, ward_id: string} $values as typed
 * @var array<string, string> $errors username, role, ward_id
 * @var string $back the user list as the admin left it (S5)
 * @var string $list its query, carried by the form
 */
use PharmaFlow\Model\Role;
use PharmaFlow\Service\UserRules;

/** aria-describedby / aria-invalid for a field: its hint and its error (if any). */
$describedBy = static function (string $field) use ($errors): string {
    $ids = trim("$field-hint" . (isset($errors[$field]) ? " $field-error" : ''));
    return 'aria-describedby="' . e($ids) . '"' . (isset($errors[$field]) ? ' aria-invalid="true"' : '');
};
$error = static fn (string $field): string => isset($errors[$field])
    ? '<span class="field__error" id="' . e("$field-error") . '">' . e($errors[$field]) . '</span>'
    : '';
?>
<section class="card card--narrow">
    <h1>Add account</h1>
    <?= partial('error-summary', ['errors' => $errors, 'fields' => [
        'username' => ['username', 'Username'], 'role' => ['role', 'Role'], 'ward_id' => ['ward_id', 'Ward'],
    ]]) ?>

    <form method="post" action="<?= e(with_query('/admin/user-edit.php', ['list' => $list])) ?>" novalidate>
        <?= csrf_field() ?>
        <div class="field">
            <label for="username">Username</label>
            <span class="field__hint" id="username-hint">3 to 40 characters: lowercase letters, digits, dot or
                underscore, for example nurse.icu04. It can't be changed later.</span>
            <input type="text" id="username" name="username" value="<?= e($values['username']) ?>" required
                   maxlength="<?= e(UserRules::USERNAME_MAX) ?>" autocomplete="off" autocapitalize="none"
                   spellcheck="false" <?= $describedBy('username') ?>>
            <?= $error('username') ?>
        </div>

        <div class="field">
            <label for="role">Role</label>
            <span class="field__hint" id="role-hint">It can't be changed later.</span>
            <select id="role" name="role" required <?= $describedBy('role') ?>>
                <option value="">Choose a role</option>
                <?php foreach (Role::cases() as $role): ?>
                    <option value="<?= e($role->value) ?>" <?= $values['role'] === $role->value ? 'selected' : '' ?>>
                        <?= e($role->label()) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= $error('role') ?>
        </div>

        <div class="field">
            <label for="ward_id">Ward</label>
            <span class="field__hint" id="ward_id-hint">Nurses only. Leave empty for pharmacists and administrators.</span>
            <select id="ward_id" name="ward_id" <?= $describedBy('ward_id') ?>>
                <option value="">No ward</option>
                <?php foreach ($wards as $ward): ?>
                    <option value="<?= e($ward->id) ?>" <?= $values['ward_id'] === (string) $ward->id ? 'selected' : '' ?>>
                        <?= e($ward->name) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <?= $error('ward_id') ?>
        </div>

        <p class="muted">A temporary password is created and shown once on the next page.</p>
        <div class="form-actions">
            <button type="submit" class="button">Create account</button>
            <a class="link-standalone" href="<?= e(url($back)) ?>">Back to user accounts</a>
        </div>
    </form>
</section>
