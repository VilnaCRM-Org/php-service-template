<?php

declare(strict_types=1);

namespace App\Shared\Domain\Factory;

interface EventIdFactoryInterface
{
    public function create(): string;
}
