<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Exception;

use Symfony\Component\Messenger\Exception\TransportException;

/** The broker answered and refused this record, for example because it is too large. */
final class RecordRefused extends TransportException
{
}
