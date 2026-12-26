<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Outbox;

/** The rows that one relay holds until its lease runs out. */
final readonly class Claim
{
    /**
     * @param list<OutboxRow> $rows in the order of their positions
     */
    public function __construct(
        public string $token,
        public array $rows
    ) {
    }

    /**
     * @return list<int>
     */
    public function positions(): array
    {
        return array_map(
            static fn (OutboxRow $row): int => $row->position(),
            $this->rows
        );
    }

    /** The same for every row, because one statement claimed them. */
    public function until(): string
    {
        return $this->rows[0]->claimedUntil();
    }
}
