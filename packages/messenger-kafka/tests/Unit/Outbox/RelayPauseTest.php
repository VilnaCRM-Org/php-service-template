<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Unit\Outbox;

use PHPUnit\Framework\TestCase;
use VilnaCRM\MessengerKafka\Outbox\RelayPause;

final class RelayPauseTest extends TestCase
{
    private const MILLISECOND = 1_000_000;

    /**
     * @testWith [1, 500000]
     *           [125, 500000]
     *           [126, 504000]
     *           [560, 2240000]
     *           [625, 2500000]
     *           [5000, 2500000]
     */
    public function testThePauseFollowsTheRoundWithinItsLimits(int $roundMs, int $pauseUs): void
    {
        self::assertSame($pauseUs, RelayPause::after($roundMs * self::MILLISECOND, 500));
    }
}
