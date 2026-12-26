<?php

declare(strict_types=1);

namespace App\Shared\Domain\Bus\Event;

/**
 * A domain event that other services read. Its aggregate id is the record key, so the events of one
 * aggregate are written in their order. A consumer that retries one can handle a later one first.
 *
 * @psalm-api
 */
interface PublishedEventInterface
{
    public function aggregateId(): string;
}
