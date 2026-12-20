<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Tests\Core\Http;

use Calmfox\IpBlocklist\Core\Http\Refusal;
use Calmfox\IpBlocklist\Core\Http\Scope;
use Calmfox\IpBlocklist\Core\Net\Range;
use Calmfox\IpBlocklist\Core\Rules\Rule;
use PHPUnit\Framework\TestCase;

final class RefusalTest extends TestCase
{
    private const NOW = 1_800_000_000;

    public function testAnAutomaticBlockThatEndsSaysHowLongToWait(): void
    {
        $refusal = Refusal::of(self::rule(self::NOW + 3599, true), self::NOW);

        self::assertSame(429, $refusal->status);
        self::assertSame(3599, $refusal->retryAfter);
        self::assertTrue($refusal->isTemporary());
        self::assertSame(60, $refusal->minutes(), 'rounded up: 59 minutes and 59 seconds is not "59 minutes"');
    }

    public function testTheWaitIsNeverLessThanAMinuteInWords(): void
    {
        self::assertSame(1, Refusal::of(self::rule(self::NOW + 5, true), self::NOW)->minutes());
    }

    public function testEverythingElseIsAPlainRefusal(): void
    {
        foreach ([self::rule(null, false), self::rule(self::NOW + 3600, false), self::rule(null, true)] as $rule) {
            $refusal = Refusal::of($rule, self::NOW);
            self::assertSame(403, $refusal->status);
            self::assertNull($refusal->retryAfter);
            self::assertFalse($refusal->isTemporary());
        }
    }

    private static function rule(?int $expiresAt, bool $automatic): Rule
    {
        $range = Range::fromString('203.0.113.7');
        self::assertNotNull($range);

        return new Rule($range, Rule::BLOCK, Scope::LOGIN, $expiresAt, $automatic);
    }
}
