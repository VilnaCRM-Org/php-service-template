<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Outbox;

/**
 * How long the relay waits after a round that published nothing. Such a round is slow when many
 * rows wait for a paused topic. Then the pause is four times as long, so that the database has
 * rest, and at most five intervals.
 */
final class RelayPause
{
    /**
     * @param int $roundNs how long the round took, by `hrtime`
     *
     * @return int microseconds, for `usleep`
     */
    public static function after(int $roundNs, int $intervalMs): int
    {
        $interval = $intervalMs * 1000;
        $pause = max($interval, intdiv($roundNs, 1000) * 4);

        return min($pause, $interval * 5);
    }
}
