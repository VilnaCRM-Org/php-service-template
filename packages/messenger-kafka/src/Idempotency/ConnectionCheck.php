<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Idempotency;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ConnectionException;
use VilnaCRM\MessengerKafka\Exception\DatabaseUnavailable;

/**
 * A lost connection fails every following message too. Without this check a
 * restart of the database would send good messages to the dead letters.
 */
final class ConnectionCheck
{
    /**
     * @throws DatabaseUnavailable when the failure is not about the message
     */
    public static function after(
        \Throwable $cause,
        Connection $connection
    ): void {
        try {
            self::assertNotLost($cause);
            $connection->executeQuery('SELECT 1');
        } catch (\Throwable $exception) {
            throw new DatabaseUnavailable($exception->getMessage(), 0, $cause);
        }
    }

    /** DBAL connects again by itself, so the query alone would hide a lost connection. */
    private static function assertNotLost(?\Throwable $cause): void
    {
        match (true) {
            $cause === null => null,
            $cause instanceof ConnectionException => throw $cause,
            default => self::assertNotLost($cause->getPrevious()),
        };
    }
}
