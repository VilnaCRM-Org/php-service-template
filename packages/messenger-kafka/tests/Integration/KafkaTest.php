<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Integration;

use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Messenger\Event\WorkerRunningEvent;
use Symfony\Component\Messenger\EventListener\AddErrorDetailsStampListener;
use Symfony\Component\Messenger\EventListener\SendFailedMessageForRetryListener;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Handler\HandlersLocator;
use Symfony\Component\Messenger\MessageBus;
use Symfony\Component\Messenger\Middleware\HandleMessageMiddleware;
use Symfony\Component\Messenger\Retry\MultiplierRetryStrategy;
use Symfony\Component\Messenger\Retry\RetryStrategyInterface;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Messenger\Transport\TransportInterface;
use Symfony\Component\Messenger\Worker;
use VilnaCRM\MessengerKafka\DeadLetter\DatabaseDeadLetterStore;
use VilnaCRM\MessengerKafka\Envelope\EnvelopeCodec;
use VilnaCRM\MessengerKafka\Event\InboundEvent;
use VilnaCRM\MessengerKafka\Event\OutboundEvent;
use VilnaCRM\MessengerKafka\Event\OutboundRecordFactory;
use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;
use VilnaCRM\MessengerKafka\Exception\RecordRefused;
use VilnaCRM\MessengerKafka\Idempotency\IdempotencyMiddleware;
use VilnaCRM\MessengerKafka\Idempotency\ProcessedMessages;
use VilnaCRM\MessengerKafka\Kafka\KafkaConfig;
use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;
use VilnaCRM\MessengerKafka\Kafka\OutgoingRecord;
use VilnaCRM\MessengerKafka\Kafka\ProducerSession;
use VilnaCRM\MessengerKafka\Kafka\RdKafkaBrokerProbe;
use VilnaCRM\MessengerKafka\Kafka\RdKafkaPublisher;
use VilnaCRM\MessengerKafka\Kafka\RdKafkaSourceFactory;
use VilnaCRM\MessengerKafka\Observability\NullMetrics;
use VilnaCRM\MessengerKafka\Outbox\BatchPublisher;
use VilnaCRM\MessengerKafka\Outbox\OutboxRelay;
use VilnaCRM\MessengerKafka\Outbox\OutboxStore;
use VilnaCRM\MessengerKafka\Outbox\OutboxWriter;
use VilnaCRM\MessengerKafka\Outbox\PausedTopics;
use VilnaCRM\MessengerKafka\Transport\KafkaServices;
use VilnaCRM\MessengerKafka\Transport\KafkaTransportFactory;

final class KafkaTest extends IntegrationTestCase
{
    private const TOPIC = 'messenger-kafka.events.v1';
    private const SECONDS = 30;

    /** @var list<string> */
    private array $handled = [];
    private string $key;
    private string $group;

    protected function setUp(): void
    {
        parent::setUp();

        // The topics keep the records of earlier runs, so each test knows its own by their key.
        $this->key = 'key-' . bin2hex(random_bytes(8));
        $this->group = 'group-' . bin2hex(random_bytes(8));
    }

    public function testFromTheOutboxToAHandler(): void
    {
        $events = [self::event($this->key, 'thing.created'), self::event($this->key)];
        $writer = new OutboxWriter($this->connection, new EnvelopeCodec());
        $this->connection->transactional(static fn () => $writer->store(...$events));
        $relay = new OutboxRelay(
            new OutboxStore($this->connection),
            new BatchPublisher($this->publisher(), new NullMetrics(), new NullLogger(), new PausedTopics(self::clock())),
            new NullMetrics(),
            new NullLogger()
        );
        self::assertSame(1, $relay->relay(100));
        self::assertSame(1, $relay->relay(100));

        $this->consume(2, function (InboundEvent $event): void {
            $this->handled[] = $event->envelope->type;
        });

        self::assertSame(['thing.created', 'thing.changed'], $this->handled);
    }

