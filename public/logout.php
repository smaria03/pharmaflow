<?php

declare(strict_types=1);

// Sign out (POST only, from the top bar).

require __DIR__ . '/../src/bootstrap.php';

use PharmaFlow\Auth;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/');
}
csrf_check();
Auth::logout();
flash('info', 'You have signed out.');
redirect('/login.php');
