<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Observability;

use DateTimeImmutable;
use Monolog\Level;
use Monolog\LogRecord;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Throwable;

/**
 * Symfony prints an exception that ends a command as plain text, with all that its messages
 * hold. In production that is the log of a pod, so it becomes a clean line like the others.
 */
final class ConsoleApplication extends Application
{
    /**
     * @param array<string, string> $origin `service` and `env`: without a kernel that
     *                                      starts, no service can tell them
     */
    public function __construct(
        KernelInterface $kernel,
        private readonly array $origin
    ) {
        parent::__construct($kernel);
    }

    public function renderThrowable(
        Throwable $throwable,
        OutputInterface $output
    ): void {
        match ($this->getKernel()->getEnvironment()) {
            'prod' => $this->doRenderThrowable($throwable, $output),
            default => parent::renderThrowable($throwable, $output),
        };
    }

    protected function doRenderThrowable(
        Throwable $throwable,
        OutputInterface $output
    ): void {
        match ($this->getKernel()->getEnvironment()) {
            'prod' => $output->write(
                $this->line($throwable),
                false,
                OutputInterface::OUTPUT_RAW | OutputInterface::VERBOSITY_QUIET
            ),
            default => parent::doRenderThrowable($throwable, $output),
        };
    }

    private function line(Throwable $throwable): string
    {
        return (new ScrubbingJsonFormatter())->format(new LogRecord(
            new DateTimeImmutable(),
            'console',
            Level::Critical,
            'A command failed.',
            ['exception' => $throwable],
            $this->origin
        ));
    }
}