    public function testARedeliveredEventTakesEffectOnce(): void
    {
        $event = self::event($this->key);
        $this->publish($event);
        $this->publish($event);
        $this->publish(self::event($this->key, 'thing.last'));

        $this->consume(2, function (InboundEvent $inbound): void {
            $this->handled[] = $inbound->envelope->type;
        });

        self::assertSame(['thing.changed', 'thing.last'], $this->handled);
    }

    public function testRetriesAndThenStoresADeadLetter(): void
    {
        $event = self::event($this->key);
        $this->publish($event);

        $this->consume(3, function (): void {
            $this->handled[] = 'attempt';
            throw new \RuntimeException('no route to jane@example.com');
        });

        self::assertSame(['attempt', 'attempt', 'attempt'], $this->handled);
        $dead = $this->find(self::TOPIC . '.dlq');
        self::assertSame((new EnvelopeCodec())->encode($event->envelope), $dead->payload);
        self::assertSame($event->envelope->id, $dead->headers['x-event-id']);
        self::assertSame('3', $dead->headers['x-attempts']);
        self::assertSame('transient', $dead->headers['x-error-class']);
        self::assertSame('no route to [redacted]', $dead->headers['x-error-message']);
        self::assertSame(self::TOPIC, $dead->headers['x-original-topic']);
    }

    /** Messenger retries this exception by itself, whatever `max_retries` is. */
    public function testARecoverableFailureTakesTheRetryTopicToo(): void
    {
        $this->publish(self::event($this->key));

        $this->consume(2, function (): void {
            $this->handled[] = 'attempt';
            if (count($this->handled) === 1) {
                throw new RecoverableMessageHandlingException('later');
            }
        });

        self::assertSame(['attempt', 'attempt'], $this->handled);
    }

    public function testAnIdleConsumerNoticesThatTheBrokerIsAway(): void
    {
        $topics = [self::TOPIC];
        $idle = $this->sources(self::kafka())->create($this->group, $topics);
        $away = $this->sources(self::kafka(1000, 'localhost:1'))->create($this->group, $topics);
        $this->publish(self::event($this->key));
        // An empty answer before the first record only says that Kafka has not assigned the partitions yet.
        $assigned = false;
        $deadline = time() + self::SECONDS;
        do {
            $record = $idle->poll(500);
            $assigned = $assigned || $record?->key === $this->key;
        } while ((!$assigned || $record !== null) && time() < $deadline);

        self::assertTrue($assigned);
        self::assertNull($record);
        $this->expectException(BrokerUnavailable::class);
        $away->poll(100);
    }

    public function testAMissingTopicIsRefusedAndAnUnreachableBrokerIsNot(): void
    {
        $missing = new OutgoingRecord('messenger-kafka.missing.v1', 'k', 'x');

        try {
            $this->publisher()->publish($missing);
            self::fail('The topic must not be created.');
        } catch (RecordRefused $exception) {
            self::assertStringContainsString('messenger-kafka.missing.v1', $exception->getMessage());
            self::assertTrue($exception->concernsTopic());
        }

        $away = new RdKafkaPublisher(self::kafka(1000, 'localhost:1'), self::conf());
        $this->expectException(BrokerUnavailable::class);
        $away->publish($missing);
    }

