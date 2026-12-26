<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Event;

use App\Shared\Domain\Bus\Event\DomainEvent;
use RuntimeException;

final class EventNotRegisteredException extends RuntimeException
{
    public function __construct(public readonly DomainEvent $event)
    {
        $eventClass = $event::class;

        parent::__construct(
            sprintf(
                "The event <%s> hasn't an event handler associated",
                $eventClass
            )
        );
    }
}
