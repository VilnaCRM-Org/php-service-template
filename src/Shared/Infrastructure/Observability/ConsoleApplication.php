<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability;

use Monolog\Level;
use Monolog\LogRecord;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Symfony prints an exception that ends a command as plain text, with all that its messages
 * hold. In production that is the log of a pod, so it becomes a clean line like the others.
 */
final class ConsoleApplication extends Application
{
    public function renderThrowable(
        \Throwable $e,
        OutputInterface $output
    ): void {
        match ($this->getKernel()->getEnvironment()) {
            'prod' => $this->doRenderThrowable($e, $output),
            default => parent::renderThrowable($e, $output),
        };
    }

    protected function doRenderThrowable(
        \Throwable $e,
        OutputInterface $output
    ): void {
        match ($this->getKernel()->getEnvironment()) {
            'prod' => $output->write(
                $this->line($e),
                false,
                OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET
            ),
            default => parent::doRenderThrowable($e, $output),
        };
    }

    private function line(\Throwable $exception): string
    {
        return (new ScrubbingJsonFormatter())->format(new LogRecord(
            new \DateTimeImmutable(),
            'console',
            Level::Critical,
            'A command failed.',
            ['exception' => $exception]
        ));
    }
}
