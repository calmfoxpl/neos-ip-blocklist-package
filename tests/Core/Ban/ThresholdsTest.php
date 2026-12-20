<?php

declare(strict_types=1);

namespace Calmfox\IpBlocklist\Tests\Core\Ban;

use Calmfox\IpBlocklist\Core\Ban\Thresholds;
use PHPUnit\Framework\TestCase;

final class ThresholdsTest extends TestCase
{
    private const NOW = 1_800_000_000;

    public function testTheDefaultsAreFiveFailuresInAQuarterOfAnHour(): void
    {
        $thresholds = new Thresholds();

        self::assertFalse($thresholds->isReached(4));
        self::assertTrue($thresholds->isReached(5));
        self::assertTrue($thresholds->isReached(6));
        self::assertSame(self::NOW - 900, $thresholds->windowStart(self::NOW));
        self::assertSame(self::NOW - 30 * 86400, $thresholds->memoryStart(self::NOW));
    }

    public function testEachBlockIsLongerThanTheOneBeforeAndTheLastStepRepeats(): void
    {
        $thresholds = new Thresholds();

        self::assertSame(60, $thresholds->minutesFor(0));
        self::assertSame(1440, $thresholds->minutesFor(1));
        self::assertSame(10080, $thresholds->minutesFor(2));
        self::assertSame(10080, $thresholds->minutesFor(25));
        self::assertSame(self::NOW + 3600, $thresholds->expiry(self::NOW, 0));
        self::assertSame(self::NOW + 86400, $thresholds->expiry(self::NOW, 1));
    }

    public function testZeroMinutesIsABlockThatNeverEnds(): void
    {
        $thresholds = new Thresholds(banMinutes: [30, 0]);

        self::assertSame(self::NOW + 1800, $thresholds->expiry(self::NOW, 0));
        self::assertNull($thresholds->expiry(self::NOW, 1));
        self::assertNull($thresholds->expiry(self::NOW, 9));
    }

    public function testOneMistypedPasswordNeverBlocksWhateverTheSettingsSay(): void
    {
        foreach ([1, 0, -3] as $configured) {
            $thresholds = new Thresholds($configured);
            self::assertFalse($thresholds->isReached(1));
            self::assertTrue($thresholds->isReached(2));
        }
    }

    public function testSettingsThatMakeNoSenseFallBackToSomethingThatDoes(): void
    {
        $thresholds = new Thresholds(5, 0, [], 0);
        self::assertSame(1, $thresholds->windowMinutes());
        self::assertSame(1, $thresholds->memoryDays());
        self::assertSame(Thresholds::DEFAULT_BAN_MINUTES, $thresholds->banMinutes());

        /** @phpstan-ignore-next-line the point is what happens to values of the wrong type */
        self::assertSame([15], (new Thresholds(banMinutes: [-5, 'soon', 15]))->banMinutes());
    }
}
