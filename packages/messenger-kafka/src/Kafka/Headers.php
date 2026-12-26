<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Kafka;

/** The header names that the services share. */
final class Headers
{
    public const EVENT_ID = 'x-event-id';
    public const EVENT_TYPE = 'x-event-type';
    public const ATTEMPTS = 'x-attempts';
    public const ORIGINAL_TOPIC = 'x-original-topic';
    public const ERROR_CLASS = 'x-error-class';
    public const ERROR_MESSAGE = 'x-error-message';
}
