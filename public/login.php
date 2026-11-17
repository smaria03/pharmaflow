<?php

declare(strict_types=1);

// Screen 1: Sign in (M9).

require __DIR__ . '/../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Service\AuthService;
use PharmaFlow\ValidationException;

$current = Auth::currentUser();
if ($current !== null) {
    redirect($current->mustChangePassword ? '/change-password.php' : $current->role->homePath());
}

$username = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = is_string($_POST['username'] ?? null) ? $_POST['username'] : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    try {
        $user = (new AuthService())->login($username, $password);
        Auth::login($user);
        redirect($user->mustChangePassword ? '/change-password.php' : $user->role->homePath());
    } catch (ValidationException $e) {
        $errors = $e->errors();
    }
}

render('login', ['title' => 'Sign in', 'username' => $username, 'errors' => $errors]);
