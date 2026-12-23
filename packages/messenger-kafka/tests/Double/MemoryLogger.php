<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Double;

use Psr\Log\AbstractLogger;

final class MemoryLogger extends AbstractLogger
{
    /** @var list<array{string, array<string, mixed>}> */
    public array $lines = [];

    /**
     * @param array<string, mixed> $context
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->lines[] = [(string) $message, $context];
    }
}
