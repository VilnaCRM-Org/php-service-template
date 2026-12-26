<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Outbox;

use App\Shared\Domain\Bus\Event\DomainEvent;
use App\Shared\Domain\Bus\Event\PublishedEventInterface;
use DateTimeImmutable;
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

    public function has(DomainEvent $domainEvent): bool
    {
        return isset($this->topics[$domainEvent::eventName()]);
    }

    /**
     * @return list<OutboundEvent> none for an event that stays in this service
     */
    public function outbound(DomainEvent $domainEvent): array
    {
        return array_map(
            fn (string $topic): OutboundEvent => $this->create(
                $topic,
                $domainEvent
            ),
            (array) ($this->topics[$domainEvent::eventName()] ?? [])
        );
    }

    private function create(
        string $topic,
        DomainEvent $domainEvent
    ): OutboundEvent {
        InvalidConfiguration::unless(
            $domainEvent instanceof PublishedEventInterface,
            sprintf(
                '%s has a topic, so it must implement %s.',
                $domainEvent::class,
                PublishedEventInterface::class
            )
        );
        $eventEnvelope = new EventEnvelope(
            $domainEvent->eventId(),
            $domainEvent::eventName(),
            new DateTimeImmutable($domainEvent->occurredOn()),
            $domainEvent->toPrimitives()
        );

        return new OutboundEvent(
            $topic,
            $domainEvent->aggregateId(),
            $eventEnvelope
        );
    }
}
