<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared;

use App\Shared\Kernel;
use App\Tests\Unit\UnitTestCase;

final class KernelTest extends UnitTestCase
{
    /** The production image has no composer.json, by which Symfony finds the directory. */
    public function testKnowsTheProjectWithoutComposerJson(): void
    {
        $this->assertSame(
            dirname(__DIR__, 3),
            (new Kernel('prod', false))->getProjectDir()
        );
    }
}
