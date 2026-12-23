<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use VilnaCRM\MessengerKafka\Outbox\RelayRound;

#[AsCommand(
    'messenger-kafka:outbox:relay',
    'Publishes the pending rows of the outbox to Kafka'
)]
final class OutboxRelayCommand extends Command implements
    SignalableCommandInterface
{
    private bool $stopping = false;

    public function __construct(
        private readonly RelayRound $round,
        private readonly int $batch = 100,
        private readonly int $pollIntervalMs = 500
    ) {
        parent::__construct();
    }

    /**
     * @return list<int>
     */
    public function getSubscribedSignals(): array
    {
        return [SIGTERM, SIGINT];
    }

    /** The batch that began is finished first. */
    public function handleSignal(
        int $signal,
        int|false $previousExitCode = 0
    ): int|false {
        $this->stopping = true;

        return false;
    }

    protected function configure(): void
    {
        $this->addOption(
            'once',
            null,
            InputOption::VALUE_NONE,
            'Stop after one batch; fails when Kafka or the database is away'
        );
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        if ($input->getOption('once')) {
            return match ($this->round->run($this->batch)) {
                null => Command::FAILURE,
                default => Command::SUCCESS,
            };
        }

        do {
            $begin = hrtime(true);
            $published = $this->round->run($this->batch);
            // A signal ends the pause early.
            usleep(match ($published) {
                null, 0 => $this->pauseUs($begin),
                default => 0,
            });
        } while (! $this->stopping);

        return Command::SUCCESS;
    }

    /**
     * A claim that finds nothing is slow when many rows wait for a paused topic. Then the pause
     * is four times as long as the round, so that the database has rest, and at most five intervals.
     */
    private function pauseUs(int $begin): int
    {
        $interval = $this->pollIntervalMs * 1000;
        $round = intdiv(hrtime(true) - $begin, 1000);

        return min(max($interval, $round * 4), $interval * 5);
    }
}
