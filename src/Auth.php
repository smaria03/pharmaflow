<?php

declare(strict_types=1);

namespace PharmaFlow;

use PharmaFlow\Model\AccessDecision;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\UserRepository;

/**
 * Session side of sign-in (M9, SPEC section 4). Pages call requireRole() / requireLogin() first.
 * The user row is re-read on every request; the session ends when the user is inactive, when
 * users.session_version changed, or after the role's idle timeout. Polls (?fragment=1) are not activity.
 */
final class Auth
{
    private const KEY = 'auth';
    public const EXPIRED_MESSAGE = 'Your session expired, please sign in again';
    public const ENDED_MESSAGE = 'You have been signed out. Please sign in again.';

    /** Starts a signed-in session for a user whose credentials were just checked. */
    public static function login(User $user, ?int $now = null): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION[CSRF_FIELD]);
        $_SESSION[self::KEY] = [
            'user_id'         => $user->id,
            'session_version' => $user->sessionVersion,
            'last_activity'   => $now ?? time(),
        ];
    }

    /** Ends the session: clears all session data and issues a new session id. */
    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /**
     * The signed-in user, or null. Ends the session (with a flash message for the login page)
     * when it is no longer valid.
     * @param bool $isActivity false for polling requests, which must not extend the session
     */
    public static function currentUser(bool $isActivity = true, ?int $now = null): ?User
    {
        $auth = $_SESSION[self::KEY] ?? null;
        if (!is_array($auth) || !isset($auth['user_id'], $auth['session_version'], $auth['last_activity'])) {
            return null;
        }
        $now ??= time();

        $user = (new UserRepository(Database::get()))->findById((int) $auth['user_id']);
        if ($user === null || !$user->isActive || $user->sessionVersion !== (int) $auth['session_version']) {
            self::endSession(self::ENDED_MESSAGE);
            return null;
        }
        if ($now - (int) $auth['last_activity'] > $user->role->idleTimeoutSeconds()) {
            self::endSession(self::EXPIRED_MESSAGE);
            return null;
        }
        if ($isActivity) {
            $_SESSION[self::KEY]['last_activity'] = $now;
        }
        TemporaryPasswordSession::forgetExpired($now);
        return $user;
    }

    /**
     * After the user changed their own password: keep this session valid (SPEC section 4), under a new
     * session id and CSRF token, as after sign-in. Anyone holding the old id is no longer signed in.
     */
    public static function refreshSessionVersion(int $sessionVersion): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION[CSRF_FIELD]);
        if (isset($_SESSION[self::KEY]) && is_array($_SESSION[self::KEY])) {
            $_SESSION[self::KEY]['session_version'] = $sessionVersion;
        }
    }

    /**
     * Guard for a page used by the given roles. Returns the user, or stops the request:
     * redirect to login (HTTP 401 for polls), redirect to Change password, or HTTP 403.
     */
    public static function requireRole(Role ...$roles): User
    {
        return self::guard(array_values($roles), false);
    }

    /** Guard for pages open to every signed-in user, including one who must change their password. */
    public static function requireLogin(): User
    {
        return self::guard([], true);
    }

    /** Whether this is a polling request (?fragment=1). */
    public static function isPoll(): bool
    {
        return isset($_GET['fragment']);
    }

    /** @param list<Role> $roles */
    private static function guard(array $roles, bool $isChangePasswordPage): User
    {
        $isPoll = self::isPoll();
        $user = self::currentUser(!$isPoll);

        switch (AccessDecision::for($user, $roles, $isChangePasswordPage)) {
            case AccessDecision::Allow:
                // Signed-in pages hold patient-care data: never cached, so Back after sign-out
                // shows nothing. Set here, not left to php.ini's session.cache_limiter.
                if (!headers_sent()) {
                    header('Cache-Control: no-store, no-cache, must-revalidate');
                    header('Pragma: no-cache');
                }
                /** @var User $user */
                return $user;
            case AccessDecision::Login:
                if ($isPoll) {
                    http_response_code(401);
                    exit;
                }
                redirect('/login.php');
            case AccessDecision::ChangePassword:
                if ($isPoll) {
                    http_response_code(401);
                    exit;
                }
                redirect('/change-password.php');
            case AccessDecision::Forbidden:
                /** @var User $user */
                self::forbidden($user);
        }
    }

    /** HTTP 403 with the friendly "You don't have access to this page" screen, then stop. */
    public static function forbidden(User $user): never
    {
        http_response_code(403);
        render('forbidden', ['title' => 'No access', 'user' => $user]);
        exit;
    }

    private static function endSession(string $message): void
    {
        self::logout();
        flash('info', $message);
    }
}
