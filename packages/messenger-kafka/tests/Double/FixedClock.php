<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Double;

use Psr\Clock\ClockInterface;

final class FixedClock implements ClockInterface
{
    public function __construct(public int $ms = 1_800_000_000_000)
    {
    }

    public function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable(sprintf('@%d.%03d', intdiv($this->ms, 1000), $this->ms % 1000));
    }
}
