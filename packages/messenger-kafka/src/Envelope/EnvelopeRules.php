<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Envelope;

use Symfony\Component\Uid\Uuid;
use VilnaCRM\MessengerKafka\Exception\InvalidEnvelope;

/** What the consumers of the other services accept. */
final class EnvelopeRules
{
    public const MAX_BYTES = 65536;

    private const TYPE = <<<'REGEX'
        /\A(?=.{1,128}\z)
        [a-z][a-z0-9]*(?:[._-][a-z0-9]+)*\z/x
        REGEX;
    // What the contract of the platform allows to write. A repeated event keeps its id, so a
    // random one is refused: v7 is new, and v5 comes from the source of the event.
    private const EVENT_ID = <<<'REGEX'
        /\A[0-9a-f]{8}-[0-9a-f]{4}-[57][0-9a-f]{3}
        -[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/xi
        REGEX;
    private const ANY_ID = <<<'REGEX'
        /\A[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}
        -[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/xi
        REGEX;
    private const FORBIDDEN_MEMBERS = '/email|token|password|secret/i';

    public function assertSize(string $payload): void
    {
        InvalidEnvelope::unless(
            strlen($payload) <= self::MAX_BYTES,
            sprintf('The record is above %d bytes.', self::MAX_BYTES)
        );
    }

    public function assertType(string $type): void
    {
        InvalidEnvelope::unless(
            preg_match(self::TYPE, $type) === 1,
            'The event type is not valid.'
        );
    }

    /** Stricter than what is read: a consumer takes the ids of others as they are. */
    public function assertWritableIds(EventEnvelope $envelope): void
    {
        InvalidEnvelope::unless(
            preg_match(self::EVENT_ID, $envelope->id) === 1,
            '"id" is not a UUID v7 or v5.'
        );
        $ids = array_filter(
            [$envelope->userId, $envelope->projectId],
            is_string(...)
        );
        InvalidEnvelope::unless(
            preg_grep(self::ANY_ID, $ids, PREG_GREP_INVERT) === [],
            '"userId" or "projectId" is not a UUID.'
        );
    }

    public function assertUuid(string $value, string $member): void
    {
        InvalidEnvelope::unless(
            Uuid::isValid($value),
            sprintf('"%s" is not a UUID.', $member)
        );
    }

    /**
     * @param array<array-key, array|bool|float|int|string|null> $data
     */
    public function assertNoPersonalMember(array $data): void
    {
        foreach ($data as $name => $value) {
            InvalidEnvelope::unless(
                preg_match(self::FORBIDDEN_MEMBERS, (string) $name) !== 1,
                'The data has a member that must never be published.'
            );

            match (is_array($value)) {
                true => $this->assertNoPersonalMember($value),
                false => null,
            };
        }
    }
}
