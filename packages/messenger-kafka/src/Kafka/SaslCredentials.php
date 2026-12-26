<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use VilnaCRM\MessengerKafka\Exception\InvalidConfiguration;

final readonly class SaslCredentials
{
    private const MECHANISMS = ['PLAIN', 'SCRAM-SHA-256', 'SCRAM-SHA-512'];

    public function __construct(
        private string $mechanism = 'SCRAM-SHA-512',
        #[\SensitiveParameter]
        private string $username = '',
        #[\SensitiveParameter]
        private string $password = ''
    ) {
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['mechanism' => $this->mechanism];
    }

    /**
     * @return array<string, string>
     */
    public function settings(): array
    {
        $this->assertComplete();

        return [
            'sasl.mechanism' => $this->mechanism,
            'sasl.username' => $this->username,
            'sasl.password' => $this->password,
        ];
    }

    private function assertComplete(): void
    {
        InvalidConfiguration::unless(
            in_array($this->mechanism, self::MECHANISMS, true),
            sprintf(
                'KAFKA_SASL_MECHANISM must be one of %s.',
                implode(', ', self::MECHANISMS)
            )
        );
        InvalidConfiguration::unless(
            ! in_array('', [$this->username, $this->password], true),
            'KAFKA_SASL_USERNAME and KAFKA_SASL_PASSWORD must be set for SASL.'
        );
    }
}
