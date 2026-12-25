<?php

declare(strict_types=1);

namespace Consumer;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Uid\Uuid;
use VilnaCRM\MessengerKafka\Envelope\EventEnvelope;
use VilnaCRM\MessengerKafka\Event\OutboundEvent;
use VilnaCRM\MessengerKafka\Outbox\OutboxWriter;

/** Stores one event in the outbox, as the README of the package shows. */
#[AsCommand('consumer:publish')]
final class PublishCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
        private readonly OutboxWriter $outbox
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('key', InputArgument::REQUIRED);
        $this->addArgument('type', InputArgument::REQUIRED);
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $event = new OutboundEvent(
            'messenger-kafka.events.v1',
            (string) $input->getArgument('key'),
            new EventEnvelope(
                Uuid::v7()->toRfc4122(),
                (string) $input->getArgument('type'),
                new \DateTimeImmutable(),
                ['from' => 'consumer']
            )
        );
        $this->connection->transactional(fn () => $this->outbox->store($event));

        return Command::SUCCESS;
    }
}
