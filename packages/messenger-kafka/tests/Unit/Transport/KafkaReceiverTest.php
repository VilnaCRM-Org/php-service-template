<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Unit\Transport;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\SentForRetryStamp;
use VilnaCRM\MessengerKafka\DeadLetter\TopicDeadLetterStore;
use VilnaCRM\MessengerKafka\Envelope\EnvelopeCodec;
use VilnaCRM\MessengerKafka\Event\InboundEvent;
use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;
use VilnaCRM\MessengerKafka\Exception\DatabaseUnavailable;
use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;
use VilnaCRM\MessengerKafka\Observability\SnapshotMetrics;
use VilnaCRM\MessengerKafka\Tests\Double\FixedClock;
use VilnaCRM\MessengerKafka\Tests\Double\MemoryBroker;
use VilnaCRM\MessengerKafka\Tests\Double\MemoryLogger;
use VilnaCRM\MessengerKafka\Transport\KafkaReceiver;
use VilnaCRM\MessengerKafka\Transport\KafkaServices;
use VilnaCRM\MessengerKafka\Transport\KafkaTransportOptionsFactory;

final class KafkaReceiverTest extends TestCase
{
    private const TOPIC = 'user.events.v1';
    private const DELAY_MS = 60000;

    private MemoryBroker $broker;
    private FixedClock $clock;
    private MemoryLogger $logger;
    private SnapshotMetrics $metrics;
    private KafkaReceiver $receiver;

    protected function setUp(): void
    {
        $this->broker = new MemoryBroker();
        $this->logger = new MemoryLogger();
        $this->clock = new FixedClock();
        $this->metrics = new SnapshotMetrics($this->clock, 'svc');
        $this->receiver = new KafkaReceiver(
            new KafkaServices(
                $this->broker,
                $this->broker,
                new EnvelopeCodec(),
                $this->metrics,
                $this->clock,
                $this->logger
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

    /** Symfony 7.4 acknowledges a message that failed with a recoverable exception. */
    public function testAnAcknowledgedMessageThatWasSentAgainTakesTheRetryTopic(): void
    {
        $failed = $this->failed($this->receive($this->record()), new \RuntimeException('x'));
        $this->receiver->ack($failed->with(new SentForRetryStamp(true)));

        self::assertCount(1, $this->broker->published);
        self::assertSame(self::TOPIC . '.retry', $this->broker->published[0]->topic);
        self::assertSame(['publish', 'commit'], $this->broker->log);
        self::assertStringNotContainsString('svc_consumer_messages_consumed_total{', $this->metrics->render());
    }

    public function testAMessageThatWasNotSentAgainIsDone(): void
    {
        $this->receiver->ack($this->receive($this->record())->with(new SentForRetryStamp(false)));

        self::assertSame([], $this->broker->published);
        self::assertSame(['commit'], $this->broker->log);
    }

    public function testStoresTheLastFailedAttemptAsADeadLetter(): void
    {
        $record = $this->record(['x-attempts' => '2', 'x-event-id' => 'e'], self::TOPIC . '.retry');
        $this->clock->ms += self::DELAY_MS;
        $failure = new \RuntimeException('no route to jane@example.com');
        $this->receiver->reject($this->failed($this->receive($record), $failure));

        $dead = $this->broker->published[0];
        self::assertSame(self::TOPIC . '.dlq', $dead->topic);
        self::assertSame('3', $dead->headers['x-attempts']);
        self::assertSame('transient', $dead->headers['x-error-class']);
        self::assertSame('no route to [redacted]', $dead->headers['x-error-message']);
        self::assertSame(self::TOPIC, $dead->headers['x-original-topic']);
        self::assertSame('e', $dead->headers['x-event-id']);
        self::assertStringContainsString('svc_consumer_messages_failed_total', $this->metrics->render());
        self::assertSame([[
            'A message was stored as a dead letter.',
            ['topic' => self::TOPIC, 'event_id' => 'e', 'class' => 'transient', 'attempts' => 3],
        ]], $this->logger->lines);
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

    public function testATimeStampFromTheFutureDoesNotMakeThePauseLonger(): void
    {
        $record = $this->record(['x-attempts' => '1'], self::TOPIC . '.retry');
        $this->clock->ms -= 86400000;
        $this->broker->incoming = [$record];

        self::assertSame([], $this->receiver->get());
        $this->clock->ms += self::DELAY_MS;
        self::assertCount(1, $this->receiver->get());
    }

    public function testOnlyTheOwnRetryTopicCountsAttempts(): void
    {
        $this->receiver->reject($this->failed(
            $this->receive($this->record(['x-attempts' => '99'])),
            new \RuntimeException('x')
        ));

        self::assertSame(self::TOPIC . '.retry', $this->broker->published[0]->topic);
        self::assertSame('1', $this->broker->published[0]->headers['x-attempts']);
    }

    /**
     * @dataProvider wrongAttempts
     */
    public function testAHeaderThatIsNoCountMeansNoAttempt(string $attempts): void
    {
        self::assertSame(0, $this->record(['x-attempts' => $attempts])->attempts());
        self::assertSame(2147483646, $this->record(['x-attempts' => '2147483646'])->attempts());
    }

    /**
     * @return iterable<array{string}>
     */
    public static function wrongAttempts(): iterable
    {
        return [['-1'], ['x'], ['2147483648'], [''], ['1.5'], ['2147483647'], ['99999999999999999999']];
    }

    public function testInvalidRecordsDoNotHoldBackTheNextEvent(): void
    {
        $garbage = new KafkaRecord(self::TOPIC, 0, 7, null, 'garbage');
        $this->broker->incoming = [...array_fill(0, 99, $garbage), $this->record()];

        self::assertCount(1, $this->receiver->get());
        self::assertCount(99, $this->broker->committed);
    }

    public function testInvalidRecordsDoNotHoldBackASignal(): void
    {
        $this->broker->incoming = array_fill(0, 101, new KafkaRecord(self::TOPIC, 0, 7, null, 'x'));

        self::assertSame([], $this->receiver->get());
        self::assertCount(1, $this->broker->incoming);
    }

    /** One record can be overtaken by later ones of its key: this is what the README tells handlers. */
    public function testARetriedEventComesAfterLaterOnesOfItsKey(): void
    {
        $first = $this->record();
        $second = $this->record(['x-event-id' => 'second']);
        $this->receiver->reject($this->failed($this->receive($first), new \RuntimeException('x')));
        $this->receiver->ack($this->receive($second));
        $retry = $this->broker->published[0];
        $this->receive(new KafkaRecord(
            $retry->topic,
            0,
            1,
            $retry->key,
            $retry->payload,
            $retry->headers,
            $this->clock->ms - self::DELAY_MS
        ));

        self::assertSame([$first, $second], $this->broker->committed);
        self::assertSame($first->key, $retry->key);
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
        self::assertSame([['The consumer could not poll: {error}', ['error' => 'away']]], $this->logger->lines);
        self::assertCount(1, [...$this->receiver->get()]);
        self::assertStringContainsString('last_poll', $this->metrics->render());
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
