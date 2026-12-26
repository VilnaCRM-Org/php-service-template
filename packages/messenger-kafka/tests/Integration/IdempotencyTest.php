<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Integration;

use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use VilnaCRM\MessengerKafka\DeadLetter\DatabaseDeadLetterStore;
use VilnaCRM\MessengerKafka\DeadLetter\Failure;
use VilnaCRM\MessengerKafka\Event\InboundEvent;
use VilnaCRM\MessengerKafka\Exception\DatabaseUnavailable;
use VilnaCRM\MessengerKafka\Idempotency\IdempotencyMiddleware;
use VilnaCRM\MessengerKafka\Idempotency\ProcessedMessages;
use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;
use VilnaCRM\MessengerKafka\Transport\KafkaRecordStamp;

final class IdempotencyTest extends IntegrationTestCase
{
    private int $handled = 0;

    public function testHandlesAnEventOncePerConsumer(): void
    {
        $event = $this->inbound();
        $bus = $this->bus(function (): void {
            ++$this->handled;
        });
        foreach (['one', 'one', 'two'] as $consumer) {
            $bus->dispatch($event, [$this->stamp($consumer)]);
        }

        self::assertSame(2, $this->handled);
    }

    public function testAFailedHandlerLeavesNoMark(): void
    {
        $event = $this->inbound();
        $failing = $this->bus(static fn () => throw new \RuntimeException('x'));

        try {
            $failing->dispatch($event, [$this->stamp('one')]);
            self::fail('The failure must reach the worker.');
        } catch (\RuntimeException) {
            self::assertSame(0, $this->marks());
        }

        $this->testHandlesAnEventOncePerConsumer();
    }

    public function testALostConnectionIsNotTheFaultOfTheMessage(): void
    {
        $administrator = self::pooled();
        $bus = $this->bus(function () use ($administrator): void {
            $backend = $this->connection->fetchOne('SELECT pg_backend_pid()');
            $administrator->executeStatement('SELECT pg_terminate_backend(?)', [$backend]);
            $this->connection->executeStatement('SELECT 1');
        });

        $this->expectException(DatabaseUnavailable::class);

        try {
            $bus->dispatch($this->inbound(), [$this->stamp('one')]);
        } finally {
            $administrator->close();
        }
    }

    public function testPurgesOldMarks(): void
    {
        $processed = new ProcessedMessages($this->connection);
        $this->testHandlesAnEventOncePerConsumer();
        self::assertSame(0, $processed->purge(7, 100));
        $this->connection->executeStatement(
            "UPDATE processed_messages SET processed_at = now() - interval '8 days' WHERE consumer = 'one'"
        );

        self::assertSame(1, $processed->purge(7, 100));
        self::assertSame(1, $this->marks());
    }

    public function testStoresADeadLetterOfAnyBytesOnce(): void
    {
        $store = new DatabaseDeadLetterStore($this->connection);
        $record = new KafkaRecord('user.events.v1', 2, 5, "k\0\xff", "\0\xff", ['x-event-id' => 'e']);
        $store->store($record, 'user.events.v1', 1, Failure::invalid('no JSON'));
        $store->store($record, 'user.events.v1', 1, Failure::invalid('no JSON'));

        $rows = $this->connection->fetchAllAssociative('SELECT * FROM kafka_dead_letters');
        self::assertCount(1, $rows);
        self::assertSame("\0\xff", base64_decode($rows[0]['payload'], true));
        self::assertSame('invalid', $rows[0]['error_class']);
    }

    private function bus(callable $handler): MessageBus
    {
        return new MessageBus([
            new IdempotencyMiddleware(new ProcessedMessages($this->connection)),
            new HandleMessageMiddleware(new HandlersLocator([InboundEvent::class => [$handler]])),
        ]);
    }

    private function inbound(): InboundEvent
    {
        return new InboundEvent('user.events.v1', 'a', self::event('a')->envelope);
    }

    private function stamp(string $consumer): KafkaRecordStamp
    {
        return new KafkaRecordStamp(new KafkaRecord('user.events.v1', 0, 0, 'a', ''), $consumer);
    }

    private function marks(): int
    {
        return (int) $this->connection->fetchOne('SELECT count(*) FROM processed_messages');
    }
}
