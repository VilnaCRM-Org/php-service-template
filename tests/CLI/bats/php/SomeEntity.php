<?php

declare(strict_types=1);

namespace App\CompanySubdomain\SomeModule\Domain\Entity;

use App\CompanySubdomain\SomeModule\Application\Command\SomeCommand;

class SomeEntity
{
    public function someDomainLogic(): void
    {
        $someCommand = new SomeCommand(); // This is a violation
        $someCommand->execute();
    }
}
