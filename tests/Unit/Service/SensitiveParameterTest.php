<?php

declare(strict_types=1);

namespace PharmaFlow\Tests\Unit\Service;

use PharmaFlow\Model\TemporaryCredentials;
use PharmaFlow\Service\AuthService;
use PharmaFlow\Service\PasswordPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionParameter;
use SensitiveParameter;

/**
 * NF3: plain passwords never appear in a logged stack trace. Every parameter that carries one is
 * marked #[\SensitiveParameter], so PHP shows it as Object(SensitiveParameterValue) in traces.
 */
final class SensitiveParameterTest extends TestCase
{
    public static function passwordParameters(): iterable
    {
        yield 'login password'        => [AuthService::class, 'login', 'password'];
        yield 'change current'        => [AuthService::class, 'changePassword', 'current'];
        yield 'change new'            => [AuthService::class, 'changePassword', 'new'];
        yield 'change confirm'        => [AuthService::class, 'changePassword', 'confirm'];
        yield 'policy new'            => [PasswordPolicy::class, 'errors', 'new'];
        yield 'policy confirm'        => [PasswordPolicy::class, 'errors', 'confirm'];
        yield 'temporary credentials' => [TemporaryCredentials::class, '__construct', 'password'];
    }

    #[DataProvider('passwordParameters')]
    public function testPasswordParameterIsSensitive(string $class, string $method, string $parameter): void
    {
        $reflection = new ReflectionParameter([$class, $method], $parameter);
        $this->assertNotEmpty($reflection->getAttributes(SensitiveParameter::class), "$class::$method(\$$parameter)");
    }
}
