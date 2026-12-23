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
    private const INSERT = <<<'SQL'
        INSERT INTO outbox_messages
            (id, topic, record_key, event_type, payload, occurred_at)
        VALUES
            (:id, :topic, :record_key, :event_type, :payload, :occurred_at)
        ON CONFLICT (id, event_type) DO NOTHING
        SQL;

    public function __construct(
        private Connection $connection,
        private EnvelopeCodec $codec
    ) {
    }

    public function store(OutboundEvent ...$events): void
    {
        array_walk($events, $this->storeOne(...));
    }

    private function storeOne(OutboundEvent $event): void
    {
        $this->assertTransaction();
        $envelope = $event->envelope;
        $this->connection->executeStatement(self::INSERT, [
            'id' => $envelope->id,
            'topic' => $event->topic,
            'record_key' => $event->key,
            'event_type' => $envelope->type,
            'payload' => $this->codec->encode($envelope),
            'occurred_at' => $envelope->occurredAt->format('Y-m-d H:i:s.uP'),
        ]);
    }

    private function assertTransaction(): void
    {
        if (! $this->connection->isTransactionActive()) {
            throw new OutboxOutsideTransaction();
        }
    }
}
