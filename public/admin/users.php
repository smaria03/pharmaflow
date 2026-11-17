<?php

declare(strict_types=1);

// Placeholder until M6 is implemented. Guarded so M9's role checks can be tested.

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\Role;

$user = Auth::requireRole(Role::Admin);
render('placeholder', ['title' => "User accounts", 'user' => $user]);
