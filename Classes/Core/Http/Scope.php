<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Core\Http;

/**
 * How much of the site a block covers.
 *
 *   site:  every request is refused, the public pages included.
 *   login: the backend and every attempt to sign in are refused; the public pages stay open.
 *
 * The second exists because an address is not a person. A school, an office or a mobile
 * carrier puts hundreds of people behind one address, and one of them guessing passwords is no
 * reason to hide the public site from the rest. It is the default for automatic blocks.
 */
final class Scope
{
    public const SITE = 'site';
    public const LOGIN = 'login';

    /** @var list<string> */
    public const ALL = [self::SITE, self::LOGIN];

    /**
     * Whether a block of this scope refuses a request for this path.
     *
     * @param string $relativePath the path below the site's base URI, e.g. "neos/login"
     * @param list<string> $protectedPaths path prefixes that count as the backend, e.g. ["neos"]
     */
    public static function refuses(string $scope, string $relativePath, array $protectedPaths): bool
    {
        if (self::LOGIN !== $scope) {
            // an unknown scope is treated as the strict one: a typo must not open the door
            return true;
        }

        $path = strtolower(trim($relativePath, '/'));
        foreach ($protectedPaths as $prefix) {
            $prefix = strtolower(trim($prefix, '/'));
            if ('' !== $prefix && ($path === $prefix || str_starts_with($path, $prefix . '/'))) {
                return true;
            }
        }

        return false;
    }
}
