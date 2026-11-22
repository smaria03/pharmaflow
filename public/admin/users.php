<?php

declare(strict_types=1);

// Screen 11: User accounts (M6). Active accounts first, then by username; inactive ones last, labelled.

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\Role;
use PharmaFlow\Service\UserService;

$user = Auth::requireRole(Role::Admin);

render('admin/users', [
    'title'    => 'User accounts',
    'user'     => $user,
    'accounts' => (new UserService())->accounts($user),
]);
