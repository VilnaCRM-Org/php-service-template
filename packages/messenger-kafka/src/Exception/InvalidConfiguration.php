<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Exception;

/** The settings are wrong; the service must not start with them. */
final class InvalidConfiguration extends \InvalidArgumentException
{
    public static function unless(bool $condition, string $message): void
    {
        match ($condition) {
            true => null,
            false => throw new self($message),
        };
    }
}
