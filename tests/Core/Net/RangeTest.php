<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Tests\Core\Net;

use Calmfox\IpBlocklist\Core\Net\Address;
use Calmfox\IpBlocklist\Core\Net\Range;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RangeTest extends TestCase
{
    #[DataProvider('spellings')]
    public function testARangeIsShownAsWhatItReallyCovers(string $input, string $shown): void
    {
        self::assertSame($shown, Range::fromString($input)?->toString());
    }

    /** @return iterable<string, array{string, string}> */
    public static function spellings(): iterable
    {
        yield 'a single address' => ['203.0.113.7', '203.0.113.7'];
        yield 'a /32 is a single address' => ['203.0.113.7/32', '203.0.113.7'];
        yield 'host bits are dropped' => ['203.0.113.77/24', '203.0.113.0/24'];
        yield 'a prefix inside a byte' => ['203.0.113.77/26', '203.0.113.64/26'];
        yield 'ipv6 network' => ['2001:db8:1:2:3:4:5:6/64', '2001:db8:1:2::/64'];
        yield 'ipv6 single' => ['2001:db8::1/128', '2001:db8::1'];
        yield 'everything' => ['1.2.3.4/0', '0.0.0.0/0'];
    }

    #[DataProvider('invalid')]
    public function testWhatIsNotARangeIsRefused(string $input): void
    {
        self::assertNull(Range::fromString($input));
    }

    /** @return iterable<string, array{string}> */
    public static function invalid(): iterable
    {
        yield 'empty' => [''];
        yield 'too many bits v4' => ['203.0.113.0/33'];
        yield 'too many bits v6' => ['2001:db8::/129'];
        yield 'negative bits' => ['203.0.113.0/-1'];
        yield 'bits are not a number' => ['203.0.113.0/abc'];
        yield 'no bits' => ['203.0.113.0/'];
        yield 'a netmask' => ['203.0.113.0/255.255.255.0'];
        yield 'not an address' => ['example.com/24'];
    }

    public function testContains(): void
    {
        $range = Range::fromString('203.0.113.64/26');
        self::assertNotNull($range);

        self::assertTrue($range->contains(self::address('203.0.113.64')));
        self::assertTrue($range->contains(self::address('203.0.113.127')));
        self::assertFalse($range->contains(self::address('203.0.113.63')));
        self::assertFalse($range->contains(self::address('203.0.113.128')));
    }

    public function testAnIpv4RangeNeverContainsAnIpv6AddressAndTheOtherWayRound(): void
    {
        self::assertFalse(Range::fromString('0.0.0.0/0')?->contains(self::address('2001:db8::1')));
        self::assertFalse(Range::fromString('::/0')?->contains(self::address('203.0.113.7')));
        // except the IPv4 address that only looks like IPv6
        self::assertTrue(Range::fromString('203.0.113.0/24')?->contains(self::address('::ffff:203.0.113.7')));
    }

    public function testTheNetworkAroundAnAddress(): void
    {
        $range = Range::around(self::address('2a01:110:1:2:aaaa:bbbb:cccc:dddd'), 64);

        self::assertSame('2a01:110:1:2::/64', $range->toString());
        self::assertTrue($range->contains(self::address('2a01:110:1:2::1')));
        self::assertFalse($range->contains(self::address('2a01:110:1:3::1')));
        self::assertSame('203.0.113.7', Range::single(self::address('203.0.113.7'))->toString());
    }

    public function testCovers(): void
    {
        $wide = Range::fromString('203.0.113.0/24');
        $narrow = Range::fromString('203.0.113.7');
        self::assertNotNull($wide);
        self::assertNotNull($narrow);

        self::assertTrue($wide->covers($narrow));
        self::assertTrue($wide->covers($wide));
        self::assertFalse($narrow->covers($wide));
        self::assertFalse($wide->covers(Range::fromString('203.0.112.0/23') ?? $narrow));
    }

    #[DataProvider('widths')]
    public function testANetworkWideEnoughToBeATypoIsFlagged(string $input, bool $tooWide): void
    {
        self::assertSame($tooWide, Range::fromString($input)?->isTooWide());
    }

    /** @return iterable<string, array{string, bool}> */
    public static function widths(): iterable
    {
        yield 'v4 /8 is the widest' => ['10.0.0.0/8', false];
        yield 'v4 /7' => ['10.0.0.0/7', true];
        yield 'v4 everything' => ['0.0.0.0/0', true];
        yield 'v6 /16 is the widest' => ['2001::/16', false];
        yield 'v6 /15' => ['2001::/15', true];
        yield 'a single address' => ['203.0.113.7', false];
    }

    private static function address(string $input): Address
    {
        $address = Address::fromString($input);
        self::assertNotNull($address);

        return $address;
    }
}
