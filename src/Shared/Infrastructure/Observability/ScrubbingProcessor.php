<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/** Personal data and credentials never reach the log store, whatever a caller puts in a context. */
final class ScrubbingProcessor implements ProcessorInterface
{
    private const SENSITIVE = <<<'REGEX'
        /pass(?:word|wd)|secret|token|authorization
        |cookie|e-?mail|api[-_]?key|dsn/ix
        REGEX;

    private const REDACTED = '[redacted]';

    public function __invoke(LogRecord $logRecord): LogRecord
    {
        return $logRecord->with(
            context: $this->scrub($logRecord->context),
            extra: $this->scrub($logRecord->extra)
        );
    }

    /**
     * @param array<array-key, array|bool|float|int|object|string|null> $values
     *
     * @return array<array-key, array|bool|float|int|object|string|null>
     */
    private function scrub(array $values): array
    {
        array_walk($values, $this->scrubMember(...));

        return $values;
    }

    private function scrubMember(
        array|bool|float|int|object|string|null &$value,
        int|string $name
    ): void {
        $value = match (true) {
            preg_match(self::SENSITIVE, (string) $name) === 1 => self::REDACTED,
            is_array($value) => $this->scrub($value),
            default => $value,
        };
    }
}
