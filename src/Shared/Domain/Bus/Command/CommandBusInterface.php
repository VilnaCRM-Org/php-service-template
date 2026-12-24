<?php

declare(strict_types=1);

namespace App\Shared\Domain\Bus\Command;

/**
 * The bus that a service generated from this template sends its commands to.
 *
 * @psalm-api
 */
interface CommandBusInterface
{
    public function dispatch(CommandInterface $command): void;
}
