<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Outbox;

use App\Shared\Domain\Bus\Event\DomainEvent;
use App\Shared\Domain\Bus\Event\EventBusInterface;
use App\Shared\Infrastructure\Bus\Event\EventNotRegisteredException;
use App\Shared\Infrastructure\Outbox\EventTopics;
use App\Shared\Infrastructure\Outbox\OutboxEventBus;
use App\Tests\Unit\UnitTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\MockObject\MockObject;
use VilnaCRM\MessengerKafka\Envelope\EnvelopeCodec;
use VilnaCRM\MessengerKafka\Exception\InvalidConfiguration;
use VilnaCRM\MessengerKafka\Outbox\OutboxWriter;

final class OutboxEventBusTest extends UnitTestCase
{
    private const EVENT_ID = '0192f3a0-7c00-7000-8000-000000000001';

    private const TOPICS = [
        'thing.changed' => 'template.events.v1',
        'thing.seen' => 'template.events.v1',
    ];

    private MockObject $subscribers;

    private MockObject $connection;

    private PublishedTestEvent $event;

    protected function setUp(): void
    {
        parent::setUp();

        $this->subscribers = $this->createMock(EventBusInterface::class);
        $this->connection = $this->createMock(Connection::class);
        $this->connection->method('isTransactionActive')->willReturn(true);
        $this->event = new PublishedTestEvent(
            'thing',
            self::EVENT_ID,
            '2026-11-14T12:00:00+02:00'
        );
    }

    public function testStoresAnEventWithATopicAndTellsTheSubscribers(): void
    {
        $rows = [];
        $this->connection->expects($this->once())
            ->method('executeStatement')
            ->with($this->anything(), $this->callback(
                static function (array $row) use (&$rows): bool {
                    $rows[] = $row;

                    return true;
                }
            ));
        $this->subscribers->expects($this->once())
            ->method('publish')->with($this->event);

        $this->bus(self::TOPICS)->publish($this->event);

        $this->assertSame('template.events.v1', $rows[0][1]);
        $this->assertSame('thing', $rows[0][2]);
        $this->assertSame([
            'id' => self::EVENT_ID,
            'type' => 'thing.changed',
            'occurredAt' => '2026-11-14T10:00:00Z',
            'data' => ['thingId' => 'thing'],
        ], json_decode((string) $rows[0][4], true));
    }

    public function testAnEventForOtherServicesNeedsNoSubscriber(): void
    {
        $this->connection->expects($this->once())
            ->method('executeStatement')
            ->with($this->stringContains('(?, ?, ?, ?, ?, ?), (?'));
        $this->withoutSubscriber($this->event);

        $this->bus(self::TOPICS)->publish($this->event, $this->event);
    }

    public function testAnEventWithoutATopicStaysInside(): void
    {
        $this->connection->expects($this->never())->method('executeStatement');
        $this->subscribers->expects($this->exactly(2))
            ->method('publish')
            ->with($this->event);

        $this->bus([])->publish($this->event, $this->event);
    }

    public function testAnInternalEventWithoutASubscriberIsAnError(): void
    {
        $this->withoutSubscriber($this->event);

        $this->expectException(EventNotRegisteredException::class);

        $this->bus([])->publish($this->event);
    }

    public function testAnEventThatASubscriberRaisedStillNeedsItsOwn(): void
    {
        $internalTestEvent = new InternalTestEvent(self::EVENT_ID, null);
        $this->withoutSubscriber($internalTestEvent);

        $this->expectException(EventNotRegisteredException::class);
        $this->expectExceptionMessage(InternalTestEvent::class);

        $this->bus(self::TOPICS)->publish($this->event);
    }

    public function testAnEventWithATopicMustNameItsAggregate(): void
    {
        $this->expectException(InvalidConfiguration::class);
        $this->expectExceptionMessage('must implement');

        $this->bus(self::TOPICS)
            ->publish(new InternalTestEvent(self::EVENT_ID, null));
    }

    private function withoutSubscriber(DomainEvent $domainEvent): void
    {
        $this->subscribers->method('publish')->willThrowException(
            new EventNotRegisteredException($domainEvent)
        );
    }

    /**
     * @param array<string, string> $topics
     */
    private function bus(array $topics): OutboxEventBus
    {
        return new OutboxEventBus(
            $this->subscribers,
            new OutboxWriter($this->connection, new EnvelopeCodec()),
            new EventTopics($topics)
        );
    }
}
