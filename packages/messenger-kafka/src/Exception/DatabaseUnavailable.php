<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Exception;

/** The database went away while a message was handled. The message itself is not to blame. */
final class DatabaseUnavailable extends \RuntimeException
{
}
