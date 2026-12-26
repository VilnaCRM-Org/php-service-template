<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Envelope;

use Symfony\Component\Uid\Uuid;

/** One domain event gives each of its notifications the same id every time. */
final class NotificationId
{
    /** Never change it: the ids that the services already published were built with it. */
    public const NAMESPACE = 'b73ffec5-4b35-42d6-af14-8d81d3085689';

    public static function of(string $eventId, string $type): string
    {
        $name = sprintf('%s|%s', strtolower($eventId), $type);

        return Uuid::v5(Uuid::fromString(self::NAMESPACE), $name)->toRfc4122();
    }
}
