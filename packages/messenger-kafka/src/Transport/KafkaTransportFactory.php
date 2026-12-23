<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Transport;

use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\TransportFactoryInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;
use VilnaCRM\MessengerKafka\DeadLetter\DeadLetterStoreInterface;
use VilnaCRM\MessengerKafka\DeadLetter\TopicDeadLetterStore;

/**
 * Creates the transport of a `kafka://` DSN. The connection itself comes from
 * the bundle configuration and not from the DSN, so no DSN holds a password.
 *
 * @implements TransportFactoryInterface<TransportInterface>
 */
final readonly class KafkaTransportFactory implements TransportFactoryInterface
{
    private const SCHEME = 'kafka://';

    public function __construct(
        private KafkaServices $services,
        private DeadLetterStoreInterface $databaseStore
    ) {
    }

    /**
     * @param array<string, array|bool|float|int|string|null> $options
     */
    public function createTransport(
        #[\SensitiveParameter]
        string $dsn,
        array $options,
        SerializerInterface $serializer
    ): TransportInterface {
        $query = [];
        parse_str((string) parse_url($dsn, PHP_URL_QUERY), $query);
        $parsed = KafkaTransportOptionsFactory::create(
            array_replace($query, $options)
        );
        $store = match ($parsed->parksInDatabase()) {
            true => $this->databaseStore,
            false => new TopicDeadLetterStore(
                $this->services->publisher,
                $parsed->deadLetterTopic
            ),
        };

        return new KafkaTransport(
            new KafkaReceiver($this->services, $parsed, $store),
            new KafkaSender($this->services, $parsed)
        );
    }

    /**
     * @param array<string, array|bool|float|int|string|null> $options
     */
    public function supports(
        #[\SensitiveParameter]
        string $dsn,
        array $options
    ): bool {
        return str_starts_with($dsn, self::SCHEME);
    }
}
