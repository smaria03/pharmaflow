<?php
/**
 * Screen 11: User accounts (M6, S5). One page of accounts (active first, then by username), after search and
 * filters. Links to the account carry the list's state (?list=), so saving returns to the list as it was left.
 * @var \PharmaFlow\Model\UserFilter $filter
 * @var \PharmaFlow\Model\Page $page of User
 * @var list<\PharmaFlow\Model\Ward> $wards
 */
use PharmaFlow\Model\ActiveFilter;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\SearchText;
use PharmaFlow\Model\UserFilter;

$list = http_build_query($filter->params($page->number));
?>
<h1>User accounts</h1>

<p><a class="button" href="<?= e(with_query('/admin/user-edit.php', ['list' => $list])) ?>">Add account</a></p>

<form class="list-controls card" method="get" action="<?= e(url(UserFilter::PATH)) ?>" role="search"
      aria-label="Search user accounts">
    <div class="field list-controls__search">
        <label for="q">Search usernames</label>
        <input type="search" id="q" name="q" value="<?= e($filter->search) ?>" maxlength="<?= e(SearchText::MAX) ?>"
               autocapitalize="none" spellcheck="false">
    </div>
    <div class="field">
        <label for="role">Role</label>
        <select id="role" name="role">
            <option value="">All</option>
            <?php foreach (Role::cases() as $role): ?>
                <option value="<?= e($role->value) ?>" <?= $role === $filter->role ? 'selected' : '' ?>><?= e($role->label()) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="ward">Ward</label>
        <select id="ward" name="ward">
            <option value="">All</option>
            <?php foreach ($wards as $ward): ?>
                <option value="<?= e($ward->id) ?>" <?= $ward->id === $filter->wardId ? 'selected' : '' ?>><?= e($ward->name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="status">Status</label>
        <select id="status" name="status">
            <?php foreach (ActiveFilter::cases() as $status): ?>
                <option value="<?= e($status->value) ?>" <?= $status === $filter->status ? 'selected' : '' ?>><?= e($status->label()) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="list-controls__actions">
        <button type="submit" class="button">Search</button>
        <?php if ($filter->isFiltered()): ?>
            <a class="link-standalone" href="<?= e(url(UserFilter::PATH)) ?>">Clear</a>
        <?php endif; ?>
    </div>
</form>

<?php if ($page->total === 0): ?>
    <p class="list-empty">No accounts match.</p><?php /* "Clear" is in the form above */ ?>
<?php else: ?>
<p class="list-summary"><?= e($page->summary()) ?></p>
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
            <?php foreach ($page->items as $account): ?>
                <?php $accountUrl = with_query('/admin/user-edit.php', ['id' => $account->id, 'list' => $list]); ?>
                <tr data-user-id="<?= e($account->id) ?>" data-active="<?= $account->isActive ? '1' : '0' ?>"
                    <?= $account->isActive ? '' : 'class="users-table__inactive"' ?>>
                    <th scope="row"><a class="link-standalone" href="<?= e($accountUrl) ?>"><?= e($account->username) ?></a></th>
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
                        <a class="link-standalone" href="<?= e($accountUrl) ?>"
                           aria-label="Edit <?= e($account->username) ?>">Edit</a>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?= partial('pagination', ['page' => $page, 'filter' => $filter]) ?>
<?php endif; ?>
