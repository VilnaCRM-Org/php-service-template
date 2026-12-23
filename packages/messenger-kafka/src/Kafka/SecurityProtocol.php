<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use VilnaCRM\MessengerKafka\Exception\InvalidConfiguration;

final readonly class SecurityProtocol
{
    private const ENCRYPTED = ['ssl', 'sasl_ssl'];
    private const NAMES = ['plaintext', 'sasl_plaintext', ...self::ENCRYPTED];

    private string $name;

    /** Takes the upper case of the Java clients too. */
    public function __construct(string $name, bool $requireEncryption)
    {
        $allowed = match ($requireEncryption) {
            true => self::ENCRYPTED,
            false => self::NAMES,
        };
        $this->name = strtolower($name);
        InvalidConfiguration::unless(
            in_array($this->name, $allowed, true),
            sprintf(
                'KAFKA_SECURITY_PROTOCOL must be one of %s.',
                implode(', ', $allowed)
            )
        );
    }

    public function name(): string
    {
        return $this->name;
    }

    public function usesSasl(): bool
    {
        return str_starts_with($this->name, 'sasl_');
    }
}
