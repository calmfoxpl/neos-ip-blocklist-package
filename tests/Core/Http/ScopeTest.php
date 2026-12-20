<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Tests\Core\Http;

use Calmfox\IpBlocklist\Core\Http\Scope;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ScopeTest extends TestCase
{
    public function testASiteBlockRefusesEverything(): void
    {
        foreach (['', 'en/features.html', 'neos/login', '_Resources/Static/x.css'] as $path) {
            self::assertTrue(Scope::refuses(Scope::SITE, $path, ['neos']), $path);
        }
    }

    #[DataProvider('paths')]
    public function testALoginBlockRefusesOnlyTheBackend(string $path, bool $refused): void
    {
        self::assertSame($refused, Scope::refuses(Scope::LOGIN, $path, ['neos', '/members/login/']));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function paths(): iterable
    {
        yield 'home' => ['', false];
        yield 'a page' => ['en/features.html', false];
        yield 'the backend' => ['neos', true];
        yield 'the sign-in page' => ['neos/login', true];
        yield 'a module' => ['neos/administration/users', true];
        yield 'with slashes around' => ['/neos/login/', true];
        yield 'whatever the case' => ['NEOS/Login', true];
        yield 'a page that only starts the same' => ['neos-conference.html', false];
        yield 'a second prefix' => ['members/login', true];
        yield 'below the second prefix' => ['members/login/reset', true];
        yield 'beside the second prefix' => ['members/profile', false];
    }

    public function testNoProtectedPathsMeansALoginBlockRefusesNoPage(): void
    {
        self::assertFalse(Scope::refuses(Scope::LOGIN, 'neos/login', []));
        self::assertFalse(Scope::refuses(Scope::LOGIN, 'neos/login', ['', '/']));
    }

    public function testAScopeNobodyKnowsIsTheStrictOne(): void
    {
        self::assertTrue(Scope::refuses('everywhere', 'en/features.html', ['neos']));
    }
}
