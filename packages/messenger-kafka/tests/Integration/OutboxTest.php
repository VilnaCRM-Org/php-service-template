<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Integration;

use Psr\Log\NullLogger;
use VilnaCRM\MessengerKafka\Envelope\EnvelopeCodec;
use VilnaCRM\MessengerKafka\Event\OutboundEvent;
use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;
use VilnaCRM\MessengerKafka\Exception\InvalidConfiguration;
use VilnaCRM\MessengerKafka\Exception\OutboxOutsideTransaction;
use VilnaCRM\MessengerKafka\Exception\RecordRefused;
use VilnaCRM\MessengerKafka\Observability\SnapshotMetrics;
use VilnaCRM\MessengerKafka\Outbox\BatchPublisher;
use VilnaCRM\MessengerKafka\Outbox\BatchResult;
use VilnaCRM\MessengerKafka\Outbox\Claim;
use VilnaCRM\MessengerKafka\Outbox\OutboxRelay;
use VilnaCRM\MessengerKafka\Outbox\OutboxRow;
use VilnaCRM\MessengerKafka\Outbox\OutboxStore;
use VilnaCRM\MessengerKafka\Outbox\OutboxWriter;
use VilnaCRM\MessengerKafka\Outbox\PausedTopics;
use VilnaCRM\MessengerKafka\Outbox\RelayRound;
use VilnaCRM\MessengerKafka\Tests\Double\FixedClock;
use VilnaCRM\MessengerKafka\Tests\Double\MemoryBroker;

