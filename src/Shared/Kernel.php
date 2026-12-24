<?php

declare(strict_types=1);

namespace App\Shared;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /** Symfony looks for composer.json, which the production image does not have. */
    public function getProjectDir(): string
    {
        return dirname(__DIR__, 2);
    }
}
