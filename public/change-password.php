<?php

declare(strict_types=1);

// Screen 2: Change password (M9). Forced on first sign-in; also reachable from the top bar.
// The save is refused, and the session ended, if an administrator changed the account meanwhile (M6).

require __DIR__ . '/../src/bootstrap.php';

use PharmaFlow\Auth;
use PharmaFlow\Service\AuthService;
use PharmaFlow\SessionEndedException;
use PharmaFlow\ValidationException;

$user = Auth::requireLogin();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $field = static fn (string $name): string => is_string($_POST[$name] ?? null) ? $_POST[$name] : '';
    try {
        $version = (new AuthService())->changePassword(
            $user,
            $field('current_password'),
            $field('new_password'),
            $field('confirm_password')
        );
        Auth::refreshSessionVersion($version);
        flash('success', 'Your password has been changed.');
        redirect($user->role->homePath());
    } catch (ValidationException $e) {
        $errors = $e->errors();
    } catch (SessionEndedException) {
        // An administrator reset, deactivated or moved this account meanwhile: their action stands.
        Auth::logout();
        flash('info', Auth::ENDED_MESSAGE);
        redirect('/login.php');
    }
}

render('change-password', [
    'title'  => 'Change password',
    'user'   => $user,
    'forced' => $user->mustChangePassword,
    'errors' => $errors,
]);