final class OutboxTest extends IntegrationTestCase
{
    private FixedClock $clock;
    private MemoryBroker $broker;
    private OutboxStore $store;
    private SnapshotMetrics $metrics;
    private OutboxRelay $relay;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = self::clock();
        $this->broker = new MemoryBroker();
        $this->store = new OutboxStore($this->connection);
        $this->metrics = new SnapshotMetrics(self::clock(), 'svc');
        $this->relay = $this->relay();
    }

    public function testAnEventIsStoredOnlyWithItsTransaction(): void
    {
        $this->connection->beginTransaction();
        $this->writer()->store(self::event('a'));
        $this->connection->rollBack();
        self::assertSame(0, $this->store->backlog()['pending']);

        $this->expectException(OutboxOutsideTransaction::class);
        $this->writer()->store(self::event('a'));
    }

    public function testStoringTheSameEventTwiceStoresItOnce(): void
    {
        $event = self::event('a');
        $this->store($event, $event);

        self::assertSame(1, $this->store->backlog()['pending']);
    }

    public function testPublishesInOrderAndMarks(): void
    {
        $events = [self::event('a'), self::event('b'), self::event('a')];
        $this->store(...$events);

        // The second event of "a" waits until the first one is marked.
        self::assertSame(2, $this->relay->relay(100));
        self::assertSame(1, $this->relay->relay(100));
        self::assertSame(0, $this->relay->relay(100));
        self::assertSame(['a', 'b', 'a'], array_column($this->broker->published, 'key'));
        self::assertSame($events[0]->envelope->id, $this->broker->published[0]->headers['x-event-id']);
        self::assertSame(
            (new EnvelopeCodec())->encode($events[0]->envelope),
            $this->broker->published[0]->payload
        );
    }

    public function testTwoRelaysNeverHoldTheSameRowOrKey(): void
    {
        $this->store(self::event('a'), self::event('a'), self::event('b'));
        $other = self::pooled();

        $first = $this->store->claim(1, 30000);
        $second = (new OutboxStore($other))->claim(10, 30000);
        $other->close();

        self::assertSame(['a'], $this->keys($first));
        self::assertSame(['b'], $this->keys($second));
    }

    public function testAnUnreachableBrokerLosesNothing(): void
    {
        $this->store(self::event('a'), self::event('b'));
        $this->broker->failures = [new BrokerUnavailable('away')];

        self::assertNull($this->relay->relay(100));
        self::assertSame(2, $this->store->backlog()['pending']);
        self::assertStringContainsString('{reason="broker"} 1', $this->metrics->render());
        self::assertSame(2, $this->relay->relay(100));
    }

    public function testARefusedRowBlocksOnlyItsKey(): void
    {
        $this->store(self::event('a'), self::event('a'), self::event('b'));
        $this->broker->failures = [new RecordRefused('no topic')];

        self::assertSame(1, $this->relay->relay(100));
        self::assertSame(['b'], array_column($this->broker->published, 'key'));
        self::assertSame(
            [1, 0],
            $this->connection->fetchFirstColumn(
                "SELECT attempts FROM outbox_messages WHERE record_key = 'a' ORDER BY position"
            )
        );
    }

    public function testRowsOfAMissingTopicDoNotHoldBackOthers(): void
    {
        $this->store(
            self::event('a', topic: 'messenger-kafka.missing.v1'),
            self::event('b', topic: 'messenger-kafka.missing.v1'),
            self::event('c')
        );
        $noTopic = new RecordRefused('no topic', RD_KAFKA_RESP_ERR__UNKNOWN_TOPIC);
        $this->broker->failures = [$noTopic];

        // The second row of the topic is not tried at all, neither in this batch nor in the next.
        self::assertSame(0, $this->relay->relay(2));
        self::assertSame([], $this->broker->failures);
        self::assertSame(1, $this->relay->relay(2));
        self::assertSame(['c'], array_column($this->broker->published, 'key'));
        self::assertSame(0, $this->relay->relay(2));
        self::assertSame(
            [1, 0, 0],
            $this->connection->fetchFirstColumn('SELECT attempts FROM outbox_messages ORDER BY position')
        );

        // The pause has an end, and the next one is longer.
        $this->broker->failures = [$noTopic];
        $this->clock->ms += 2000;
        self::assertSame(0, $this->relay->relay(2));
        self::assertSame([], $this->broker->failures);
        $this->clock->ms += 2000;
        self::assertSame(0, $this->relay->relay(2));

        // Kafka has the topic now.
        $this->clock->ms += 2000;
        $this->connection->executeStatement('UPDATE outbox_messages SET claimed_until = NULL');
        self::assertSame(2, $this->relay->relay(2));
    }

    public function testThousandsOfRowsOfAMissingTopicDoNotHoldBackOthers(): void
    {
        $missing = array_map(
            static fn (int $number): OutboundEvent => self::event('m' . $number, topic: 'messenger-kafka.missing.v1'),
            range(1, 3000)
        );
        $this->store(...$missing);
        $this->store(self::event('healthy'));
        $this->broker->failures = [new RecordRefused('no topic', RD_KAFKA_RESP_ERR__UNKNOWN_TOPIC)];

        self::assertSame(0, $this->relay->relay(100));
        self::assertSame(1, $this->relay->relay(100));
        self::assertSame(['healthy'], array_column($this->broker->published, 'key'));
    }

    public function testThePauseOfARefusedRowGrowsToFiveMinutes(): void
    {
        $this->store(self::event('a'));
        $pauses = [];
        foreach ([0, 3, 9, 2000] as $attempts) {
            $this->connection->executeStatement(
                'UPDATE outbox_messages SET claimed_until = NULL, attempts = ?',
                [$attempts]
            );
            $this->broker->failures = [new RecordRefused('too big')];
            $this->relay->relay(1);
            $pauses[] = (int) $this->connection->fetchOne(
                'SELECT round(EXTRACT(EPOCH FROM claimed_until - now())) FROM outbox_messages'
            );
        }

        self::assertEqualsWithDelta([1, 8, 300, 300], $pauses, 1);
    }

    public function testStoresManyEventsInTheirOrder(): void
    {
        $keys = array_map(static fn (int $number): string => 'k' . $number, range(1, 1001));
        $this->store(...array_map(self::event(...), $keys));

        self::assertSame(
            $keys,
            $this->connection->fetchFirstColumn('SELECT record_key FROM outbox_messages ORDER BY position')
        );
    }

    public function testARelayWhoseLeaseRanOutMarksNothing(): void
    {
        $this->store(self::event('a'));
        $lost = $this->store->claim(1, 1);
        usleep(20000);
        $current = $this->store->claim(1, 30000);
        $result = new BatchResult(0, $current->positions());

        self::assertCount(1, $result->published());
        self::assertSame(0, $this->store->settle($lost, $result));
        self::assertSame(1, $this->store->settle($current, $result));
    }

    /**
     * @testWith [10000, 5000]
     *           [1500, 500]
     */
    public function testTheLeaseMustCoverAPublish(int $leaseMs, int $deliveryTimeoutMs): void
    {
        $this->relay($leaseMs + 1, $deliveryTimeoutMs);
        $this->expectException(InvalidConfiguration::class);

        $this->relay($leaseMs, $deliveryTimeoutMs);
    }

    public function testARoundReportsTheBacklogAndSurvivesALostDatabase(): void
    {
        $this->store(self::event('a'));
        $round = new RelayRound($this->relay, $this->store, $this->metrics, new NullLogger());
        $this->broker->failures = [new BrokerUnavailable('away')];
        self::assertNull($round->run(10));
        self::assertStringContainsString("svc_outbox_pending 1\n", $this->metrics->render());

        $administrator = self::pooled();
        $administrator->executeStatement(
            'SELECT pg_terminate_backend(pid) FROM pg_stat_activity'
                . ' WHERE datname = current_database() AND pid <> pg_backend_pid()'
        );
        $administrator->close();
        $results = [$round->run(10), $round->run(10), $round->run(10)];

        self::assertContains(1, $results);
        self::assertSame(0, $this->store->backlog()['pending']);
    }

    public function testPurgesOnlyOldPublishedRows(): void
    {
        $this->store(self::event('old'), self::event('new'));
        $this->relay->relay(100);
        $this->store(self::event('pending'));
        $this->connection->executeStatement(
            "UPDATE outbox_messages SET published_at = now() - interval '8 days' WHERE record_key = 'old'"
        );

        self::assertSame(1, $this->store->purge(7, 100));
        self::assertSame(
            ['new', 'pending'],
            $this->connection->fetchFirstColumn('SELECT record_key FROM outbox_messages ORDER BY position')
        );
    }

    private function relay(int $leaseMs = 30000, int $deliveryTimeoutMs = 5000): OutboxRelay
    {
        return new OutboxRelay(
            $this->store,
            new BatchPublisher($this->broker, $this->metrics, new NullLogger(), new PausedTopics($this->clock)),
            $this->metrics,
            new NullLogger(),
            $leaseMs,
            $deliveryTimeoutMs
        );
    }

    /**
     * @return list<string>
     */
    private function keys(Claim $claim): array
    {
        return array_map(static fn (OutboxRow $row): string => $row->key(), $claim->rows);
    }

    private function writer(): OutboxWriter
    {
        return new OutboxWriter($this->connection, new EnvelopeCodec());
    }

    private function store(OutboundEvent ...$events): void
    {
        $this->connection->transactional(fn () => $this->writer()->store(...$events));
    }
}
