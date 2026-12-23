<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Outbox;

use VilnaCRM\MessengerKafka\Exception\RecordRefused;

final class BatchResult
{
    private bool $complete = true;
    /** @var array<string, bool> */
    private array $closedTopics = [];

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

    public function refuse(
        int $position,
        string $topic,
        RecordRefused $reason
    ): void {
        $this->addRefused($position);
        $this->closedTopics[$topic] = $reason->concernsTopic();
    }

    /** Kafka refuses the whole topic, so its other rows need no try of their own. */
    public function isClosed(string $topic): bool
    {
        return $this->closedTopics[$topic] ?? false;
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
