<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Unit\Transport;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use VilnaCRM\MessengerKafka\DeadLetter\TopicDeadLetterStore;
use VilnaCRM\MessengerKafka\Envelope\EnvelopeCodec;
use VilnaCRM\MessengerKafka\Event\InboundEvent;
use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;
use VilnaCRM\MessengerKafka\Exception\DatabaseUnavailable;
use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;
use VilnaCRM\MessengerKafka\Observability\SnapshotMetrics;
use VilnaCRM\MessengerKafka\Tests\Double\FixedClock;
use VilnaCRM\MessengerKafka\Tests\Double\MemoryBroker;
use VilnaCRM\MessengerKafka\Transport\KafkaReceiver;
use VilnaCRM\MessengerKafka\Transport\KafkaServices;
use VilnaCRM\MessengerKafka\Transport\KafkaTransportOptionsFactory;

final class KafkaReceiverTest extends TestCase
{
    private const TOPIC = 'user.events.v1';
    private const DELAY_MS = 60000;

    private MemoryBroker $broker;
    private FixedClock $clock;
    private SnapshotMetrics $metrics;
    private KafkaReceiver $receiver;

    protected function setUp(): void
    {
        $this->broker = new MemoryBroker();
        $this->clock = new FixedClock();
        $this->metrics = new SnapshotMetrics($this->clock, 'svc');
        $this->receiver = new KafkaReceiver(
            new KafkaServices(
                $this->broker,
                $this->broker,
                new EnvelopeCodec(),
                $this->metrics,
                $this->clock,
                new NullLogger()
            ),
            KafkaTransportOptionsFactory::create(['topic' => self::TOPIC, 'consumer_group' => 'svc']),
            new TopicDeadLetterStore($this->broker, self::TOPIC . '.dlq')
        );
    }

    public function testCommitsOnlyAfterTheMessageWasHandled(): void
    {
        $record = $this->record();
        $envelope = $this->receive($record);
        $event = $envelope->getMessage();

        self::assertInstanceOf(InboundEvent::class, $event);
        self::assertSame(self::TOPIC, $event->topic);
        self::assertSame('aggregate', $event->key);
        self::assertSame([self::TOPIC, self::TOPIC . '.retry'], $this->broker->topics);
        self::assertSame([], $this->broker->committed);

        $this->receiver->ack($envelope);

        self::assertSame([$record], $this->broker->committed);
        self::assertStringContainsString(
            'svc_consumer_messages_consumed_total{topic="user.events.v1"} 1',
            $this->metrics->render()
        );
    }

    public function testSendsATransientFailureToTheRetryTopicBeforeItCommits(): void
    {
        $record = $this->record(['x-event-id' => 'e', 'traceless' => 'kept']);
        $this->receiver->reject($this->failed($this->receive($record), new \RuntimeException('x')));

        $retry = $this->broker->published[0];
        self::assertSame(self::TOPIC . '.retry', $retry->topic);
        self::assertSame($record->payload, $retry->payload);
        self::assertSame('aggregate', $retry->key);
        self::assertSame(
            ['x-event-id' => 'e', 'traceless' => 'kept', 'x-attempts' => '1', 'x-original-topic' => self::TOPIC],
            $retry->headers
        );
        self::assertSame(['publish', 'commit'], $this->broker->log);
    }

    public function testStoresTheLastFailedAttemptAsADeadLetter(): void
    {
        $record = $this->record(['x-attempts' => '2'], self::TOPIC . '.retry');
        $this->clock->ms += self::DELAY_MS;
        $failure = new \RuntimeException('no route to jane@example.com');
        $this->receiver->reject($this->failed($this->receive($record), $failure));

        $dead = $this->broker->published[0];
        self::assertSame(self::TOPIC . '.dlq', $dead->topic);
        self::assertSame('3', $dead->headers['x-attempts']);
        self::assertSame('transient', $dead->headers['x-error-class']);
        self::assertSame('no route to [redacted]', $dead->headers['x-error-message']);
        self::assertSame(self::TOPIC, $dead->headers['x-original-topic']);
        self::assertStringContainsString('svc_consumer_messages_failed_total', $this->metrics->render());
    }

    public function testStoresAPermanentFailureAtOnce(): void
    {
        $failure = new UnrecoverableMessageHandlingException('never');
        $this->receiver->reject($this->failed($this->receive($this->record()), $failure));

        self::assertSame(self::TOPIC . '.dlq', $this->broker->published[0]->topic);
        self::assertSame('permanent', $this->broker->published[0]->headers['x-error-class']);
        self::assertSame('1', $this->broker->published[0]->headers['x-attempts']);
    }

    public function testStoresARecordThatIsNoEnvelope(): void
    {
        $record = new KafkaRecord(self::TOPIC, 0, 7, null, 'garbage');
        $this->broker->incoming = [$record];

        self::assertSame([], [...$this->receiver->get()]);
        self::assertSame('garbage', $this->broker->published[0]->payload);
        self::assertSame('invalid', $this->broker->published[0]->headers['x-error-class']);
        self::assertSame([$record], $this->broker->committed);
    }

    public function testARetriedRecordWaitsForItsDelay(): void
    {
        $this->broker->incoming = [
            $this->record(['x-attempts' => '1'], self::TOPIC . '.retry'),
            $this->record(),
        ];

        self::assertSame([], [...$this->receiver->get()]);
        $this->clock->ms += self::DELAY_MS - 1;
        self::assertSame([], [...$this->receiver->get()]);
        self::assertCount(1, $this->broker->incoming);
        $this->clock->ms += 1;
        self::assertCount(1, [...$this->receiver->get()]);
        self::assertCount(1, $this->broker->incoming);
    }

    public function testDoesNotCommitWhenTheBrokerIsAway(): void
    {
        $envelope = $this->failed($this->receive($this->record()), new \RuntimeException('x'));
        $this->broker->failures = [new BrokerUnavailable('away')];

        try {
            $this->receiver->reject($envelope);
            self::fail('The worker must end.');
        } catch (BrokerUnavailable) {
            self::assertSame([], $this->broker->committed);
        }
    }

    public function testDoesNotBlameTheMessageForALostDatabase(): void
    {
        $envelope = $this->failed($this->receive($this->record()), new DatabaseUnavailable('away'));

        try {
            $this->receiver->reject($envelope);
            self::fail('The worker must end.');
        } catch (DatabaseUnavailable) {
            self::assertSame([], $this->broker->log);
        }
    }

    public function testAFailedPollIsAnEmptyRound(): void
    {
        $this->broker->incoming = [new BrokerUnavailable('away'), $this->record()];

        self::assertSame([], [...$this->receiver->get()]);
        self::assertStringNotContainsString('last_poll', $this->metrics->render());
        self::assertCount(1, [...$this->receiver->get()]);
    }

    private function receive(KafkaRecord $record): Envelope
    {
        $this->broker->incoming = [$record];
        $envelopes = [...$this->receiver->get()];
        self::assertCount(1, $envelopes);

        return $envelopes[0];
    }

    private function failed(Envelope $envelope, \Throwable $failure): Envelope
    {
        return $envelope->with(ErrorDetailsStamp::create($failure));
    }

    /**
     * @param array<string, string> $headers
     */
    private function record(array $headers = [], string $topic = self::TOPIC): KafkaRecord
    {
        $payload = (string) file_get_contents(dirname(__DIR__, 3) . '/resources/fixtures/event.json');

        return new KafkaRecord($topic, 1, 7, 'aggregate', $payload, $headers, $this->clock->ms);
    }
}
