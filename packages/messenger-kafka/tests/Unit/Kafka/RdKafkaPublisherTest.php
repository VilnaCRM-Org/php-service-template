<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Unit\Kafka;

use PHPUnit\Framework\TestCase;
use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;
use VilnaCRM\MessengerKafka\Exception\RecordRefused;
use VilnaCRM\MessengerKafka\Kafka\KafkaConfig;
use VilnaCRM\MessengerKafka\Kafka\OutgoingRecord;
use VilnaCRM\MessengerKafka\Kafka\RdKafkaConf;
use VilnaCRM\MessengerKafka\Kafka\RdKafkaPublisher;
use VilnaCRM\MessengerKafka\Tests\Double\MemoryLogger;

/** No broker is needed: nothing listens on the port. */
final class RdKafkaPublisherTest extends TestCase
{
    private RdKafkaPublisher $publisher;
    private MemoryLogger $logger;

    protected function setUp(): void
    {
        // The client looks for records that are too late once a second: 500 is half way.
        $config = new KafkaConfig('localhost:1', 'test', deliveryTimeoutMs: 500);
        $this->logger = new MemoryLogger();
        $this->publisher = new RdKafkaPublisher($config, new RdKafkaConf($this->logger));
    }

    public function testKeepsTheClientAfterARefusedRecord(): void
    {
        $this->assertFails(RecordRefused::class, str_repeat('x', 3000000));
        $client = $this->client();
        $this->assertFails(RecordRefused::class, str_repeat('x', 3000000));

        self::assertNotNull($client);
        self::assertSame($client, $this->client());
    }

    /** The report says that the record timed out, so it is a report and still no answer. */
    public function testReplacesTheClientAfterAnyOtherError(): void
    {
        $reason = $this->assertFails(BrokerUnavailable::class, '{}');

        self::assertStringContainsString('Message timed out', $reason);
        self::assertNull($this->client());
    }

    public function testTheProblemsOfTheClientGoToTheLogger(): void
    {
        $this->assertFails(BrokerUnavailable::class, '{}');
        $lines = array_column($this->logger->lines, 1, 0);
        $problem = $lines['Kafka connection problem: {error}'];
        $detail = $lines['Kafka client: {message}'];

        self::assertStringStartsWith('Local: ', $problem['error']);
        self::assertStringContainsString('localhost:1', $detail['message']);
        self::assertSame('FAIL', $detail['facility']);
        self::assertSame(3, $detail['level']);
        self::assertArrayHasKey('reason', $problem);
    }

    private function assertFails(string $exception, string $payload): string
    {
        try {
            $this->publisher->publish(new OutgoingRecord('a.v1', 'key', $payload, []));
            self::fail('The record was taken.');
        } catch (RecordRefused | BrokerUnavailable $failure) {
            self::assertInstanceOf($exception, $failure);

            return $failure->getMessage();
        }
    }

    private function client(): ?object
    {
        return (new \ReflectionProperty($this->publisher, 'session'))->getValue($this->publisher);
    }
}
