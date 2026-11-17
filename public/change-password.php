<?php

declare(strict_types=1);

// Screen 2: Change password (M9). Forced on first sign-in; also reachable from the top bar.

require __DIR__ . '/../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Service\AuthService;
use PharmaFlow\ValidationException;

$user = Auth::requireLogin();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $field = static fn (string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
    try {
        $version = (new AuthService())->changePassword(
            $user->id,
            $field('current_password'),
            $field('new_password'),
            $field('confirm_password')
        );
        Auth::refreshSessionVersion($version);
        flash('success', 'Your password has been changed.');
        redirect($user->role->homePath());
    } catch (ValidationException $e) {
        $errors = $e->errors();
    }
}

render('change-password', [
    'title'  => 'Change password',
    'user'   => $user,
    'forced' => $user->mustChangePassword,
    'errors' => $errors,
]);
