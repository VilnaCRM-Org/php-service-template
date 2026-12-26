<?php

declare(strict_types=1);

namespace App\Shared\Domain\Bus\Event;

/**
 * A service generated from this template may implement it.
 *
 * @psalm-api
 */
interface EventBus
{
    public function publish(DomainEvent ...$events): void;
}
