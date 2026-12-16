<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Integration;

use LogicException;
use PharmaFlow\Model\Role;
use PharmaFlow\Model\User;
use PharmaFlow\Repository\UserRepository;
use PharmaFlow\Service\AuthService;
use PharmaFlow\Service\UserRules;
use PharmaFlow\Service\UserService;
use PharmaFlow\ValidationException;

/** M6: the administrator lists and creates accounts. Seed: admin.01 (1), 8 more users, nurse.ort05 inactive. */
final class UserServiceTest extends DatabaseTestCase
{
    private UserService $service;
    private User $admin;

    protected function setUp(): void
    {
        static::reloadDatabase();   // tests add users
        $this->service = new UserService();
        $this->admin = $this->user(1);
    }

    private function user(int $id): User
    {
        $user = (new UserRepository(self::$pdo))->findById($id);
        $this->assertNotNull($user);
        return $user;
    }

    public function testAccountsListActiveFirstThenByUsername(): void
    {
        $usernames = array_map(static fn (User $u): string => $u->username, $this->service->accounts($this->admin));
        $this->assertSame([
            'admin.01', 'nurse.icu03', 'nurse.im01', 'nurse.onc01', 'nurse.ped01', 'nurse.sur02',
            'pharm.01', 'pharm.04', 'nurse.ort05',
        ], $usernames);
    }

    public function testWardsAreListedByName(): void
    {
        $names = array_map(static fn ($w): string => $w->name, $this->service->wards($this->admin));
        $this->assertSame('Cardiology', $names[0]);
        $this->assertCount(9, $names);   // A3: + Emergency
    }

    public function testCreateNurseStoresAccountThatMustChangeItsTemporaryPassword(): void
    {
        $credentials = $this->service->create($this->admin, '  Nurse.New ', 'nurse', 6);

        $this->assertSame('nurse.new', $credentials->username);
        $created = $this->user($credentials->userId);
        $this->assertSame(Role::Nurse, $created->role);
        $this->assertSame(6, $created->wardId);
        $this->assertTrue($created->isActive);
        $this->assertTrue($created->mustChangePassword);
        $this->assertSame(AuthService::HASH_OPTIONS['cost'], password_get_info($created->passwordHash)['options']['cost']);

        $signedIn = (new AuthService())->login('nurse.new', $credentials->password);
        $this->assertSame($credentials->userId, $signedIn->id);
    }

    public function testCreatePharmacistWithoutWard(): void
    {
        $credentials = $this->service->create($this->admin, 'pharm.09', 'pharmacist', null);
        $this->assertNull($this->user($credentials->userId)->wardId);
        $this->assertSame(UserRules::TEMPORARY_PASSWORD_LENGTH, strlen($credentials->password));
    }

    public function testDuplicateUsernameIsRejectedWhateverTheCase(): void
    {
        $this->assertCreateRejected(['username' => UserRules::USERNAME_TAKEN], 'PHARM.01', 'pharmacist', null);
    }

    public function testFieldErrorsAreReportedTogether(): void
    {
        $this->assertCreateRejected(
            ['username' => UserRules::USERNAME_FORMAT, 'role' => UserRules::ROLE_REQUIRED],
            'x',
            'boss',
            null
        );
    }

    public function testNurseNeedsAWardAndOthersMustNotHaveOne(): void
    {
        $this->assertCreateRejected(['ward_id' => UserRules::WARD_REQUIRED], 'nurse.noward', 'nurse', null);
        $this->assertCreateRejected(['ward_id' => UserRules::WARD_NOT_ALLOWED], 'pharm.ward', 'pharmacist', 2);
        $this->assertCreateRejected(['ward_id' => UserRules::WARD_NOT_ALLOWED], 'admin.ward', 'admin', 2);
    }

    public function testUnknownWardIsRejected(): void
    {
        $this->assertCreateRejected(['ward_id' => UserRules::WARD_UNKNOWN], 'nurse.ghost', 'nurse', 999);
    }

    public function testOnlyAdministratorsManageAccounts(): void
    {
        $pharmacist = $this->user(2);
        $calls = [
            fn () => $this->service->accounts($pharmacist),
            fn () => $this->service->find($pharmacist, 4),
            fn () => $this->service->create($pharmacist, 'sneaky', 'admin', null),
            fn () => $this->service->deactivate($this->user(4), 5),
            fn () => $this->service->reactivate($pharmacist, 9),
            fn () => $this->service->resetPassword($pharmacist, 4),
            fn () => $this->service->changeWard($pharmacist, 4, 2),
        ];
        foreach ($calls as $i => $call) {
            try {
                $call();
                $this->fail("call $i should have been refused");
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertNull((new UserRepository(self::$pdo))->findByUsername('sneaky'));
    }

    /** @param array<string, string> $expected */
    private function assertCreateRejected(array $expected, string $username, string $role, ?int $wardId): void
    {
        $count = (int) self::$pdo->query('SELECT count(*) FROM users')->fetchColumn();
        try {
            $this->service->create($this->admin, $username, $role, $wardId);
            $this->fail('create should have been rejected');
        } catch (ValidationException $e) {
            $this->assertSame($expected, $e->errors());
        }
        $this->assertSame($count, (int) self::$pdo->query('SELECT count(*) FROM users')->fetchColumn(), 'nothing saved');
    }
}
