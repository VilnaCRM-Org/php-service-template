<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Unit\Kafka;

use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use VilnaCRM\MessengerKafka\Kafka\RdKafkaConf;

final class RdKafkaConfTest extends TestCase
{
    public function testTheClientGetsEverySetting(): void
    {
        $settings = ['client.id' => 'core', 'group.id' => 'g'];
        $conf = (new RdKafkaConf(new NullLogger()))->create($settings);

        self::assertSame($settings, array_intersect_key($conf->dump(), $settings));
    }
}
