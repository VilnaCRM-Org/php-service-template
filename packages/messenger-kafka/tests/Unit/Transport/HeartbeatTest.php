<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Unit\Transport;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use VilnaCRM\MessengerKafka\Envelope\EnvelopeCodec;
use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;
use VilnaCRM\MessengerKafka\Exception\InvalidConfiguration;
use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;
use VilnaCRM\MessengerKafka\Observability\MetricsInterface;
use VilnaCRM\MessengerKafka\Tests\Double\FixedClock;
use VilnaCRM\MessengerKafka\Tests\Double\MemoryBroker;
use VilnaCRM\MessengerKafka\Transport\KafkaServices;
use VilnaCRM\MessengerKafka\Transport\KafkaTransportOptionsFactory;
use VilnaCRM\MessengerKafka\Transport\RecordReader;

/** The liveness probe and the alert look at different numbers. */
final class HeartbeatTest extends TestCase
{
    private MemoryBroker $broker;

    protected function setUp(): void
    {
        $this->broker = new MemoryBroker();
    }

    public function testAnEmptyTopicIsAPoll(): void
    {
        self::assertNull($this->reader('polled')->next());
    }

    public function testAWorkerWithoutABrokerIsAliveAndDoesNotPoll(): void
    {
        $this->broker->incoming = [new BrokerUnavailable('away')];

        self::assertNull($this->reader('alive')->next());
    }

    public function testAWorkerThatWaitsIsAlive(): void
    {
        $this->broker->incoming = [new KafkaRecord('a.b.v1.retry', 0, 1, 'k', '', ['x-attempts' => '1'], 1 << 60)];
        $reader = $this->reader('polled', 'alive', 'alive');

        self::assertNull($reader->next());
        self::assertNull($reader->next());
    }

    public function testReadsNothingWithoutAGroup(): void
    {
        $this->expectException(InvalidConfiguration::class);

        $this->reader()->next();
    }

    private function reader(string ...$signs): RecordReader
    {
        $metrics = $this->createMock(MetricsInterface::class);
        $counts = array_count_values($signs) + ['alive' => 0, 'polled' => 0];
        $metrics->expects(self::exactly($counts['alive']))->method('alive');
        $metrics->expects(self::exactly($counts['polled']))->method('polled');

        return new RecordReader(
            new KafkaServices(
                $this->broker,
                $this->broker,
                new EnvelopeCodec(),
                $metrics,
                new FixedClock(),
                new NullLogger()
            ),
            KafkaTransportOptionsFactory::create([
                'topic' => 'a.b.v1',
                'consumer_group' => $signs === [] ? '' : 'g',
            ])
        );
    }
}
