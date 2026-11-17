<?php

declare(strict_types=1);

// Placeholder until M1 is implemented. Guarded so M9's role checks can be tested.

require __DIR__ . '/../../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Model\Role;

$user = Auth::requireRole(Role::Nurse);
render('placeholder', ['title' => "New order", 'user' => $user]);
