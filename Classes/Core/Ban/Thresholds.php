<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Core\Ban;

/**
 * When failed sign-ins turn into a block, and for how long.
 *
 * So many failures within so many minutes block the address. The first block is short, because
 * the first offender is usually somebody who forgot a password; an address that comes back and
 * does it again within the memory gets the next, longer step. A script that guesses for days
 * ends up at the last step and stays there.
 */
final class Thresholds
{
    public const DEFAULT_ATTEMPTS = 5;
    public const DEFAULT_WINDOW_MINUTES = 15;
    /** One hour, one day, one week. */
    public const DEFAULT_BAN_MINUTES = [60, 1440, 10080];
    public const DEFAULT_MEMORY_DAYS = 30;

    /** @var list<int> */
    private array $banMinutes;

    /**
     * @param list<int> $banMinutes the length of the first, second, ... block; 0 is a block that never ends
     */
    public function __construct(
        private readonly int $attempts = self::DEFAULT_ATTEMPTS,
        private readonly int $windowMinutes = self::DEFAULT_WINDOW_MINUTES,
        array $banMinutes = self::DEFAULT_BAN_MINUTES,
        private readonly int $memoryDays = self::DEFAULT_MEMORY_DAYS,
    ) {
        $banMinutes = array_values(array_filter($banMinutes, static fn ($minutes): bool => \is_int($minutes) && $minutes >= 0));
        $this->banMinutes = [] !== $banMinutes ? $banMinutes : self::DEFAULT_BAN_MINUTES;
    }

    /** Never fewer than two: one mistyped password must not lock anybody out. */
    public function attempts(): int
    {
        return max(2, $this->attempts);
    }

    public function windowMinutes(): int
    {
        return max(1, $this->windowMinutes);
    }

    public function memoryDays(): int
    {
        return max(1, $this->memoryDays);
    }

    /** The moment from which failures count towards the next block. */
    public function windowStart(int $now): int
    {
        return $now - 60 * $this->windowMinutes();
    }

    /** The moment from which earlier blocks make the next one longer. */
    public function memoryStart(int $now): int
    {
        return $now - 86400 * $this->memoryDays();
    }

    public function isReached(int $failuresInWindow): bool
    {
        return $failuresInWindow >= $this->attempts();
    }

    /**
     * The length of the block for an address that was blocked that many times before, within
     * the memory. 0 is a block that never ends.
     */
    public function minutesFor(int $earlierBlocks): int
    {
        return $this->banMinutes[min(max(0, $earlierBlocks), \count($this->banMinutes) - 1)];
    }

    /** When that block ends, as Unix time; null for one that never ends. */
    public function expiry(int $now, int $earlierBlocks): ?int
    {
        $minutes = $this->minutesFor($earlierBlocks);

        return 0 === $minutes ? null : $now + 60 * $minutes;
    }

    /** @return list<int> */
    public function banMinutes(): array
    {
        return $this->banMinutes;
    }
}
