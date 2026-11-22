<?php

declare(strict_types=1);

namespace PharmaFlow\Service;

use LogicException;
use PDO;
use PDOException;
use PharmaFlow\Database;
use PharmaFlow\Model\AccountsPage;
use PharmaFlow\Model\Page;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\TemporaryCredentials;
use PharmaFlow\Model\User;
use PharmaFlow\Model\UserFilter;
use PharmaFlow\Model\Ward;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\Repository\WardRepository;
use PharmaFlow\ValidationException;
use Throwable;

/**
 * Administrator side of user accounts (M6): create, ward change, deactivate/reactivate, reset password.
 * Deactivate, reset and ward change increment session_version, which ends the user's open sessions at once
 * (ADR-013). Accounts are never deleted; username and role are fixed. Every method is for administrators only.
 * Two administrators editing one account: the last save wins (accepted, SPEC section 10).
 */
final class UserService
{
    private const UNIQUE_VIOLATION = '23505';

    private readonly PDO $pdo;
    private readonly UserRepository $users;
    private readonly WardRepository $wards;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::get();
        $this->users = new UserRepository($this->pdo);
        $this->wards = new WardRepository($this->pdo);
    }

    /** @return list<User> active first, then by username */
    public function accounts(User $admin): array
    {
        self::assertAdmin($admin);
        return $this->users->all();
    }

    /** S5: one page of accounts in list order, after search and filters (paged here, ADR-017). */
    public function accountsPage(User $admin, UserFilter $filter, int $page): AccountsPage
    {
        $wards = $this->wards($admin);
        $filter = $filter->withKnownWard(array_map(static fn (Ward $ward): int => $ward->id, $wards));
        $matching = array_values(array_filter($this->accounts($admin), $filter->matches(...)));
        return new AccountsPage(Page::of($matching, $page), $wards, $filter);
    }

    /** @return list<Ward> by name */
    public function wards(User $admin): array
    {
        self::assertAdmin($admin);
        return $this->wards->all();
    }

    public function find(User $admin, int $id): ?User
    {
        self::assertAdmin($admin);
        return $this->users->findById($id);
    }

    /**
     * Creates an active account with a temporary password that must be changed at first sign-in.
     * The plain password is returned once and never stored.
     * @throws ValidationException username, role, ward_id
     */
    public function create(User $admin, string $username, string $role, ?int $wardId): TemporaryCredentials
    {
        self::assertAdmin($admin);
        $username = UserRules::cleanUsername($username);
        $roleValue = Role::tryFrom($role);
        $usernameError = UserRules::usernameError($username)
            ?? ($this->users->findByUsername($username) !== null ? UserRules::USERNAME_TAKEN : null);
        $errors = array_filter([
            'username' => $usernameError,
            'role'     => UserRules::roleError($role),
            'ward_id'  => $roleValue === null ? null : $this->wardError($roleValue, $wardId),
        ], static fn (?string $error): bool => $error !== null);
        if ($errors !== [] || $roleValue === null) {
            throw new ValidationException($errors);
        }

        $password = UserRules::temporaryPassword();
        try {
            $id = $this->users->create($username, self::hash($password), $roleValue, $wardId);
        } catch (PDOException $e) {
            // Two administrators creating the same username at once: the unique index decides.
            if ($e->getCode() === self::UNIQUE_VIOLATION) {
                throw new ValidationException(['username' => UserRules::USERNAME_TAKEN]);
            }
            throw $e;
        }
        return new TemporaryCredentials($id, $username, $password);
    }

    /**
     * Moves a nurse to another ward and ends their sessions; the same ward changes nothing.
     * Existing orders keep their original ward.
     * @return bool whether the ward changed (false: it was already that ward, UX review #29)
     * @throws ValidationException ward_id
     */
    public function changeWard(User $admin, int $id, ?int $wardId): bool
    {
        self::assertAdmin($admin);
        return $this->transaction(function () use ($id, $wardId): bool {
            $user = $this->lock($id);
            $error = $user->role->requiresWard()
                ? $this->wardError($user->role, $wardId)
                : UserRules::WARD_NOT_ALLOWED;
            if ($error !== null) {
                throw new ValidationException(['ward_id' => $error]);
            }
            if ($wardId === $user->wardId) {
                return false;
            }
            $this->users->updateWard($id, (int) $wardId);
            return true;
        });
    }

    /**
     * The last active administrator can't be deactivated, so someone can always manage accounts. Every
     * active admin row is locked first, so two admins deactivating each other can't both succeed.
     * @throws ValidationException form: own account, or the last active administrator
     */
    public function deactivate(User $admin, int $id): void
    {
        self::assertAdmin($admin);
        if ($id === $admin->id) {
            throw new ValidationException(['form' => UserRules::OWN_DEACTIVATE], UserRules::OWN_DEACTIVATE);
        }
        $this->transaction(function () use ($id): void {
            $target = $this->users->findById($id) ?? throw new LogicException("User $id not found.");
            if ($target->role === Role::Admin) {   // role never changes, so reading it unlocked is safe
                $activeAdmins = $this->users->lockActiveAdmins();
                if ($activeAdmins === [$id]) {
                    throw new ValidationException(['form' => UserRules::LAST_ADMIN], UserRules::LAST_ADMIN);
                }
            }
            $this->lock($id);
            $this->users->deactivate($id);
        });
    }

    public function reactivate(User $admin, int $id): void
    {
        self::assertAdmin($admin);
        $this->transaction(function () use ($id): void {
            $this->lock($id);
            $this->users->reactivate($id);
        });
    }

    /**
     * New temporary password (returned once), forced change at next sign-in, sessions ended.
     * Allowed on a deactivated account, which stays inactive.
     * @throws ValidationException form: administrators change their own password on Change password
     */
    public function resetPassword(User $admin, int $id): string
    {
        self::assertAdmin($admin);
        if ($id === $admin->id) {
            throw new ValidationException(['form' => UserRules::OWN_RESET], UserRules::OWN_RESET);
        }
        $password = UserRules::temporaryPassword();
        $hash = self::hash($password);
        $this->transaction(function () use ($id, $hash): void {
            $this->lock($id);
            $this->users->resetPassword($id, $hash);
        });
        return $password;
    }

    /** Rule check plus "the ward exists". */
    private function wardError(Role $role, ?int $wardId): ?string
    {
        $error = UserRules::wardError($role, $wardId);
        if ($error === null && $wardId !== null && !$this->wards->exists($wardId)) {
            return UserRules::WARD_UNKNOWN;
        }
        return $error;
    }

    private function lock(int $id): User
    {
        return $this->users->lockOne($id) ?? throw new LogicException("User $id not found.");
    }

    private static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, AuthService::HASH_OPTIONS);
    }

    /** @param callable(): void $work */
    /** Runs $work in one transaction and returns its result. */
    private function transaction(callable $work): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $work();
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    private static function assertAdmin(User $user): void
    {
        if ($user->role !== Role::Admin) {
            throw new LogicException('Only administrators can manage user accounts.');
        }
    }
}
