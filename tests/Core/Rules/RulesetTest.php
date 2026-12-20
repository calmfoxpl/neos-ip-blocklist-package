<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Tests\Core\Rules;

use Calmfox\IpBlocklist\Core\Http\Scope;
use Calmfox\IpBlocklist\Core\Net\Address;
use Calmfox\IpBlocklist\Core\Net\Range;
use Calmfox\IpBlocklist\Core\Rules\Rule;
use Calmfox\IpBlocklist\Core\Rules\Ruleset;
use PHPUnit\Framework\TestCase;

final class RulesetTest extends TestCase
{
    private const NOW = 1_800_000_000;

    public function testAnEmptyListBlocksNobody(): void
    {
        self::assertNull((new Ruleset())->blocking(self::address('203.0.113.7'), self::NOW));
        self::assertTrue((new Ruleset())->isEmpty());
    }

    public function testABlockedAddressAndABlockedNetwork(): void
    {
        $rules = new Ruleset([self::rule('203.0.113.7'), self::rule('198.51.100.0/24')]);

        self::assertNotNull($rules->blocking(self::address('203.0.113.7'), self::NOW));
        self::assertNotNull($rules->blocking(self::address('198.51.100.200'), self::NOW));
        self::assertNull($rules->blocking(self::address('203.0.113.8'), self::NOW));
    }

    public function testABlockEndsOnItsOwn(): void
    {
        $rules = new Ruleset([self::rule('203.0.113.7', expiresAt: self::NOW + 60)]);

        self::assertNotNull($rules->blocking(self::address('203.0.113.7'), self::NOW + 59));
        self::assertNull($rules->blocking(self::address('203.0.113.7'), self::NOW + 60));
    }

    public function testAnAllowedAddressIsNeverBlocked(): void
    {
        $rules = new Ruleset([
            self::rule('203.0.113.0/24'),
            self::rule('203.0.113.50', Rule::ALLOW, ''),
        ]);

        self::assertNull($rules->blocking(self::address('203.0.113.50'), self::NOW));
        self::assertTrue($rules->isAllowed(self::address('203.0.113.50'), self::NOW));
        self::assertNotNull($rules->blocking(self::address('203.0.113.51'), self::NOW));
    }

    public function testAnExceptionThatHasRunOutNoLongerProtects(): void
    {
        $rules = new Ruleset([
            self::rule('203.0.113.0/24'),
            self::rule('203.0.113.50', Rule::ALLOW, '', self::NOW - 1),
        ]);

        self::assertNotNull($rules->blocking(self::address('203.0.113.50'), self::NOW));
    }

    public function testTheStrictestBlockIsTheAnswer(): void
    {
        $rules = new Ruleset([
            self::rule('203.0.113.7', scope: Scope::LOGIN, expiresAt: self::NOW + 3600, automatic: true),
            self::rule('203.0.113.0/24', scope: Scope::SITE, expiresAt: self::NOW + 60),
        ]);
        self::assertSame(Scope::SITE, $rules->blocking(self::address('203.0.113.7'), self::NOW)?->scope);

        $sameScope = new Ruleset([
            self::rule('203.0.113.7', expiresAt: self::NOW + 60),
            self::rule('203.0.113.0/24'),
            self::rule('203.0.113.0/25', expiresAt: self::NOW + 3600),
        ]);
        self::assertNull($sameScope->blocking(self::address('203.0.113.7'), self::NOW)?->expiresAt, 'the block without an end outlasts the others');
    }

    public function testTheListSurvivesTheCache(): void
    {
        $rules = new Ruleset([
            self::rule('203.0.113.0/24', scope: Scope::LOGIN, expiresAt: self::NOW + 60, automatic: true),
            self::rule('2001:db8::/48'),
            self::rule('203.0.113.50', Rule::ALLOW, ''),
        ]);
        // what a cache does to it
        $restored = Ruleset::fromArray(json_decode((string) json_encode($rules->toArray()), true));

        self::assertSame($rules->toArray(), $restored->toArray());
        $rule = $restored->blocking(self::address('203.0.113.7'), self::NOW);
        self::assertNotNull($rule);
        self::assertTrue($rule->automatic);
        self::assertSame(Scope::LOGIN, $rule->scope);
        self::assertNull($restored->blocking(self::address('203.0.113.50'), self::NOW));
    }

    public function testRowsThatCannotBeReadAreNoRulesRatherThanAnError(): void
    {
        $rules = Ruleset::fromArray([
            'nonsense',
            ['not an address', Rule::BLOCK, Scope::SITE, null, false],
            ['203.0.113.7', 'ban', Scope::SITE, null, false],
            ['203.0.113.8', Rule::BLOCK, Scope::SITE, 'tomorrow', false],
            ['203.0.113.9', Rule::BLOCK, Scope::SITE, null, false],
        ]);

        self::assertCount(1, $rules->toArray());
        self::assertTrue(Ruleset::fromArray('nonsense')->isEmpty());
    }

    /** A scope nobody knows must not turn a block into no block. */
    public function testABlockWithAnUnknownScopeIsReadAsTheStrictOne(): void
    {
        $rules = Ruleset::fromArray([['203.0.113.7', Rule::BLOCK, 'everywhere', null, false]]);

        self::assertSame(Scope::SITE, $rules->blocking(self::address('203.0.113.7'), self::NOW)?->scope);
    }

    private static function rule(string $range, string $kind = Rule::BLOCK, string $scope = Scope::SITE, ?int $expiresAt = null, bool $automatic = false): Rule
    {
        $parsed = Range::fromString($range);
        self::assertNotNull($parsed);

        return new Rule($parsed, $kind, $scope, $expiresAt, $automatic);
    }

    private static function address(string $input): Address
    {
        $address = Address::fromString($input);
        self::assertNotNull($address);

        return $address;
    }
}
