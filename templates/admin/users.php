<?php
/**
 * Screen 11: User accounts (M6). Already sorted by UserService::accounts().
 * @var list<\PharmaFlow\Model\User> $accounts
 */
?>
<h1>User accounts</h1>

<p><a class="button" href="<?= e(url('/admin/user-edit.php')) ?>">Add account</a></p>

<section class="card">
    <div class="table-wrap">
        <table class="users-table">
            <thead>
            <tr>
                <th scope="col">Username</th>
                <th scope="col">Role and ward</th>
                <th scope="col">Status</th>
                <th scope="col"><span class="visually-hidden">Actions</span></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($accounts as $account): ?>
                <tr data-user-id="<?= e($account->id) ?>" data-active="<?= $account->isActive ? '1' : '0' ?>"
                    <?= $account->isActive ? '' : 'class="users-table__inactive"' ?>>
                    <th scope="row"><a class="link-standalone" href="<?= e(url('/admin/user-edit.php?id=' . $account->id)) ?>"><?= e($account->username) ?></a></th>
                    <td>
                        <?= e($account->role->label()) ?>
                        <?php if ($account->wardName !== null): ?>
                            <span class="users-table__ward"><?= e($account->wardName) ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if ($account->isActive): ?>
                            <span class="badge badge--active">Active</span>
                        <?php else: ?>
                            <span class="badge badge--inactive">Inactive</span>
                        <?php endif; ?>
                        <?php if ($account->mustChangePassword): ?>
                            <span class="users-table__note">Must change password</span>
                        <?php endif; ?>
                    </td>
                    <td class="users-table__actions">
                        <a class="link-standalone" href="<?= e(url('/admin/user-edit.php?id=' . $account->id)) ?>"
                           aria-label="Edit <?= e($account->username) ?>">Edit</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
