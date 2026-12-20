<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Core\Rules;

use Calmfox\IpBlocklist\Core\Http\Scope;
use Calmfox\IpBlocklist\Core\Net\Address;

/**
 * The whole list, asked one question per request: is this address blocked, and by what.
 *
 * An allow rule always wins. That is the point of having one: the office address must not be
 * locked out by a colleague who forgot a password, nor by a wide block somebody typed later.
 */
final class Ruleset
{
    /** @var list<Rule> */
    private array $rules;

    /** @param list<Rule> $rules */
    public function __construct(array $rules = [])
    {
        $this->rules = array_values($rules);
    }

    public function isAllowed(Address $address, int $now): bool
    {
        foreach ($this->rules as $rule) {
            if (Rule::ALLOW === $rule->kind && $rule->isActive($now) && $rule->range->contains($address)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The rule that blocks this address now, or null. When several do, the one that covers the
     * whole site counts before one that covers only the sign-in, and among equals the one that
     * lasts longest: the answer has to be the strictest thing that is true.
     */
    public function blocking(Address $address, int $now): ?Rule
    {
        if ($this->isAllowed($address, $now)) {
            return null;
        }

        $found = null;
        foreach ($this->rules as $rule) {
            if (Rule::BLOCK !== $rule->kind || !$rule->isActive($now) || !$rule->range->contains($address)) {
                continue;
            }
            if (null === $found || self::weight($rule) > self::weight($found)) {
                $found = $rule;
            }
        }

        return $found;
    }

    public function isEmpty(): bool
    {
        return [] === $this->rules;
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: int|null, 4: bool}> */
    public function toArray(): array
    {
        return array_map(static fn (Rule $rule): array => $rule->toArray(), $this->rules);
    }

    public static function fromArray(mixed $rows): self
    {
        $rules = [];
        foreach (\is_array($rows) ? $rows : [] as $row) {
            $rule = Rule::fromArray($row);
            if (null !== $rule) {
                $rules[] = $rule;
            }
        }

        return new self($rules);
    }

    /** @return array{0: int, 1: int} */
    private static function weight(Rule $rule): array
    {
        return [Scope::SITE === $rule->scope ? 1 : 0, $rule->expiresAt ?? \PHP_INT_MAX];
    }
}
