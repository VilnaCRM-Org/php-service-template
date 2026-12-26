<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Unit\Kafka;

use PHPUnit\Framework\TestCase;
use VilnaCRM\MessengerKafka\Exception\BrokerUnavailable;
use VilnaCRM\MessengerKafka\Exception\RecordRefused;
use VilnaCRM\MessengerKafka\Kafka\DeliveryReport;

final class DeliveryReportTest extends TestCase
{
    public function testADeliveredRecordKeepsTheProducer(): void
    {
        self::assertTrue(DeliveryReport::isAnswer(RD_KAFKA_RESP_ERR_NO_ERROR));

        DeliveryReport::assertDelivered(RD_KAFKA_RESP_ERR_NO_ERROR, 'a.v1');
    }

    /**
     * @testWith [10]
     *           [3]
     *           [29]
     *           [-188]
     */
    public function testARefusedRecordKeepsTheProducer(int $error): void
    {
        self::assertTrue(DeliveryReport::isAnswer($error));

        $this->expectException(RecordRefused::class);
        $this->expectExceptionMessage('"a.v1"');
        DeliveryReport::assertDelivered($error, 'a.v1');
    }

    /**
     * A fatal error, no report, a record that timed out, a cluster that refuses the user.
     *
     * @testWith [-150]
     *           [-185]
     *           [-192]
     *           [31]
     */
    public function testAnyOtherErrorCostsTheProducer(int $error): void
    {
        self::assertFalse(DeliveryReport::isAnswer($error));

        $this->expectException(BrokerUnavailable::class);
        DeliveryReport::assertDelivered($error, 'a.v1');
    }
}
