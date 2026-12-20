<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Service;

use Calmfox\IpBlocklist\Core\Ban\Thresholds;
use Calmfox\IpBlocklist\Core\Http\Scope;
use Neos\Flow\Annotations as Flow;

/**
 * The package's settings, read in one place and with the defaults decided in one place.
 *
 * @Flow\Scope("singleton")
 */
class Settings
{
    public const DEFAULT_IPV6_PREFIX = 64;
    public const DEFAULT_KEEP_DAYS = 30;

    /**
     * @Flow\InjectConfiguration(package="Calmfox.IpBlocklist")
     * @var array<string, mixed>
     */
    protected $settings = [];

    public function isEnabled(): bool
    {
        return (bool) ($this->settings['enabled'] ?? true);
    }

    public function isAutomatic(): bool
    {
        return $this->isEnabled() && (bool) ($this->automatic()['enabled'] ?? true);
    }

    public function thresholds(): Thresholds
    {
        $automatic = $this->automatic();
        $banMinutes = $automatic['banMinutes'] ?? Thresholds::DEFAULT_BAN_MINUTES;

        return new Thresholds(
            (int) ($automatic['maximumAttempts'] ?? Thresholds::DEFAULT_ATTEMPTS),
            (int) ($automatic['windowMinutes'] ?? Thresholds::DEFAULT_WINDOW_MINUTES),
            \is_array($banMinutes) ? array_values(array_map('intval', array_filter($banMinutes, 'is_numeric'))) : [(int) $banMinutes],
            (int) ($automatic['memoryDays'] ?? Thresholds::DEFAULT_MEMORY_DAYS),
        );
    }

    /** A value that is neither falls back to the narrow one: a typo must not hide the site from an office. */
    public function automaticScope(): string
    {
        $scope = (string) ($this->automatic()['scope'] ?? Scope::LOGIN);

        return \in_array($scope, Scope::ALL, true) ? $scope : Scope::LOGIN;
    }

    /** Between /32 and /128: anything wider would block a whole provider for one customer's guesses. */
    public function ipv6Prefix(): int
    {
        return max(32, min(128, (int) ($this->automatic()['ipv6Prefix'] ?? self::DEFAULT_IPV6_PREFIX)));
    }

    public function skipsInternal(): bool
    {
        return (bool) ($this->automatic()['skipInternal'] ?? true);
    }

    /** Whether failures of this authentication provider count. An empty list means every provider. */
    public function watches(string $provider): bool
    {
        $providers = self::strings($this->automatic()['providers'] ?? []);

        return [] === $providers || \in_array($provider, $providers, true);
    }

    /** @return list<string> */
    public function protectedPaths(): array
    {
        return self::strings($this->settings['protectedPaths'] ?? ['neos']);
    }

    /** Never shorter than the window in which failures count, or the count would forget what it is counting. */
    public function keepDays(): int
    {
        $attempts = $this->settings['attempts'] ?? [];
        $days = (int) (\is_array($attempts) ? ($attempts['keepDays'] ?? self::DEFAULT_KEEP_DAYS) : self::DEFAULT_KEEP_DAYS);

        return max(1, $days, (int) ceil($this->thresholds()->windowMinutes() / 1440));
    }

    /** @return array<string, mixed> */
    private function automatic(): array
    {
        $automatic = $this->settings['automatic'] ?? [];

        return \is_array($automatic) ? $automatic : [];
    }

    /** @return list<string> */
    private static function strings(mixed $values): array
    {
        return \is_array($values) ? array_values(array_filter($values, static fn ($value): bool => \is_string($value) && '' !== trim($value))) : [];
    }
}
