<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Envelope;

use VilnaCRM\MessengerKafka\Exception\InvalidEnvelope;

/** `occurredAt`: UTC and whole seconds when written, RFC 3339 when read. */
final class EventTime
{
    private const FORMAT = 'Y-m-d\TH:i:s\Z';
    private const RFC_3339 = <<<'REGEX'
        /\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}
        (?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})\z/x
        REGEX;
    private const LAST_SECOND = 253402300799;

    public static function write(\DateTimeImmutable $time): string
    {
        $seconds = $time->getTimestamp();
        InvalidEnvelope::unless(
            max(0, min($seconds, self::LAST_SECOND)) === $seconds,
            'The time of the event cannot be written.'
        );

        return $time->setTimezone(new \DateTimeZone('UTC'))
            ->format(self::FORMAT);
    }

    public static function read(string $value): \DateTimeImmutable
    {
        InvalidEnvelope::unless(
            preg_match(self::RFC_3339, $value) === 1,
            '"occurredAt" is not an RFC 3339 time.'
        );

        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception $exception) {
            throw new InvalidEnvelope(
                '"occurredAt" is not a time.',
                0,
                $exception
            );
        }
    }
}
