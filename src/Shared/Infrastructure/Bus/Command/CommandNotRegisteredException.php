<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Bus\Command;

use App\Shared\Domain\Bus\Command\CommandInterface;
use RuntimeException;

final class CommandNotRegisteredException extends RuntimeException
{
    public function __construct(CommandInterface $command)
    {
        $commandClass = $command::class;

        parent::__construct(
            sprintf(
                "The command <%s> hasn't a command handler associated",
                $commandClass
            )
        );
    }
}
