<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Envelope;

use VilnaCRM\MessengerKafka\Exception\InvalidEnvelope;

/** Reads the members of a record and checks their JSON types. */
final class RecordParser
{
    public const DEPTH = 64;

    /**
     * @return array{
     *     id: string,
     *     type: string,
     *     occurredAt: string,
     *     userId: string|null,
     *     projectId: string|null,
     *     data: array<array-key, array|bool|float|int|string|null>
     * }
     */
    public static function parse(string $payload): array
    {
        $members = self::members($payload);

        return [
            'id' => self::text($members, 'id'),
            'type' => self::text($members, 'type'),
            'occurredAt' => self::text($members, 'occurredAt'),
            'userId' => self::optionalText($members, 'userId'),
            'projectId' => self::optionalText($members, 'projectId'),
            'data' => $members['data'],
        ];
    }

    /**
     * @return array<array-key, array|bool|float|int|string|null>
     */
    private static function members(string $payload): array
    {
        try {
            // An array cannot tell `{}` from `[]`, so the shape is read from objects.
            $record = json_decode(
                $payload,
                depth: self::DEPTH,
                flags: JSON_THROW_ON_ERROR
            );
            $members = json_decode($payload, true, self::DEPTH);
        } catch (\JsonException $exception) {
            throw new InvalidEnvelope('The record is not JSON.', 0, $exception);
        }

        self::assertObject($record, 'The record');
        self::assertObject($record->data ?? null, '"data"');

        return $members;
    }

    private static function assertObject(
        array|bool|float|int|object|string|null $value,
        string $name
    ): void {
        InvalidEnvelope::unless(
            $value instanceof \stdClass,
            sprintf('%s is missing or not an object.', $name)
        );
    }

    /**
     * Absent in an event; when the member is there, it must be a string.
     *
     * @param array<array-key, array|bool|float|int|string|null> $members
     */
    private static function optionalText(array $members, string $name): ?string
    {
        return match (array_key_exists($name, $members)) {
            true => self::text($members, $name),
            false => null,
        };
    }

    /**
     * @param array<array-key, array|bool|float|int|string|null> $members
     */
    private static function text(array $members, string $name): string
    {
        $value = $members[$name] ?? null;
        InvalidEnvelope::unless(
            is_string($value),
            sprintf('"%s" is missing or not a string.', $name)
        );

        return $value;
    }
}
