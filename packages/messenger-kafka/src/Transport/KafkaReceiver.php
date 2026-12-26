<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Transport;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\SentForRetryStamp;
use Symfony\Component\Messenger\Transport\Receiver\ReceiverInterface;
use VilnaCRM\MessengerKafka\DeadLetter\DeadLetterStoreInterface;
use VilnaCRM\MessengerKafka\DeadLetter\Failure;
use VilnaCRM\MessengerKafka\Event\InboundEvent;
use VilnaCRM\MessengerKafka\Exception\DatabaseUnavailable;
use VilnaCRM\MessengerKafka\Exception\InvalidEnvelope;
use VilnaCRM\MessengerKafka\Kafka\KafkaRecord;

/**
 * The offset of a record is committed only after the record was handled, sent to
 * the retry topic or stored as a dead letter. When that is impossible the
 * exception ends the worker, and the next one reads the record again.
 */
final readonly class KafkaReceiver implements ReceiverInterface
{
    // In one call, so that a signal still ends the worker soon.
    private const MOST_INVALID = 100;

    private RecordReader $reader;
    private FailedRecordHandler $failures;

    public function __construct(
        private KafkaServices $services,
        private KafkaTransportOptions $options,
        DeadLetterStoreInterface $deadLetters
    ) {
        $this->reader = new RecordReader($services, $options);
        $this->failures = new FailedRecordHandler(
            $services,
            $options,
            $deadLetters
        );
    }

    /**
     * @return list<Envelope>
     */
    public function get(): array
    {
        $left = self::MOST_INVALID;
        do {
            --$left;
            $record = $this->reader->next();
            $envelopes = array_filter([$this->receive($record)]);
            // The worker sleeps after an empty answer, so records that are no event are passed here.
            $isDone = in_array(
                true,
                [$record === null, $envelopes !== [], $left === 0],
                true
            );
        } while (! $isDone);

        return $envelopes;
    }

    /**
     * The worker of Symfony 7.4 also acknowledges a failed message that Messenger sent again, where
     * older ones reject it. KafkaSender publishes nothing for it, so it has to take the retry topic.
     */
    public function ack(Envelope $envelope): void
    {
        if ($envelope->last(SentForRetryStamp::class)?->isSent === true) {
            $this->reject($envelope);

            return;
        }

        $this->reader->commit(KafkaRecordStamp::of($envelope)->record);
        $this->services->metrics->consumed($this->options->topic);
    }

    public function reject(Envelope $envelope): void
    {
        $record = KafkaRecordStamp::of($envelope)->record;
        $details = $envelope->last(ErrorDetailsStamp::class)
            ?? new ErrorDetailsStamp(\RuntimeException::class, 0, '');
        if ($details->getExceptionClass() === DatabaseUnavailable::class) {
            throw new DatabaseUnavailable(
                'The worker stops; the next one reads the record again.'
            );
        }

        $this->fail($record, Failure::of(
            $details->getExceptionClass(),
            $details->getExceptionMessage()
        ));
    }

    /** Returns null for a record that is no event; it becomes a dead letter. */
    private function receive(?KafkaRecord $record): ?Envelope
    {
        try {
            return match ($record) {
                null => null,
                default => $this->envelope($record),
            };
        } catch (InvalidEnvelope $exception) {
            $this->fail($record, Failure::invalid($exception->getMessage()));

            return null;
        }
    }

    private function envelope(KafkaRecord $record): Envelope
    {
        $event = $this->services->codec->decode($record->payload);

        return new Envelope(
            new InboundEvent(
                $this->options->topic,
                (string) $record->key,
                $event
            ),
            [new KafkaRecordStamp($record, $this->options->consumerGroup)]
        );
    }

    private function fail(KafkaRecord $record, Failure $failure): void
    {
        $this->failures->handle($record, $failure);
        $this->reader->commit($record);
        $this->services->metrics->failed($this->options->topic);
    }
}
