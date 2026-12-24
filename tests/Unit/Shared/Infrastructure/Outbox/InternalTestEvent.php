<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Outbox;

use App\Shared\Domain\Bus\Event\DomainEvent;

/**
 * @psalm-api
 */
final class InternalTestEvent extends DomainEvent
{
    /**
     * @param array<string, string|object> $body
     */
    public static function fromPrimitives(
        array $body,
        string $eventId,
        string $occurredOn
    ): self {
        return new self($eventId, $occurredOn);
    }

    public static function eventName(): string
    {
        return 'thing.seen';
    }

    /**
     * @return array<string, string>
     */
    public function toPrimitives(): array
    {
        return [];
    }
}
