<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Outbox;

use Psr\Clock\ClockInterface;

/**
 * The topics that Kafka refuses as a whole, for example because they do not exist. Their rows are
 * not claimed, so that no number of them holds back another topic. Only a later event of the same
 * key waits, whatever its topic, as the key keeps its order. When the pause ends, one row is tried. The pause is not stored: a new relay tries each topic once.
 */
final class PausedTopics
{
    private const MOST_SECONDS = 300;

    /** @var array<string, int> */
    private array $refusals = [];
    /** @var array<string, int> */
    private array $until = [];

    public function __construct(private readonly ClockInterface $clock)
    {
    }

    /** Two seconds, twice as long each time, and at most 5 minutes. */
    public function pause(string $topic): void
    {
        $refusals = ($this->refusals[$topic] ?? 0) + 1;
        $this->refusals[$topic] = $refusals;
        $this->until[$topic] = $this->now()
            + min(self::MOST_SECONDS, 2 ** min($refusals, 9));
    }

    public function resume(string $topic): void
    {
        unset($this->refusals[$topic], $this->until[$topic]);
    }

    public function has(string $topic): bool
    {
        return ($this->until[$topic] ?? 0) > $this->now();
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        $topics = array_map(strval(...), array_keys($this->until));

        return array_values(array_filter($topics, $this->has(...)));
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
