<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Outbox;

use App\Shared\Domain\Bus\Event\DomainEvent;
use App\Shared\Domain\Bus\Event\EventBusInterface;
use App\Shared\Infrastructure\Bus\Event\EventNotRegisteredException;
use VilnaCRM\MessengerKafka\Outbox\OutboxWriter;

/**
 * Stores each event that has a topic in the outbox, in the transaction of the
 * caller, and then tells the subscribers inside this service. The relay
 * publishes the stored events to Kafka.
 */
final readonly class OutboxEventBus implements EventBusInterface
{
    public function __construct(
        private EventBusInterface $subscribers,
        private OutboxWriter $outbox,
        private EventTopics $topics
    ) {
    }

    public function publish(DomainEvent ...$events): void
    {
        $this->outbox->store(
            ...array_merge(...array_map($this->topics->outbound(...), $events))
        );
        array_walk($events, $this->tellSubscribers(...));
    }

    private function tellSubscribers(DomainEvent $domainEvent): void
    {
        try {
            $this->subscribers->publish($domainEvent);
        } catch (EventNotRegisteredException $eventNotRegisteredException) {
            // An event for other services needs no subscriber in this one. An event that a subscriber
            // of this one raised still does.
            match (true) {
                $eventNotRegisteredException->event === $domainEvent
                    && $this->topics->has($domainEvent) => null,
                default => throw $eventNotRegisteredException,
            };
        }
    }
}
