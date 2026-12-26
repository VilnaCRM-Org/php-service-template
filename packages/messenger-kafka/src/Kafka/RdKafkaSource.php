<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

use Psr\Log\LoggerInterface;
use RdKafka\Exception as RdKafkaException;
use RdKafka\KafkaConsumer;
use RdKafka\TopicPartition;
use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;

final class RdKafkaSource implements RecordSourceInterface
{
    // Another member has the partition now, starts at the last commit and reads the record again.
    private const NOT_OURS = [
        RD_KAFKA_RESP_ERR_ILLEGAL_GENERATION,
        RD_KAFKA_RESP_ERR_UNKNOWN_MEMBER_ID,
        RD_KAFKA_RESP_ERR_REBALANCE_IN_PROGRESS,
    ];

    private readonly IdleCheck $idle;
    private ?KafkaConsumer $consumer = null;

    /**
     * @param array<string, string> $settings
     * @param list<string> $topics
     */
    public function __construct(
        private readonly RdKafkaConf $conf,
        private readonly array $settings,
        private readonly array $topics,
        private readonly LoggerInterface $logger
    ) {
        $this->idle = new IdleCheck();
    }

    public function poll(int $timeoutMs): ?KafkaRecord
    {
        try {
            $message = $this->consumer()->consume($timeoutMs);
            $this->confirmBroker($message->err);
        } catch (RdKafkaException $exception) {
            throw BrokerUnavailable::because($exception);
        }

        return match ($message->err) {
            RD_KAFKA_RESP_ERR_NO_ERROR => KafkaRecord::of($message),
            RD_KAFKA_RESP_ERR__PARTITION_EOF,
            RD_KAFKA_RESP_ERR__TIMED_OUT => null,
            default => throw new BrokerUnavailable(
                sprintf('Kafka gave no record: %s', $message->errstr())
            ),
        };
    }

    public function commit(KafkaRecord $record): void
    {
        $position = new TopicPartition(
            $record->topic,
            $record->partition,
            $record->offset + 1
        );

        try {
            $this->consumer()->commit([$position]);
        } catch (RdKafkaException $exception) {
            match (in_array($exception->getCode(), self::NOT_OURS, true)) {
                true => $this->reportMove($record),
                false => throw BrokerUnavailable::because($exception),
            };
        }
    }

    private function confirmBroker(int $error): void
    {
        if ($error === RD_KAFKA_RESP_ERR__TIMED_OUT) {
            $this->idle->confirm($this->consumer());
        }
    }

    private function reportMove(KafkaRecord $record): void
    {
        $this->logger->warning(
            'The partition moved away; the record is read again.',
            ['topic' => $record->topic, 'partition' => $record->partition]
        );
    }

    private function consumer(): KafkaConsumer
    {
        return $this->consumer ??= $this->subscribe();
    }

    private function subscribe(): KafkaConsumer
    {
        $consumer = new KafkaConsumer($this->conf->create($this->settings));
        $consumer->subscribe($this->topics);

        return $consumer;
    }
}
