<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Unit\Outbox;

use PHPUnit\Framework\TestCase;
use VilnaCRM\MessengerKafka\Outbox\PausedTopics;
use VilnaCRM\MessengerKafka\Tests\Double\FixedClock;

final class PausedTopicsTest extends TestCase
{
    public function testThePauseGrowsToFiveMinutes(): void
    {
        $clock = new FixedClock();
        $topics = new PausedTopics($clock);
        foreach ([2, 4, 8, 16, 32, 64, 128, 256, 300, 300] as $seconds) {
            $topics->pause('a.v1');
            $clock->ms += ($seconds - 1) * 1000;
            self::assertTrue($topics->has('a.v1'));
            $clock->ms += 1000;
            self::assertFalse($topics->has('a.v1'));
        }
    }

    public function testNamesOnlyTheTopicsThatPause(): void
    {
        $clock = new FixedClock();
        $topics = new PausedTopics($clock);
        self::assertSame([], $topics->names());

        $topics->pause('early.v1');
        $clock->ms += 2000;
        $topics->pause('late.v1');
        // PHP makes an integer of such a key.
        $topics->pause('7');

        self::assertSame(['late.v1', '7'], $topics->names());
    }

    public function testATopicThatWorksAgainStartsAnew(): void
    {
        $clock = new FixedClock();
        $topics = new PausedTopics($clock);
        $topics->pause('a.v1');
        $topics->pause('a.v1');
        $topics->resume('a.v1');
        self::assertFalse($topics->has('a.v1'));

        $topics->pause('a.v1');
        $clock->ms += 2000;
        self::assertFalse($topics->has('a.v1'));
    }
}
