<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use Psr\Log\LoggerInterface;
use RdKafka\Conf;
use RdKafka\KafkaConsumer;
use RdKafka\Producer;

final readonly class RdKafkaConf
{
    public function __construct(private LoggerInterface $logger)
    {
    }

    /**
     * @param array<string, string> $settings
     */
    public function create(array $settings): Conf
    {
        $conf = new Conf();
        array_walk($settings, static fn (
            string $value,
            string $name
        ) => $conf->set($name, $value));

        // Without these callbacks librdkafka writes to stderr in a format of its own.
        $conf->setErrorCb($this->logError(...));
        $conf->setLogCb($this->logDetail(...));

        return $conf;
    }

    private function logError(
        KafkaConsumer|Producer $client,
        int $error,
        string $reason
    ): void {
        $this->logger->warning('Kafka connection problem: {error}', [
            'error' => rd_kafka_err2str($error),
            'reason' => $reason,
        ]);
    }

    /** The error callback reports what matters, once; these lines repeat with every attempt. */
    private function logDetail(
        KafkaConsumer|Producer $client,
        int $level,
        string $facility,
        string $message
    ): void {
        $this->logger->debug('Kafka client: {message}', [
            'level' => $level,
            'facility' => $facility,
            'message' => $message,
        ]);
    }
}
