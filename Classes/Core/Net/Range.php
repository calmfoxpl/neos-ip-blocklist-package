<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Core\Net;

/**
 * A single address or a network in CIDR notation ("203.0.113.0/24", "2001:db8::/32").
 *
 * Kept as the network's first address and the number of leading bits that count. Whatever is
 * typed after those bits is dropped: "203.0.113.77/24" is the network 203.0.113.0/24, and is
 * shown that way, so that the list says what is really blocked.
 */
final class Range
{
    /** A wider network than this is a typo far more often than an intention: /8 is 16 million addresses. */
    public const WIDEST_V4 = 8;
    public const WIDEST_V6 = 16;

    private function __construct(private readonly Address $network, private readonly int $prefix)
    {
    }

    /** "address" or "address/bits"; null for anything else. */
    public static function fromString(string $input): ?self
    {
        $input = trim($input);
        $slash = strrpos($input, '/');
        if (false === $slash) {
            $address = Address::fromString($input);

            return null !== $address ? new self($address, $address->bits()) : null;
        }

        $address = Address::fromString(substr($input, 0, $slash));
        $prefix = substr($input, $slash + 1);
        if (null === $address || 1 !== preg_match('/^\d{1,3}$/', $prefix) || (int) $prefix > $address->bits()) {
            return null;
        }

        return self::around($address, (int) $prefix);
    }

    /** The network of that many leading bits that the address belongs to. */
    public static function around(Address $address, int $prefix): self
    {
        $prefix = max(0, min($address->bits(), $prefix));

        return new self(Address::fromBytes(self::mask($address->bytes(), $prefix)), $prefix);
    }

    public static function single(Address $address): self
    {
        return new self($address, $address->bits());
    }

    public function contains(Address $address): bool
    {
        return $address->version() === $this->network->version()
            && self::mask($address->bytes(), $this->prefix) === $this->network->bytes();
    }

    /** Whether every address of the other range is in this one. */
    public function covers(self $other): bool
    {
        return $other->prefix >= $this->prefix && $this->contains($other->network);
    }

    public function version(): int
    {
        return $this->network->version();
    }

    public function prefix(): int
    {
        return $this->prefix;
    }

    public function isSingle(): bool
    {
        return $this->prefix === $this->network->bits();
    }

    public function isTooWide(): bool
    {
        return $this->prefix < (4 === $this->version() ? self::WIDEST_V4 : self::WIDEST_V6);
    }

    /** A single address without "/32" or "/128", a network with its bits. */
    public function toString(): string
    {
        return $this->isSingle() ? $this->network->toString() : $this->network->toString() . '/' . $this->prefix;
    }

    private static function mask(string $bytes, int $prefix): string
    {
        $whole = intdiv($prefix, 8);
        $rest = $prefix % 8;
        $masked = substr($bytes, 0, $whole);
        if ($rest > 0) {
            $masked .= \chr(\ord($bytes[$whole]) & (0xff << (8 - $rest) & 0xff));
        }

        return str_pad($masked, \strlen($bytes), "\0");
    }
}
