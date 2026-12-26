<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Outbox;

use App\Shared\Domain\Bus\Event\DomainEvent;
use App\Shared\Domain\Bus\Event\PublishedEventInterface;
use VilnaCRM\MessengerKafka\Envelope\EventEnvelope;
use VilnaCRM\MessengerKafka\Event\OutboundEvent;
use VilnaCRM\MessengerKafka\Exception\InvalidConfiguration;

/** Knows which domain events other services read, and from which topic. */
final readonly class EventTopics
{
    /**
     * @param array<string, string> $topics event name => topic
     */
    public function __construct(private array $topics)
    {
    }

    public function has(DomainEvent $event): bool
    {
        return isset($this->topics[$event::eventName()]);
    }

    /**
     * @return list<OutboundEvent> none for an event that stays in this service
     */
    public function outbound(DomainEvent $event): array
    {
        return array_map(
            fn (string $topic): OutboundEvent => $this->create($topic, $event),
            (array) ($this->topics[$event::eventName()] ?? [])
        );
    }

    private function create(string $topic, DomainEvent $event): OutboundEvent
    {
        InvalidConfiguration::unless(
            $event instanceof PublishedEventInterface,
            sprintf(
                '%s has a topic, so it must implement %s.',
                $event::class,
                PublishedEventInterface::class
            )
        );
        $envelope = new EventEnvelope(
            $event->eventId(),
            $event::eventName(),
            new \DateTimeImmutable($event->occurredOn()),
            $event->toPrimitives()
        );

        return new OutboundEvent($topic, $event->aggregateId(), $envelope);
    }
}
