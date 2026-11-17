<?php

declare(strict_types=1);

// Start page: sends the signed-in user to their role's home (SPEC section 7), others to sign in.

require __DIR__ . '/../src/bootstrap.php';

use PharmaFlow\Auth;

$user = Auth::requireLogin();
redirect($user->mustChangePassword ? '/change-password.php' : $user->role->homePath());
