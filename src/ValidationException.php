<?php

declare(strict_types=1);

namespace PharmaFlow;

use RuntimeException;

/** Thrown by services when input is invalid. Carries one message per form field. */
final class ValidationException extends RuntimeException
{
    /** @param array<string, string> $errors field name => message shown next to that field */
    public function __construct(
        private readonly array $errors,
        string $message = 'Please correct the errors below.'
    ) {
        parent::__construct($message);
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function has(string $field): bool
    {
        return isset($this->errors[$field]);
    }

    public function get(string $field): ?string
    {
        return $this->errors[$field] ?? null;
    }
}
