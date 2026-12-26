<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Unit\Transport;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use VilnaCRM\MessengerKafka\Envelope\EnvelopeCodec;
use VilnaCRM\MessengerKafka\Envelope\EventEnvelope;
use VilnaCRM\MessengerKafka\Event\OutboundEvent;
use VilnaCRM\MessengerKafka\Exception\InvalidConfiguration;
use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;
use VilnaCRM\MessengerKafka\Observability\NullMetrics;
use VilnaCRM\MessengerKafka\Tests\Double\FixedClock;
use VilnaCRM\MessengerKafka\Tests\Double\MemoryBroker;
use VilnaCRM\MessengerKafka\Transport\KafkaRecordStamp;
use VilnaCRM\MessengerKafka\Transport\KafkaSender;
use VilnaCRM\MessengerKafka\Transport\KafkaServices;
use VilnaCRM\MessengerKafka\Transport\KafkaTransportOptionsFactory;

final class KafkaSenderTest extends TestCase
{
    private const EVENT_ID = '0192F3A0-7c00-7000-8000-000000000001';

    private MemoryBroker $broker;
    private KafkaSender $sender;

    protected function setUp(): void
    {
        $this->broker = new MemoryBroker();
        $this->sender = new KafkaSender(
            new KafkaServices(
                $this->broker,
                $this->broker,
                new EnvelopeCodec(),
                new NullMetrics(),
                new FixedClock(),
                new NullLogger()
            ),
            KafkaTransportOptionsFactory::create([
                'topic' => 'core.events.v1',
                'best_effort_topics' => ['core.clicks.v1'],
            ])
        );
    }

    public function testSendsABestEffortEvent(): void
    {
        $this->sender->send(new Envelope($this->event('core.clicks.v1')));

        $record = $this->broker->published[0];
        self::assertSame('core.clicks.v1', $record->topic);
        self::assertSame('key', $record->key);
        self::assertSame(
            ['x-event-id' => strtolower(self::EVENT_ID), 'x-event-type' => 'page.opened'],
            $record->headers
        );
    }

    public function testAnEventThatMustNotBeLostBelongsInTheOutbox(): void
    {
        $this->assertRefused(new Envelope($this->event('core.events.v1')));
    }

    public function testRefusesAnotherMessage(): void
    {
        $this->assertRefused(new Envelope(new \stdClass()));
    }

    public function testRefusesTheRetryOfMessenger(): void
    {
        $this->assertRefused(
            new Envelope($this->event('core.clicks.v1'), [new RedeliveryStamp(1)])
        );
    }

    public function testLeavesTheRetryOfAReadRecordToReject(): void
    {
        $record = new KafkaRecord('core.events.v1', 0, 1, 'key', 'x');
        $envelope = new Envelope(new \stdClass(), [
            new KafkaRecordStamp($record, 'core'),
            new RedeliveryStamp(1),
        ]);

        self::assertSame($envelope, $this->sender->send($envelope));
        self::assertSame([], $this->broker->published);
    }

    private function assertRefused(Envelope $envelope): void
    {
        try {
            $this->sender->send($envelope);
            self::fail('The message must be refused.');
        } catch (InvalidConfiguration) {
            self::assertSame([], $this->broker->published);
        }
    }

    private function event(string $topic): OutboundEvent
    {
        return new OutboundEvent($topic, 'key', new EventEnvelope(
            self::EVENT_ID,
            'page.opened',
            new \DateTimeImmutable('@1794650400'),
            []
        ));
    }
}
