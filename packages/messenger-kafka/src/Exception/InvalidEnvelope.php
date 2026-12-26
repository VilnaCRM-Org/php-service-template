<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Exception;

/** The record breaks the envelope contract, and no retry can change that. */
final class InvalidEnvelope extends \InvalidArgumentException
{
    public static function unless(bool $condition, string $message): void
    {
        match ($condition) {
            true => null,
            false => throw new self($message),
        };
    }
}
