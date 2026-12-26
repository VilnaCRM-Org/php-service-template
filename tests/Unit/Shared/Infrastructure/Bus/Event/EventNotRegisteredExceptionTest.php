<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Event;

use App\Shared\Domain\Bus\Event\DomainEvent;
use App\Shared\Infrastructure\Bus\Event\EventNotRegisteredException;
use App\Tests\Unit\UnitTestCase;

final class EventNotRegisteredExceptionTest extends UnitTestCase
{
    public function testConstruct(): void
    {
        $event = $this->createMock(DomainEvent::class);
        $eventClass = $event::class;

        $eventNotRegisteredException = new EventNotRegisteredException($event);

        $expectedMessage =
            sprintf(
                "The event <%s> hasn't an event handler associated",
                $eventClass
            );
        $this->assertSame(
            $expectedMessage,
            $eventNotRegisteredException->getMessage()
        );
        $this->assertSame($event, $eventNotRegisteredException->event);
    }
}
