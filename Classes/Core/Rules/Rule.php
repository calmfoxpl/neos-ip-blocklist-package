<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Core\Rules;

use Calmfox\IpBlocklist\Core\Http\Scope;
use Calmfox\IpBlocklist\Core\Net\Range;

/**
 * One line of the list as the request path needs it: a range, whether it blocks or allows,
 * how much of the site it covers, and until when.
 */
final class Rule
{
    public const BLOCK = 'block';
    public const ALLOW = 'allow';

    /** @var list<string> */
    public const KINDS = [self::BLOCK, self::ALLOW];

    /**
     * @param int|null $expiresAt Unix time; null never expires
     * @param bool $automatic added by the package after failed sign-ins, not by a person
     */
    public function __construct(
        public readonly Range $range,
        public readonly string $kind,
        public readonly string $scope,
        public readonly ?int $expiresAt,
        public readonly bool $automatic,
    ) {
    }

    public function isActive(int $now): bool
    {
        return null === $this->expiresAt || $this->expiresAt > $now;
    }

    /** @return array{0: string, 1: string, 2: string, 3: int|null, 4: bool} */
    public function toArray(): array
    {
        return [$this->range->toString(), $this->kind, $this->scope, $this->expiresAt, $this->automatic];
    }

    /** Null for a row that cannot be read, which is then no rule at all rather than an error on every request. */
    public static function fromArray(mixed $row): ?self
    {
        if (!\is_array($row) || !\is_string($row[0] ?? null)) {
            return null;
        }
        $range = Range::fromString($row[0]);
        $kind = $row[1] ?? null;
        $scope = $row[2] ?? null;
        $expiresAt = $row[3] ?? null;
        if (null === $range || !\in_array($kind, self::KINDS, true) || (null !== $expiresAt && !\is_int($expiresAt))) {
            return null;
        }
        // an allowed address has no scope; a block with one nobody knows is read as the strict one
        $scope = self::ALLOW === $kind ? '' : (\in_array($scope, Scope::ALL, true) ? $scope : Scope::SITE);

        return new self($range, $kind, $scope, $expiresAt, (bool) ($row[4] ?? false));
    }
}
