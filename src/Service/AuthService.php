<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

use PharmaFlow\Database;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\SessionEndedException;
use PharmaFlow\ValidationException;

/** Sign-in and password change (M9). Session handling lives in PharmaFlow\Auth. */
final class AuthService
{
    public const GENERIC_ERROR = 'Username or password is incorrect';

    /**
     * One hashing setting for every password (seed, sign-in, change, M6 reset). Fixed explicitly because
     * PHP 8.1 (FEUP) defaults to cost 10 and PHP 8.4+ to 12; DUMMY_HASH must cost the same as real hashes.
     */
    public const HASH_OPTIONS = ['cost' => 12];

    /** Cost-12 hash of a random string nobody knows; verified when the username is unknown (equal timing). */
    private const DUMMY_HASH = '$2y$12$F4L9iGyrQ9rIzPbaUW70I.gCvpI55ipAjj1A2wukalP1PU0lyza5.';

    private readonly UserRepository $users;

    public function __construct(?UserRepository $users = null)
    {
        $this->users = $users ?? new UserRepository(Database::get());
    }

    /**
     * Checks the credentials. Every failure (unknown user, wrong password, deactivated account)
     * throws the same generic error, so nobody can learn which usernames exist.
     */
    public function login(string $username, #[\SensitiveParameter] string $password): User
    {
        $username = strtolower(trim($username));
        $errors = [];
        if ($username === '') {
            $errors['username'] = 'Enter your username';
        }
        if ($password === '') {
            $errors['password'] = 'Enter your password';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $user = $this->users->findByUsername($username);
        // Verify against a dummy hash when the user is unknown, so the response time is the same.
        $valid = password_verify($password, $user?->passwordHash ?? self::DUMMY_HASH);

        if ($user === null || !$valid || !$user->isActive) {
            throw new ValidationException(['form' => self::GENERIC_ERROR], self::GENERIC_ERROR);
        }
        return $user;
    }

    /**
     * Sets a new password chosen by the user. $sessionUser is the user as the current session knows it
     * (Auth::requireLogin). If the account was deactivated or its session_version changed since (an
     * administrator's reset, deactivation or ward change), nothing is saved and SessionEndedException is
     * thrown, so the administrator's action always stands. The UPDATE carries the same condition, which
     * also covers a change between this check and the save. Returns the new session_version, which the
     * caller stores in the current session so the user stays signed in (SPEC section 4).
     * @throws ValidationException current_password, new_password, confirm_password
     * @throws SessionEndedException
     */
    public function changePassword(
        User $sessionUser,
        #[\SensitiveParameter] string $current,
        #[\SensitiveParameter] string $new,
        #[\SensitiveParameter] string $confirm,
    ): int
    {
        $user = $this->users->findById($sessionUser->id);
        if ($user === null || !$user->isActive || $user->sessionVersion !== $sessionUser->sessionVersion) {
            throw new SessionEndedException();
        }

        $errors = [];
        if (!password_verify($current, $user->passwordHash)) {
            $errors['current_password'] = 'Current password is incorrect';
        } else {
            $errors = PasswordPolicy::errors($user->passwordHash, $new, $confirm);
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $hash = password_hash($new, PASSWORD_BCRYPT, self::HASH_OPTIONS);
        return $this->users->updatePassword($user->id, $hash, $sessionUser->sessionVersion)
            ?? throw new SessionEndedException();
    }
}
