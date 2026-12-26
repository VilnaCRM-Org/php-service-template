<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use VilnaCRM\MessengerKafka\Idempotency\ProcessedMessages;
use VilnaCRM\MessengerKafka\Outbox\OutboxStore;

#[AsCommand(
    'messenger-kafka:purge',
    'Deletes published outbox rows and old marks of processed events'
)]
final class PurgeCommand extends Command
{
    private const BATCH = 1000;

    public function __construct(
        private readonly OutboxStore $outbox,
        private readonly ProcessedMessages $processed
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'days',
            null,
            InputOption::VALUE_REQUIRED,
            'Keep this many days',
            '7'
        );
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $days = filter_var($input->getOption('days'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        if ($days === false) {
            $output->writeln('<error>--days must be above 0.</error>');

            return Command::INVALID;
        }

        $output->writeln(sprintf(
            'Deleted %d outbox rows and %d marks.',
            $this->all(
                fn (): int => $this->outbox->purge($days, self::BATCH)
            ),
            $this->all(
                fn (): int => $this->processed->purge($days, self::BATCH)
            )
        ));

        return Command::SUCCESS;
    }

    /**
     * Small transactions, so that the relay never waits long for a lock.
     *
     * @param \Closure(): int $purge
     */
    private function all(\Closure $purge): int
    {
        $total = 0;
        do {
            $deleted = $purge();
            $total += $deleted;
        } while ($deleted === self::BATCH);

        return $total;
    }
}
