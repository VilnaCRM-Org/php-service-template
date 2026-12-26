<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability;

use Monolog\Formatter\JsonFormatter;
use Monolog\LogRecord;

/**
 * Cleans a line after exceptions and objects became plain values, so what they
 * hold is cleaned too, and with an exception those before it.
 */
final class ScrubbingJsonFormatter extends JsonFormatter
{
    /**
     * @return array<array|bool|float|int|object|string|null>
     */
    protected function normalizeRecord(LogRecord $logRecord): array
    {
        $line = $this->toJson(parent::normalizeRecord($logRecord));

        return LogScrubber::scrub(json_decode($line, true));
    }
}
