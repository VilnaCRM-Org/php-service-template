<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Outbox;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Symfony\Component\Uid\Uuid;

/**
 * The SQL of the relay. Each statement is a transaction of its own, so no lock
 * and no snapshot is held while the broker is written to, and PgBouncer in
 * transaction mode is enough.
 */
final readonly class OutboxStore
{
    // A row is taken only when no earlier row of its key is pending, which keeps a key in order.
    private const CLAIM = <<<'SQL'
        UPDATE outbox_messages
        SET claim_token = :token,
            claimed_until = now() + make_interval(secs => :lease)
        WHERE position = ANY(ARRAY(
            SELECT candidate.position FROM outbox_messages AS candidate
            WHERE candidate.published_at IS NULL
              AND (candidate.claimed_until IS NULL
                   OR candidate.claimed_until < now())
              AND candidate.topic NOT IN (
                  SELECT jsonb_array_elements_text(:paused::jsonb))
              AND NOT EXISTS (
                  SELECT 1 FROM outbox_messages AS earlier
                  WHERE earlier.record_key = candidate.record_key
                    AND earlier.position < candidate.position
                    AND earlier.published_at IS NULL)
            ORDER BY candidate.position
            LIMIT :batch FOR UPDATE SKIP LOCKED))
        RETURNING position, id, topic, record_key, event_type, payload,
                  claimed_until
        SQL;
    // Matches only rows that still carry this claim: a relay whose lease ran out changes nothing.
    // A refused row pauses, twice as long each time and at most 5 minutes. Otherwise rows that Kafka
    // never takes would fill each batch. PausedTopics does the same for a whole topic.
    private const SETTLE = <<<'SQL'
        UPDATE outbox_messages
        SET published_at =
                CASE WHEN position = ANY(:published::bigint[]) THEN now() END,
            attempts = attempts
                + (position = ANY(:refused::bigint[]))::int,
            claim_token = NULL,
            claimed_until = CASE WHEN position = ANY(:refused::bigint[])
                THEN now() + make_interval(
                    secs => least(300, 2 ^ least(attempts, 9))) END
        WHERE position = ANY(:claimed::bigint[]) AND claim_token = :token
          AND claimed_until = :until AND published_at IS NULL
        RETURNING published_at IS NOT NULL AS published
        SQL;
    private const BACKLOG = <<<'SQL'
        SELECT count(*) AS pending,
               COALESCE(EXTRACT(EPOCH FROM now() - min(occurred_at)), 0)
                   AS oldest
        FROM outbox_messages WHERE published_at IS NULL
        SQL;
    private const PURGE = <<<'SQL'
        DELETE FROM outbox_messages WHERE position = ANY(ARRAY(
            SELECT position FROM outbox_messages
            WHERE published_at < now() - make_interval(days => :days)
            ORDER BY published_at LIMIT :batch))
        SQL;

    public function __construct(private Connection $connection)
    {
    }

    /**
     * @param list<string> $paused topics whose rows are left alone
     */
    public function claim(int $batch, int $leaseMs, array $paused = []): Claim
    {
        $token = Uuid::v4()->toRfc4122();
        $rows = array_map(
            static fn (array $columns): OutboxRow => new OutboxRow($columns),
            $this->connection->fetchAllAssociative(self::CLAIM, [
                'token' => $token,
                'lease' => $leaseMs / 1000,
                'batch' => $batch,
                'paused' => json_encode($paused, JSON_THROW_ON_ERROR),
            ])
        );
        usort($rows, static fn (OutboxRow $one, OutboxRow $two): int => $one
            ->position() <=> $two->position());

        return new Claim($token, $rows);
    }

    /** Returns how many of the published rows were marked. */
    public function settle(Claim $claim, BatchResult $result): int
    {
        $parameters = [
            'published' => self::positions($result->published()),
            'refused' => self::positions($result->refused()),
            'claimed' => self::positions($claim->positions()),
            'token' => $claim->token,
            'until' => $claim->until(),
        ];

        try {
            $marked = $this->connection
                ->fetchFirstColumn(self::SETTLE, $parameters);
        } catch (DriverException) {
            // Published rows that stay unmarked are published twice, so it is worth a second try.
            $this->reconnect();
            $marked = $this->connection
                ->fetchFirstColumn(self::SETTLE, $parameters);
        }

        return count(array_filter($marked));
    }

    /**
     * @return array{pending: int, oldest: float}
     */
    public function backlog(): array
    {
        $row = (array) $this->connection->fetchAssociative(self::BACKLOG);

        return [
            'pending' => (int) $row['pending'],
            'oldest' => (float) $row['oldest'],
        ];
    }

    public function purge(int $days, int $batch): int
    {
        return (int) $this->connection->executeStatement(self::PURGE, [
            'days' => $days,
            'batch' => $batch,
        ]);
    }

    /** Releases a broken connection; the next statement opens a new one. */
    public function reconnect(): void
    {
        $this->connection->close();
    }

    /**
     * @param list<int> $positions
     */
    private static function positions(array $positions): string
    {
        return sprintf('{%s}', implode(',', $positions));
    }
}
