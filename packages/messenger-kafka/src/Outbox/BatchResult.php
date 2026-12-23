<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Outbox;

final class BatchResult
{
    private bool $complete = true;

    /**
     * @param int $deadline by `hrtime`: no publish begins after it
     * @param list<int> $published positions of the rows that Kafka confirmed
     * @param list<int> $refused positions of the rows that Kafka never takes
     */
    public function __construct(
        private int $deadline,
        private array $published = [],
        private array $refused = []
    ) {
    }

    public function isOpen(): bool
    {
        return hrtime(true) <= $this->deadline;
    }

    public function addPublished(int $position): void
    {
        $this->published[] = $position;
    }

    public function addRefused(int $position): void
    {
        $this->refused[] = $position;
    }

    /** The broker is away: no later row is tried. */
    public function interrupt(): void
    {
        $this->deadline = 0;
        $this->complete = false;
    }

    /**
     * @return list<int>
     */
    public function published(): array
    {
        return $this->published;
    }

    /**
     * @return list<int>
     */
    public function refused(): array
    {
        return $this->refused;
    }

    /** False when the broker went away before the last row. */
    public function isComplete(): bool
    {
        return $this->complete;
    }
}
