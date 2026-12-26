<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Observability;

use App\Shared\Infrastructure\Observability\ConsoleApplication;
use App\Shared\Kernel;
use App\Tests\Unit\UnitTestCase;
use RuntimeException;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;

final class ConsoleApplicationTest extends UnitTestCase
{
    /**
     * @dataProvider verbosities
     */
    public function testInProductionAFailureIsOneCleanLine(int $verbosity): void
    {
        $text = $this->render('prod', $verbosity);
        $line = json_decode($text, true);

        $this->assertSame(1, substr_count($text, "\n"));
        $this->assertSame('A command failed.', $line['message']);
        $this->assertSame('CRITICAL', $line['level_name']);
        $this->assertSame(
            ['service' => 'core', 'env' => 'test'],
            $line['extra']
        );
        $this->assertSame(
            'no <b>mail</b> to [redacted]',
            $line['context']['exception']['message']
        );
    }

    /**
     * @return iterable<string, array{int}>
     */
    public function verbosities(): iterable
    {
        yield 'quiet' => [OutputInterface::VERBOSITY_QUIET];
        yield 'normal' => [OutputInterface::VERBOSITY_NORMAL];
    }

    public function testElsewhereAFailureStaysReadable(): void
    {
        $text = $this->render('dev', OutputInterface::VERBOSITY_NORMAL);

        $this->assertStringContainsString('to jane@example.com', $text);
        $this->assertStringNotContainsString('{', $text);
    }

    private function render(string $environment, int $verbosity): string
    {
        $bufferedOutput = new BufferedOutput($verbosity);
        $consoleApplication = new ConsoleApplication(
            new Kernel($environment, false),
            ['service' => 'core', 'env' => 'test']
        );
        $consoleApplication->renderThrowable(
            new RuntimeException('no <b>mail</b> to jane@example.com'),
            $bufferedOutput
        );

        return $bufferedOutput->fetch();
    }
}
