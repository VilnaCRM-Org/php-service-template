<?php

declare(strict_types=1);

$installed = array_filter(
    [dirname(__DIR__) . '/vendor/autoload.php', dirname(__DIR__, 3) . '/vendor/autoload.php'],
    is_file(...)
);

require_once reset($installed);
