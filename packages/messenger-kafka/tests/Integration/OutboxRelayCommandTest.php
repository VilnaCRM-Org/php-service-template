<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Integration;

use Psr\Log\NullLogger;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use VilnaCRM\MessengerKafka\Command\OutboxRelayCommand;
use VilnaCRM\MessengerKafka\Envelope\EnvelopeCodec;
use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;
use VilnaCRM\MessengerKafka\Observability\MetricsInterface;
use VilnaCRM\MessengerKafka\Outbox\BatchPublisher;
use VilnaCRM\MessengerKafka\Outbox\OutboxRelay;
use VilnaCRM\MessengerKafka\Outbox\OutboxStore;
use VilnaCRM\MessengerKafka\Outbox\OutboxWriter;
use VilnaCRM\MessengerKafka\Outbox\PausedTopics;
use VilnaCRM\MessengerKafka\Outbox\RelayRound;
use VilnaCRM\MessengerKafka\Tests\Double\MemoryBroker;

/** The loop ends by the signal that it gets in its last round. */
final class OutboxRelayCommandTest extends IntegrationTestCase
{
    private const INTERVAL_MS = 400;

    private MemoryBroker $broker;
    private OutboxRelayCommand $command;
    private int $rounds = 0;
    private int $lastRound = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->broker = new MemoryBroker();
        $this->command = $this->command();
    }

    public function testARoundWithoutWorkIsFollowedByAPause(): void
    {
        $this->lastRound = 2;

        self::assertGreaterThanOrEqual(2 * self::INTERVAL_MS, $this->durationOfRun());
        self::assertSame(2, $this->rounds);
    }

    public function testARoundThatFailedIsFollowedByAPause(): void
    {
        $this->store('a');
        $this->broker->failures = [new BrokerUnavailable('away')];

        self::assertGreaterThanOrEqual(self::INTERVAL_MS, $this->durationOfRun());
        self::assertSame([], $this->broker->published);
    }

    public function testARoundThatPublishedIsFollowedByTheNextOne(): void
    {
        $this->store('a', 'b', 'c');
        $this->lastRound = 3;

        self::assertLessThan(2 * self::INTERVAL_MS, $this->durationOfRun());
        self::assertCount(3, $this->broker->published);
    }

    public function testOneRoundTellsWhetherItWorked(): void
    {
        $this->store('a');
        $this->broker->failures = [new BrokerUnavailable('away')];
        $tester = new CommandTester($this->command);

        self::assertSame(Command::FAILURE, $tester->execute(['--once' => true]));
        self::assertSame(Command::SUCCESS, $tester->execute(['--once' => true]));
        self::assertCount(1, $this->broker->published);
        self::assertSame(2, $this->rounds);
    }

    public function testStopsByTheSignalsOfKubernetesAndATerminal(): void
    {
        self::assertSame([SIGTERM, SIGINT], $this->command->getSubscribedSignals());
    }

    /** Returns how many milliseconds it ran. */
    private function durationOfRun(): float
    {
        $begin = hrtime(true);
        $status = (new CommandTester($this->command))->execute([]);

        self::assertSame(Command::SUCCESS, $status);

        return (hrtime(true) - $begin) / 1e6;
    }

    private function command(): OutboxRelayCommand
    {
        $metrics = $this->createMock(MetricsInterface::class);
        $metrics->method('alive')->willReturnCallback(function (): void {
            if (++$this->rounds === $this->lastRound) {
                self::assertFalse($this->command->handleSignal(SIGTERM));
            }
        });
        $logger = new NullLogger();
        $store = new OutboxStore($this->connection);
        $publisher = new BatchPublisher(
            $this->broker,
            $metrics,
            $logger,
            new PausedTopics(self::clock())
        );
        $relay = new OutboxRelay($store, $publisher, $metrics, $logger);
        $round = new RelayRound($relay, $store, $metrics, $logger);

        return new OutboxRelayCommand($round, 1, self::INTERVAL_MS);
    }

    private function store(string ...$keys): void
    {
        $writer = new OutboxWriter($this->connection, new EnvelopeCodec());
        $events = array_map(self::event(...), $keys);
        $this->connection->transactional(static fn () => $writer->store(...$events));
    }
}
