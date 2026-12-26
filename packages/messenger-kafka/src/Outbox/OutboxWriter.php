<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Outbox;

use Doctrine\DBAL\Connection;
use VilnaCRM\MessengerKafka\Envelope\EnvelopeCodec;
use VilnaCRM\MessengerKafka\Event\OutboundEvent;
use VilnaCRM\MessengerKafka\Exception\OutboxOutsideTransaction;

/** Stores an event in the transaction of the change that raised it. */
final readonly class OutboxWriter
{
    private const ROW = '(?, ?, ?, ?, ?, ?)';
    private const INSERT = <<<'SQL'
        INSERT INTO outbox_messages
            (id, topic, record_key, event_type, payload, occurred_at)
        VALUES %s
        ON CONFLICT (id, event_type) DO NOTHING
        SQL;
    // PostgreSQL takes 65535 parameters in one statement.
    private const ROWS = 1000;

    public function __construct(
        private Connection $connection,
        private EnvelopeCodec $codec
    ) {
    }

    /** The order of the events is the order in the outbox. */
    public function store(OutboundEvent ...$events): void
    {
        $chunks = array_chunk($events, self::ROWS);
        array_walk($chunks, $this->storeChunk(...));
    }

    /**
     * @param list<OutboundEvent> $events
     */
    private function storeChunk(array $events): void
    {
        $this->assertTransaction();
        $rows = array_fill(0, count($events), self::ROW);
        $this->connection->executeStatement(
            sprintf(self::INSERT, implode(', ', $rows)),
            array_merge(...array_map($this->row(...), $events))
        );
    }

    /**
     * @return list<string>
     */
    private function row(OutboundEvent $event): array
    {
        $envelope = $event->envelope;

        return [
            $envelope->id,
            $event->topic,
            $event->key,
            $envelope->type,
            $this->codec->encode($envelope),
            $envelope->occurredAt->format('Y-m-d H:i:s.uP'),
        ];
    }

    private function assertTransaction(): void
    {
        if (! $this->connection->isTransactionActive()) {
            throw new OutboxOutsideTransaction();
        }
    }
}
