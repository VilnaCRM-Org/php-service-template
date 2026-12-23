<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\DeadLetter;

use Doctrine\DBAL\Connection;
use VilnaCRM\MessengerKafka\Kafka\Headers;
use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;

/** For a topic of another service, where this service may not write. */
final readonly class DatabaseDeadLetterStore implements DeadLetterStoreInterface
{
    // The same record can come again when the commit after the insert failed.
    private const INSERT = <<<'SQL'
        INSERT INTO kafka_dead_letters (
            source_topic, source_partition, source_offset, original_topic,
            record_key, event_id, event_type, payload, attempts, error_class,
            error_message, failed_at
        ) VALUES (
            :source_topic, :source_partition, :source_offset, :original_topic,
            :record_key, :event_id, :event_type, :payload, :attempts,
            :error_class, :error_message, now()
        ) ON CONFLICT (source_topic, source_partition, source_offset) DO NOTHING
        SQL;

    public function __construct(private Connection $connection)
    {
    }

    public function store(
        KafkaRecord $record,
        string $topic,
        int $attempts,
        Failure $failure
    ): void {
        $headers = $record->headers;
        $this->connection->executeStatement(self::INSERT, [
            'source_topic' => $record->topic,
            'source_partition' => $record->partition,
            'source_offset' => $record->offset,
            'original_topic' => $topic,
            'record_key' => self::text($record->key),
            'event_id' => self::text($headers[Headers::EVENT_ID] ?? null),
            'event_type' => self::text($headers[Headers::EVENT_TYPE] ?? null),
            // Base64, because a record that is no envelope can be any bytes.
            'payload' => base64_encode($record->payload),
            'attempts' => $attempts,
            'error_class' => $failure->class,
            'error_message' => $failure->message,
        ]);
    }

    /** PostgreSQL refuses a NUL byte and invalid UTF-8, and the store must take every record. */
    private static function text(?string $value): ?string
    {
        return match ($value) {
            null => null,
            default => str_replace("\0", '', mb_scrub($value, 'UTF-8')),
        };
    }
}
