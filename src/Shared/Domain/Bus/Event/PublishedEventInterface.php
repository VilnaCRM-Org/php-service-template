<?php

declare(strict_types=1);

namespace App\Shared\Domain\Bus\Event;

/**
 * A domain event that other services read. Its aggregate id is the record key, which keeps the
 * events of one aggregate in order.
 */
interface PublishedEventInterface
{
    public function aggregateId(): string;
}
