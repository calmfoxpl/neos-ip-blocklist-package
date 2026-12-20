<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Core\Net;

/**
 * One IP address, IPv4 or IPv6, in the one spelling this package compares and stores.
 *
 * The same address can be written in many ways ("::1", "0:0:0:0:0:0:0:1", an IPv4 address
 * wrapped in IPv6 as "::ffff:192.0.2.7"). A blocklist that compared the spellings would be
 * walked around by changing the spelling, so everything is reduced to the packed bytes and
 * printed back from them.
 */
final class Address
{
    /** Networks that are not the public internet: the machine itself, private networks, carrier NAT. */
    private const INTERNAL = [
        '127.0.0.0/8',
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
        '169.254.0.0/16',
        '100.64.0.0/10',
        '::1',
        'fc00::/7',
        'fe80::/10',
    ];

    private function __construct(private readonly string $bytes)
    {
    }

    /** Null for anything that is not an address: the caller decides what an unreadable one means. */
    public static function fromString(string $input): ?self
    {
        $input = trim($input);
        if (str_starts_with($input, '[') && str_ends_with($input, ']')) {
            $input = substr($input, 1, -1);
        }
        // "fe80::1%eth0": the zone names a network card of the server, not a part of the address
        $zone = strpos($input, '%');
        if (false !== $zone) {
            $input = substr($input, 0, $zone);
        }
        if (false === filter_var($input, \FILTER_VALIDATE_IP)) {
            return null;
        }
        $bytes = inet_pton($input);
        if (false === $bytes) {
            return null;
        }
        // an IPv4 address that arrived over a dual-stack socket is still that IPv4 address
        if (16 === \strlen($bytes) && str_starts_with($bytes, str_repeat("\0", 10) . "\xff\xff")) {
            $bytes = substr($bytes, 12);
        }

        return new self($bytes);
    }

    public static function fromBytes(string $bytes): self
    {
        if (!\in_array(\strlen($bytes), [4, 16], true)) {
            throw new \InvalidArgumentException('An address is 4 or 16 bytes long.');
        }

        return new self($bytes);
    }

    public function bytes(): string
    {
        return $this->bytes;
    }

    /** 4 or 6. */
    public function version(): int
    {
        return 4 === \strlen($this->bytes) ? 4 : 6;
    }

    /** 32 or 128. */
    public function bits(): int
    {
        return 8 * \strlen($this->bytes);
    }

    /**
     * Whether this is an address no visitor from the internet can have. A site that sees its
     * visitors under one usually sits behind a proxy it has not been told about, and then
     * every visitor has the same address.
     */
    public function isInternal(): bool
    {
        foreach (self::INTERNAL as $network) {
            if (Range::fromString($network)?->contains($this)) {
                return true;
            }
        }

        return false;
    }

    public function equals(self $other): bool
    {
        return $this->bytes === $other->bytes;
    }

    public function toString(): string
    {
        return (string) inet_ntop($this->bytes);
    }
}