    /**
     * @dataProvider refused
     */
    public function testARefusedRecordCostsNoClient(string $topic, string $payload): void
    {
        $publisher = new RdKafkaPublisher(self::kafka(1000), self::conf());
        $record = new OutgoingRecord($topic, 'key', $payload, []);
        $this->refuse($publisher, $record, 2);
        $threads = $this->threads();

        $this->refuse($publisher, $record, 6);

        $this->assertLessThanOrEqual($threads + 1, $this->threads());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public function refused(): iterable
    {
        yield 'a topic that does not exist' => ['missing.events.v1', '{}'];
        yield 'a record that is too large' => [self::TOPIC, str_repeat('x', 3000000)];
    }

    public function testAProducerThatIsGivenUpIsFreed(): void
    {
        $record = new OutgoingRecord(self::TOPIC, 'key', '{}', []);
        $threads = $this->threads();
        for ($left = 5; $left > 0; --$left) {
            $session = new ProducerSession(self::conf()->create(self::kafka(1000, 'localhost:1')->producer()));
            $this->assertSame(RD_KAFKA_RESP_ERR__TIMED_OUT, $session->send($record, 1));
            $session->abandon();
            unset($session);
        }

        $this->assertLessThanOrEqual($threads + 1, $this->threads());
    }

    public function testTheProbe(): void
    {
        (new RdKafkaBrokerProbe(self::kafka(), self::conf()))->check();

        $this->expectException(BrokerUnavailable::class);
        (new RdKafkaBrokerProbe(self::kafka(1000, 'localhost:1'), self::conf(), 500))->check();
    }

    private function refuse(RdKafkaPublisher $publisher, OutgoingRecord $record, int $times): void
    {
        for ($refused = 0; $refused < $times; ++$refused) {
            try {
                $publisher->publish($record);
                $this->fail('Kafka took the record.');
            } catch (RecordRefused) {
                continue;
            }
        }
    }

    private function threads(): int
    {
        return count((array) glob('/proc/self/task/*'));
    }

    private function publisher(): RdKafkaPublisher
    {
        return new RdKafkaPublisher(self::kafka(), self::conf());
    }

    private function sources(KafkaConfig $config): RdKafkaSourceFactory
    {
        return new RdKafkaSourceFactory($config, self::conf(), new NullLogger());
    }

    private function publish(OutboundEvent $event): void
    {
        $this->publisher()->publish((new OutboundRecordFactory(new EnvelopeCodec()))->create($event));
    }

    /** Runs a real Messenger worker until the handler has seen the events of this test. */
    private function consume(int $count, \Closure $handler): void
    {
        $seen = 0;
        $handleOwn = function (InboundEvent $event) use (&$seen, $handler): void {
            if ($event->key === $this->key) {
                ++$seen;
                $handler($event);
            }
        };
        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new AddErrorDetailsStampListener());
        $transport = $this->transport();
        $dispatcher->addSubscriber(new SendFailedMessageForRetryListener(
            new ServiceLocator(['events' => static fn (): TransportInterface => $transport]),
            new ServiceLocator(['events' => static fn (): RetryStrategyInterface => new MultiplierRetryStrategy(0)])
        ));
        $deadline = time() + self::SECONDS;
        $dispatcher->addListener(
            WorkerRunningEvent::class,
            static function (WorkerRunningEvent $event) use (&$seen, $count, $deadline): void {
                if ($event->isWorkerIdle() && $seen >= $count || time() > $deadline) {
                    $event->getWorker()->stop();
                }
            }
        );
        $bus = new MessageBus([
            new IdempotencyMiddleware(new ProcessedMessages($this->connection)),
            new HandleMessageMiddleware(new HandlersLocator([InboundEvent::class => [$handleOwn]])),
        ]);

        (new Worker(['events' => $transport], $bus, $dispatcher))->run();

        self::assertSame($count, $seen);
    }

    private function transport(): TransportInterface
    {
        $services = new KafkaServices(
            $this->publisher(),
            $this->sources(self::kafka()),
            new EnvelopeCodec(),
            new NullMetrics(),
            self::clockThatRuns(),
            new NullLogger()
        );

        return (new KafkaTransportFactory($services, new DatabaseDeadLetterStore($this->connection)))
            ->createTransport('kafka://default', [
                'topic' => self::TOPIC,
                'consumer_group' => $this->group,
                'retry_delay_ms' => 300,
            ], new PhpSerializer());
    }

    private function find(string $topic): KafkaRecord
    {
        $source = $this->sources(self::kafka())->create($this->group . '-find', [$topic]);
        for ($deadline = time() + self::SECONDS; time() < $deadline;) {
            $record = $source->poll(500);
            if ($record?->key === $this->key) {
                return $record;
            }
        }

        self::fail(sprintf('No record of this test in %s.', $topic));
    }
}
