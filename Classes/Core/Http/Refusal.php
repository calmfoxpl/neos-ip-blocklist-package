<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Core\Http;

use Calmfox\IpBlocklist\Core\Rules\Rule;

/**
 * What a blocked request is answered with.
 *
 * A block that the package set itself after failed sign-ins and that ends on its own is
 * "429 Too Many Requests" with the time to wait: the person behind it is usually somebody who
 * forgot a password, and should learn that waiting helps. Everything else is a plain
 * "403 Forbidden", which says nothing about why or until when.
 */
final class Refusal
{
    private function __construct(public readonly int $status, public readonly ?int $retryAfter)
    {
    }

    public static function of(Rule $rule, int $now): self
    {
        if ($rule->automatic && null !== $rule->expiresAt) {
            return new self(429, max(1, $rule->expiresAt - $now));
        }

        return new self(403, null);
    }

    public function isTemporary(): bool
    {
        return null !== $this->retryAfter;
    }

    /** The wait in whole minutes, rounded up, so that "1 minute" is never a lie by 59 seconds. */
    public function minutes(): int
    {
        return null === $this->retryAfter ? 0 : (int) ceil($this->retryAfter / 60);
    }
}
