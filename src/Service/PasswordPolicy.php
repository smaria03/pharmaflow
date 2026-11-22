<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

/** Rules for a new password (M9): at least 10 characters, not the current one, typed twice. */
final class PasswordPolicy
{
    public const MIN_LENGTH = 10;

    /** @return array<string, string> field => message; empty when the new password is acceptable */
    public static function errors(
        string $currentHash,
        #[\SensitiveParameter] string $new,
        #[\SensitiveParameter] string $confirm,
    ): array
    {
        $errors = [];
        if (mb_strlen($new, 'UTF-8') < self::MIN_LENGTH) {
            $errors['new_password'] = 'Use at least ' . self::MIN_LENGTH . ' characters';
        } elseif (password_verify($new, $currentHash)) {
            $errors['new_password'] = 'Choose a password different from the current one';
        }
        if ($new !== $confirm) {
            $errors['confirm_password'] = 'The two passwords do not match';
        }
        return $errors;
    }
}
