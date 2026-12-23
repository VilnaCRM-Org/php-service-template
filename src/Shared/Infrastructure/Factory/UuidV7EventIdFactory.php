<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Factory;

use App\Shared\Domain\Factory\EventIdFactoryInterface;
use Symfony\Component\Uid\Uuid;

/** A UUID v7 starts with its time, so new event ids land at the end of an index. */
final class UuidV7EventIdFactory implements EventIdFactoryInterface
{
    public function create(): string
    {
        return Uuid::v7()->toRfc4122();
    }
}
