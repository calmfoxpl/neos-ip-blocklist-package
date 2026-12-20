<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Core\Text;

/**
 * Text that came from outside (the user name somebody tried, a note an administrator typed),
 * made safe to keep in one short column and to show in one line.
 */
final class PlainText
{
    /** Control characters out, whitespace collapsed, cut to a length that fits the column. */
    public static function line(string $text, int $length): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            // somebody sending broken bytes as a user name gets them back as question marks
            $text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
        }
        $text = (string) preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $text);
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        return mb_substr($text, 0, max(0, $length));
    }
}
