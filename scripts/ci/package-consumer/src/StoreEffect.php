<?php

declare(strict_types=1);

namespace Consumer;

use Doctrine\DBAL\Connection;
use VilnaCRM\MessengerKafka\Event\InboundEvent;
use VilnaCRM\MessengerKafka\Event\InboundEventHandlerInterface;

/** Counts what each event did. */
final readonly class StoreEffect implements InboundEventHandlerInterface
{
    public function __construct(private Connection $connection)
    {
    }

    /**
     * @return list<string>
     */
    public static function eventTypes(): array
    {
        return ['consumer.first', 'consumer.last'];
    }

    public function handle(InboundEvent $event): void
    {
        $this->connection->insert('effects', [
            'event_key' => $event->key,
            'event_type' => $event->envelope->type,
        ]);
    }
}
