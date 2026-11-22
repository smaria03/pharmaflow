<?php

declare(strict_types=1);

namespace PharmaFlow;

use RuntimeException;

/**
 * Thrown when a signed-in user's action is refused because their account changed since the session
 * started: deactivated, password reset or ward changed (session_version, SPEC section 4, ADR-013).
 * Nothing was saved; the page ends the session and sends the user to sign in.
 */
final class SessionEndedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(Auth::ENDED_MESSAGE);
    }
}
