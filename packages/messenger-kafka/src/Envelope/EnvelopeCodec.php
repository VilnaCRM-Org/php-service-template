<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Envelope;

use VilnaCRM\MessengerKafka\Exception\InvalidEnvelope;

final class EnvelopeCodec
{
    // The same bytes as serde_json: no escaped slashes or letters, and 1.0 stays 1.0.
    private const FLAGS = JSON_THROW_ON_ERROR
        | JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_LINE_TERMINATORS
        | JSON_PRESERVE_ZERO_FRACTION;

    public function __construct(
        private readonly EnvelopeRules $rules = new EnvelopeRules()
    ) {
    }

    public function encode(EventEnvelope $envelope): string
    {
        $this->rules->assertType($envelope->type);
        $this->rules->assertWritableIds($envelope);

        try {
            $payload = json_encode(
                $this->members($envelope),
                self::FLAGS,
                RecordParser::DEPTH
            );
        } catch (\JsonException $exception) {
            throw new InvalidEnvelope(
                'The data cannot be written as JSON.',
                0,
                $exception
            );
        }

        $this->rules->assertSize($payload);
        // Read back, so that no object in the data can hide a member.
        $this->rules->assertNoPersonalMember(
            RecordParser::parse($payload)['data']
        );

        return $payload;
    }

    public function decode(string $payload): EventEnvelope
    {
        $this->rules->assertSize($payload);
        $members = RecordParser::parse($payload);
        $envelope = new EventEnvelope(
            $members['id'],
            $members['type'],
            EventTime::read($members['occurredAt']),
            $members['data'],
            $members['userId'],
            $members['projectId']
        );
        $this->assertNames($envelope);

        return $envelope;
    }

    private function assertNames(EventEnvelope $envelope): void
    {
        $this->rules->assertUuid($envelope->id, 'id');
        $this->rules->assertType($envelope->type);
        $this->rules->assertUuid($envelope->userId ?? $envelope->id, 'userId');
        $this->rules->assertUuid(
            $envelope->projectId ?? $envelope->id,
            'projectId'
        );
    }

    /**
     * @return array<string, object|string>
     */
    private function members(EventEnvelope $envelope): array
    {
        // A notification has a user or a project, an event has neither.
        return array_filter([
            'id' => strtolower($envelope->id),
            'type' => $envelope->type,
            'occurredAt' => EventTime::write($envelope->occurredAt),
            'userId' => strtolower((string) $envelope->userId),
            'projectId' => strtolower((string) $envelope->projectId),
            // An empty PHP array would become `[]`, and the contract says object.
            'data' => (object) $envelope->data,
        ]);
    }
}
