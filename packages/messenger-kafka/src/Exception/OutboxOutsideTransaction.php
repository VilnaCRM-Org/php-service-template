<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Exception;

/** An event was stored outside the transaction that changes the aggregate. */
final class OutboxOutsideTransaction extends \LogicException
{
    public function __construct()
    {
        parent::__construct(
            'The outbox stores an event only in the transaction of its cause.'
        );
    }
}
