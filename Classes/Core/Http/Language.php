<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Core\Http;

/**
 * The language of the refusal page, from the browser's Accept-Language header.
 *
 * The page is shown before there is a session, a site or a user, so the browser is the only
 * thing that can say which language to use.
 */
final class Language
{
    /**
     * @param list<string> $available language codes this package is translated into; the first is the fallback
     */
    public static function pick(string $acceptLanguage, array $available): string
    {
        $fallback = $available[0] ?? 'en';
        $best = $fallback;
        $bestQuality = 0.0;

        foreach (explode(',', $acceptLanguage) as $part) {
            $pieces = explode(';', trim($part));
            $language = strtolower(substr(trim($pieces[0]), 0, 2));
            $quality = 1.0;
            foreach (\array_slice($pieces, 1) as $parameter) {
                if (1 === preg_match('/^\s*q=([0-9.]+)\s*$/', $parameter, $match)) {
                    $quality = (float) $match[1];
                }
            }
            if ($quality > $bestQuality && \in_array($language, $available, true)) {
                $best = $language;
                $bestQuality = $quality;
            }
        }

        return $best;
    }
}
