<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Observability;

use Symfony\Component\Filesystem\Filesystem;

final readonly class SnapshotFile
{
    public function __construct(private string $path)
    {
    }

    /** A reader sees the old file or the new one, never half of one. */
    public function write(string $content): void
    {
        if ($this->path !== '') {
            (new Filesystem())->dumpFile($this->path, $content);
        }
    }
}
