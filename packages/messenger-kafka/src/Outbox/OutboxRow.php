<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Outbox;

use VilnaCRM\MessengerKafka\Event\OutboundRecordFactory;
use VilnaCRM\MessengerKafka\Kafka\OutgoingRecord;

final readonly class OutboxRow
{
    /**
     * @param array<string, int|string> $columns
     */
    public function __construct(private array $columns)
    {
    }

    public function position(): int
    {
        return (int) $this->columns['position'];
    }

    public function key(): string
    {
        return (string) $this->columns['record_key'];
    }

    public function claimedUntil(): string
    {
        return (string) $this->columns['claimed_until'];
    }

    public function record(): OutgoingRecord
    {
        return OutboundRecordFactory::record(
            (string) $this->columns['topic'],
            $this->key(),
            (string) $this->columns['payload'],
            (string) $this->columns['id'],
            (string) $this->columns['event_type']
        );
    }
}
