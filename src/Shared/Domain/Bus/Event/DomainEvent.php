<?php

declare(strict_types=1);

namespace App\Shared\Domain\Bus\Event;

use DateTimeImmutable;
use DateTimeInterface;

abstract class DomainEvent
{
    private readonly string $occurredOn;

    public function __construct(
        private readonly string $eventId,
        ?string $occurredOn
    ) {
        $this->occurredOn = $occurredOn ??
            self::dateToString(new DateTimeImmutable());
    }

    /**
     * @param array<string, string|object> $body
     *
     * @psalm-api a service that reads events from a topic rebuilds them with it
     */
    abstract public static function fromPrimitives(
        array $body,
        string $eventId,
        string $occurredOn
    ): self;

    abstract public static function eventName(): string;

    /**
     * @return array<string, string|object>
     */
    abstract public function toPrimitives(): array;

    public function eventId(): string
    {
        return $this->eventId;
    }

    public function occurredOn(): string
    {
        return $this->occurredOn;
    }

    private function dateToString(DateTimeInterface $date): string
    {
        return $date->format(DateTimeInterface::ATOM);
    }
}
