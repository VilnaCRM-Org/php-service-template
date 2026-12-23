<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Transport;

use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use VilnaCRM\MessengerKafka\Envelope\EnvelopeCodec;
use VilnaCRM\MessengerKafka\Kafka\RecordPublisherInterface;
use VilnaCRM\MessengerKafka\Kafka\RecordSourceFactoryInterface;
use VilnaCRM\MessengerKafka\Observability\MetricsInterface;

/** What every transport of an application shares. */
final readonly class KafkaServices
{
    public function __construct(
        public RecordPublisherInterface $publisher,
        public RecordSourceFactoryInterface $sources,
        public EnvelopeCodec $codec,
        public MetricsInterface $metrics,
        public ClockInterface $clock,
        public LoggerInterface $logger
    ) {
    }
}
