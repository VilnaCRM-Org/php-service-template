<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\DeadLetter;

use Symfony\Component\Messenger\Exception\UnrecoverableExceptionInterface;

final readonly class Failure
{
    public const TRANSIENT = 'transient';
    public const PERMANENT = 'permanent';
    public const INVALID = 'invalid';

    private function __construct(
        public string $class,
        public string $message
    ) {
    }

    public static function invalid(string $message): self
    {
        return new self(self::INVALID, MessageScrubber::scrub($message));
    }

    public static function of(string $exceptionClass, string $message): self
    {
        $isPermanent = is_a(
            $exceptionClass,
            UnrecoverableExceptionInterface::class,
            true
        );
        $class = match ($isPermanent) {
            true => self::PERMANENT,
            false => self::TRANSIENT,
        };

        return new self($class, MessageScrubber::scrub($message));
    }

    public function isTransient(): bool
    {
        return $this->class === self::TRANSIENT;
    }
}
