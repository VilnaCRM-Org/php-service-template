<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Idempotency;

use Doctrine\DBAL\Connection;

final readonly class ProcessedMessages
{
    private const MARK = <<<'SQL'
        INSERT INTO processed_messages (consumer, event_id, event_type)
        VALUES (:consumer, :event_id, :event_type)
        ON CONFLICT (consumer, event_id, event_type) DO NOTHING
        SQL;
    private const PURGE = <<<'SQL'
        DELETE FROM processed_messages WHERE ctid = ANY(ARRAY(
            SELECT ctid FROM processed_messages
            WHERE processed_at < now() - make_interval(days => :days)
            LIMIT :batch))
        SQL;

    public function __construct(private Connection $connection)
    {
    }

    /**
     * Runs the work and marks the event in one transaction. Returns null without
     * running it when the event is marked already. Two workers with the same
     * event wait for each other on the mark.
     *
     * @template T of object
     *
     * @param \Closure(): T $work
     *
     * @return T|null
     */
    public function once(
        string $consumer,
        string $eventId,
        string $eventType,
        \Closure $work
    ): ?object {
        $mark = [
            'consumer' => $consumer,
            'event_id' => $eventId,
            'event_type' => $eventType,
        ];

        try {
            return $this->connection->transactional(
                fn () => match ($this->mark($mark)) {
                    true => $work(),
                    false => null,
                }
            );
        } catch (\Throwable $exception) {
            ConnectionCheck::after($exception, $this->connection);

            throw $exception;
        }
    }

    public function purge(int $days, int $batch): int
    {
        return (int) $this->connection->executeStatement(self::PURGE, [
            'days' => $days,
            'batch' => $batch,
        ]);
    }

    /**
     * @param array<string, string> $mark
     */
    private function mark(array $mark): bool
    {
        return (int) $this->connection->executeStatement(self::MARK, $mark) > 0;
    }
}
