<?php

declare(strict_types=1);

namespace PharmaFlow\Model;

/**
 * A temporary password just issued for an account (M6: create or reset). It exists only in memory and is
 * shown once to the administrator; the database keeps only its hash.
 */
final class TemporaryCredentials
{
    public function __construct(
        public readonly int $userId,
        public readonly string $username,
        #[\SensitiveParameter] public readonly string $password,
    ) {
    }
}
