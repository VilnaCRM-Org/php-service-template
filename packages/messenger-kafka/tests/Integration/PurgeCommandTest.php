<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Integration;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use VilnaCRM\MessengerKafka\Command\PurgeCommand;
use VilnaCRM\MessengerKafka\Idempotency\ProcessedMessages;
use VilnaCRM\MessengerKafka\Outbox\OutboxStore;

final class PurgeCommandTest extends IntegrationTestCase
{
    // One more than a batch of the command, and 8 days old.
    private const OLD_ROWS = <<<'SQL'
        INSERT INTO outbox_messages
            (id, topic, record_key, event_type, payload, occurred_at, published_at)
        SELECT gen_random_uuid(), 't', 'k', 'e', '{}', now(), now() - interval '8 days'
        FROM generate_series(1, 1001)
        SQL;
    private const OLD_MARKS = <<<'SQL'
        INSERT INTO processed_messages (consumer, event_id, event_type, processed_at)
        SELECT 'c', gen_random_uuid(), 'e', now() - interval '8 days'
        FROM generate_series(1, 1001)
        SQL;

    private CommandTester $tester;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection->executeStatement(self::OLD_ROWS);
        $this->connection->executeStatement(self::OLD_MARKS);
        $this->tester = new CommandTester(new PurgeCommand(
            new OutboxStore($this->connection),
            new ProcessedMessages($this->connection)
        ));
    }

    public function testDeletesMoreThanOneBatchOfBoth(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester->execute([]));
        self::assertStringContainsString(
            'Deleted 1001 outbox rows and 1001 marks.',
            $this->tester->getDisplay()
        );
        self::assertSame([0, 0], $this->counts());
    }

    public function testKeepsWhatIsYounger(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester->execute(['--days' => '9']));
        self::assertSame([1001, 1001], $this->counts());
    }

    /**
     * @testWith ["0"]
     *           ["-5"]
     *           ["week"]
     */
    public function testRefusesDaysThatWouldDeleteEverything(string $days): void
    {
        self::assertSame(Command::INVALID, $this->tester->execute(['--days' => $days]));
        self::assertSame([1001, 1001], $this->counts());
    }

    /**
     * @return array{int, int}
     */
    private function counts(): array
    {
        return [
            (int) $this->connection->fetchOne('SELECT count(*) FROM outbox_messages'),
            (int) $this->connection->fetchOne('SELECT count(*) FROM processed_messages'),
        ];
    }
}
