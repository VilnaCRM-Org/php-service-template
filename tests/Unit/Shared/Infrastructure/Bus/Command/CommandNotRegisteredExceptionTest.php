<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Bus\Command;

use App\Shared\Domain\Bus\Command\CommandInterface;
use App\Shared\Infrastructure\Bus\Command\CommandNotRegisteredException;
use App\Tests\Unit\UnitTestCase;

final class CommandNotRegisteredExceptionTest extends UnitTestCase
{
    public function testConstruct(): void
    {
        $command = $this->createMock(CommandInterface::class);
        $commandClass = $command::class;

        $commandNotRegisteredException = new CommandNotRegisteredException(
            $command
        );

        $expectedMessage =
            sprintf(
                "The command <%s> hasn't a command handler associated",
                $commandClass
            );
        $this->assertSame(
            $expectedMessage,
            $commandNotRegisteredException->getMessage()
        );
    }
}
