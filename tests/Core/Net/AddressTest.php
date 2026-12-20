<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Tests\Core\Net;

use Calmfox\IpBlocklist\Core\Net\Address;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AddressTest extends TestCase
{
    public function testTheSameAddressInAnySpellingIsOneAddress(): void
    {
        $plain = Address::fromString('2001:db8::1');
        self::assertNotNull($plain);
        foreach (['2001:0db8:0000:0000:0000:0000:0000:0001', '2001:DB8::1', '[2001:db8::1]', ' 2001:db8::1 ', '2001:db8::1%eth0'] as $spelling) {
            $other = Address::fromString($spelling);
            self::assertNotNull($other, $spelling);
            self::assertTrue($plain->equals($other), $spelling);
            self::assertSame('2001:db8::1', $other->toString());
        }
    }

    public function testAnIpv4AddressWrappedInIpv6IsThatIpv4Address(): void
    {
        $address = Address::fromString('::ffff:192.0.2.7');
        self::assertNotNull($address);
        self::assertSame(4, $address->version());
        self::assertSame('192.0.2.7', $address->toString());
    }

    #[DataProvider('notAddresses')]
    public function testWhatIsNotAnAddressIsRefused(string $input): void
    {
        self::assertNull(Address::fromString($input));
    }

    /** @return iterable<string, array{string}> */
    public static function notAddresses(): iterable
    {
        yield 'empty' => [''];
        yield 'a word' => ['localhost'];
        yield 'out of range' => ['300.1.1.1'];
        yield 'too short' => ['192.168.1'];
        yield 'with a port' => ['192.0.2.7:8080'];
        yield 'leading zeros' => ['192.0.2.007'];
        yield 'a network' => ['192.0.2.0/24'];
        yield 'markup' => ['<script>'];
    }

    #[DataProvider('internal')]
    public function testAddressesNoVisitorFromTheInternetCanHave(string $input, bool $internal): void
    {
        self::assertSame($internal, Address::fromString($input)?->isInternal());
    }

    /** @return iterable<string, array{string, bool}> */
    public static function internal(): iterable
    {
        yield 'loopback' => ['127.0.0.1', true];
        yield 'loopback v6' => ['::1', true];
        yield '10.x' => ['10.20.30.40', true];
        yield '172.16' => ['172.16.0.1', true];
        yield '172.31' => ['172.31.255.254', true];
        yield '172.32 is public' => ['172.32.0.1', false];
        yield '192.168' => ['192.168.65.1', true];
        yield 'link-local' => ['169.254.10.10', true];
        yield 'carrier NAT' => ['100.64.0.1', true];
        yield 'unique local v6' => ['fd12:3456::1', true];
        yield 'link-local v6' => ['fe80::1', true];
        yield 'public v4' => ['203.0.113.7', false];
        yield 'public v6' => ['2a01:110::1', false];
    }
}
