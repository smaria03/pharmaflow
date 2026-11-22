<?php

declare(strict_types=1);

// Screen 12: Add an account (no id) or manage one (?id=) (M6): ward change for a nurse, reset password,
// deactivate / reactivate. A temporary password (create or reset) is shown once: it is kept in the session
// across the redirect (PRG), removed as soon as it is displayed, and expires after 60 s (ADR-015).

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\TemporaryCredentials;
use PharmaFlow\Model\UserFilter;
use PharmaFlow\Service\UserService;
use PharmaFlow\TemporaryPasswordSession;
use PharmaFlow\ValidationException;

$user = Auth::requireRole(Role::Admin);
$service = new UserService();
// The user list as the admin left it (S5): rebuilt from the untrusted ?list=, so it is always the list page
$back = UserFilter::listPathFrom($_GET['list'] ?? '');
$list = (string) parse_url($back, PHP_URL_QUERY);
$accountPath = static fn (int $id): string => path_with_query('/admin/user-edit.php', ['id' => $id, 'list' => $list]);

$isEdit = array_key_exists('id', $_GET);
$id = $isEdit ? parse_id($_GET['id']) : null;
$account = $id === null ? null : $service->find($user, $id);

if ($isEdit && $account === null) {
    http_response_code(404);
    render('error', [
        'title'   => 'Account not found',
        'user'    => $user,
        'heading' => 'Account not found',
        'message' => 'Check the link, or go back to the user accounts.',
    ]);
    exit;
}

$posted = static fn (string $field): string => is_string($_POST[$field] ?? null) ? $_POST[$field] : '';
$values = ['username' => '', 'role' => '', 'ward_id' => (string) ($account?->wardId ?? '')];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $values = ['username' => $posted('username'), 'role' => $posted('role'), 'ward_id' => $posted('ward_id')];
    $wardId = parse_id($values['ward_id']);
    try {
        if ($account === null) {
            $credentials = $service->create($user, $values['username'], $values['role'], $wardId);
            TemporaryPasswordSession::remember($credentials);
            flash('success', 'Account created.');
            redirect($accountPath($credentials->userId));
        }
        switch ($posted('action')) {
            // Edits go back to the list, naming the account (UX review #28); create and reset stay below,
            // because the temporary password is shown on this page once.
            case 'ward':
                $changed = $service->changeWard($user, $account->id, $wardId);
                $wardName = $service->find($user, $account->id)?->wardName ?? '';
                $changed
                    ? flash('success', "Ward of {$account->username} changed to $wardName.")
                    : flash('info', "No change: {$account->username} is already in $wardName.");   // #29
                redirect($back);
            case 'deactivate':
                $service->deactivate($user, $account->id);
                flash('success', "{$account->username} deactivated.");
                redirect($back);
            case 'reactivate':
                $service->reactivate($user, $account->id);
                flash('success', "{$account->username} reactivated.");
                redirect($back);
            case 'reset':
                $password = $service->resetPassword($user, $account->id);
                TemporaryPasswordSession::remember(new TemporaryCredentials($account->id, $account->username, $password));
                flash('success', 'Password reset.');
                break;
            default:
                http_response_code(400);
                render('error', [
                    'title'   => 'Unknown action',
                    'user'    => $user,
                    'heading' => 'Unknown action',
                    'message' => 'Go back, reload the page and try again.',
                ]);
                exit;
        }
        redirect($accountPath($account->id));
    } catch (ValidationException $e) {
        $errors = $e->errors();
    }
}

if ($account === null) {
    render('admin/user-create', [
        'title'  => 'Add account',
        'user'   => $user,
        'wards'  => $service->wards($user),
        'values' => $values,
        'errors' => $errors,
        'back'   => $back,
        'list'   => $list,
    ]);
    exit;
}

// One-time: read and remove at once, so a reload or Back never shows the password again.
$temporaryPassword = TemporaryPasswordSession::take($account->id);

render('admin/user-edit', [
    'title'             => $account->username,
    'user'              => $user,
    'account'           => $account,
    'isOwnAccount'      => $account->id === $user->id,
    'wards'             => $service->wards($user),
    'wardId'            => $values['ward_id'],
    'errors'            => $errors,
    'temporaryPassword' => $temporaryPassword,
    'back'              => $back,
    'list'              => $list,
]);
