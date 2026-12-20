<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Tests\Core\Http;

use Calmfox\IpBlocklist\Core\Http\Language;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LanguageTest extends TestCase
{
    #[DataProvider('headers')]
    public function testPick(string $header, string $expected): void
    {
        self::assertSame($expected, Language::pick($header, ['en', 'pl']));
    }

    /** @return iterable<string, array{string, string}> */
    public static function headers(): iterable
    {
        yield 'no header' => ['', 'en'];
        yield 'polish' => ['pl', 'pl'];
        yield 'polish with a region' => ['pl-PL,pl;q=0.9,en;q=0.8', 'pl'];
        yield 'english first' => ['en-GB,en;q=0.9,pl;q=0.8', 'en'];
        yield 'the higher quality wins, not the first' => ['en;q=0.5, pl;q=0.9', 'pl'];
        yield 'a language we do not have, then polish' => ['de-DE,de;q=0.9,pl;q=0.5', 'pl'];
        yield 'only languages we do not have' => ['de,fr;q=0.8', 'en'];
        yield 'anything' => ['*', 'en'];
        yield 'nonsense' => [';;;,q=,', 'en'];
    }
}
