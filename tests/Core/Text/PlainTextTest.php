<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Tests\Core\Text;

use Calmfox\IpBlocklist\Core\Text\PlainText;
use PHPUnit\Framework\TestCase;

final class PlainTextTest extends TestCase
{
    public function testOneLineOfTheLengthTheColumnHolds(): void
    {
        self::assertSame('admin', PlainText::line("  admin\n", 64));
        self::assertSame('a b c', PlainText::line("a\r\n\tb \x00 c", 64));
        self::assertSame('zażółć', PlainText::line('zażółć gęślą jaźń', 6));
        self::assertSame('', PlainText::line('anything', 0));
    }

    public function testBrokenBytesDoNotBreakTheInsert(): void
    {
        $line = PlainText::line("adm\xffin", 64);

        self::assertTrue(mb_check_encoding($line, 'UTF-8'));
        self::assertStringStartsWith('adm', $line);
    }

    public function testInvisibleCharactersThatReorderTextAreRemoved(): void
    {
        // a right-to-left override would make "admin" in a list read as something else
        self::assertSame('ad min', PlainText::line("ad\u{202E}min", 64));
    }
}
