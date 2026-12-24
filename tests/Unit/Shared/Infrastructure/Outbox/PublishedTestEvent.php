<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Outbox;

use App\Shared\Domain\Bus\Event\DomainEvent;
use App\Shared\Domain\Bus\Event\PublishedEventInterface;

/**
 * @psalm-api
 */
final class PublishedTestEvent extends DomainEvent implements
    PublishedEventInterface
{
    public function __construct(
        private readonly string $thingId,
        string $eventId,
        ?string $occurredOn = null
    ) {
        parent::__construct($eventId, $occurredOn);
    }

    /**
     * @param array<string, string|object> $body
     */
    public static function fromPrimitives(
        array $body,
        string $eventId,
        string $occurredOn
    ): self {
        return new self((string) $body['thingId'], $eventId, $occurredOn);
    }

    public static function eventName(): string
    {
        return 'thing.changed';
    }

    /**
     * @return array<string, string>
     */
    public function toPrimitives(): array
    {
        return ['thingId' => $this->thingId];
    }

    public function aggregateId(): string
    {
        return $this->thingId;
    }
}
