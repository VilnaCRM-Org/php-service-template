<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Unit\Envelope;

use PHPUnit\Framework\TestCase;
use VilnaCRM\MessengerKafka\Envelope\EnvelopeCodec;
use VilnaCRM\MessengerKafka\Envelope\EventEnvelope;
use VilnaCRM\MessengerKafka\Envelope\NotificationId;
use VilnaCRM\MessengerKafka\Exception\InvalidEnvelope;

final class EnvelopeCodecTest extends TestCase
{
    private const EVENT_ID = '0192f3a0-7c00-7000-8000-000000000001';
    private const USER_ID = '0192f3a0-7c00-7000-8000-0000000000aa';

    private EnvelopeCodec $codec;

    protected function setUp(): void
    {
        $this->codec = new EnvelopeCodec();
    }

    public function testWritesTheBytesOfTheRustServices(): void
    {
        $envelope = $this->envelope(['userId' => self::USER_ID], '@1794650400.250');

        self::assertSame(self::fixture(), $this->codec->encode($envelope));
    }

    public function testReadsWhatItWrote(): void
    {
        $envelope = $this->codec->decode(self::fixture());

        self::assertSame(self::EVENT_ID, $envelope->id);
        self::assertSame('user.registered', $envelope->type);
        self::assertSame(1794650400, $envelope->occurredAt->getTimestamp());
        self::assertSame(['userId' => self::USER_ID], $envelope->data);
        self::assertNull($envelope->userId);
        self::assertSame(self::fixture(), $this->codec->encode($envelope));
    }

    public function testWritesUtcAndKeepsTextAsItIs(): void
    {
        $envelope = $this->envelope(
            ['url' => 'https://a/b', 'name' => 'Вільна', 'total' => 1.0],
            '2026-11-14T12:00:00+02:00'
        );

        self::assertStringEndsWith(
            '"occurredAt":"2026-11-14T10:00:00Z","data":{"url":"https://a/b","name":"Вільна","total":1.0}}',
            $this->codec->encode($envelope)
        );
    }

    public function testNoDataIsAnObject(): void
    {
        self::assertStringEndsWith('"data":{}}', $this->codec->encode($this->envelope([])));
    }

    public function testNotificationHasTheUserBeforeTheData(): void
    {
        $id = NotificationId::of(self::EVENT_ID, 'user.registered');
        $envelope = new EventEnvelope(
            $id,
            'user.registered',
            new \DateTimeImmutable('@1794650400'),
            [],
            self::USER_ID
        );
        $payload = $this->codec->encode($envelope);

        self::assertSame(
            ['id', 'type', 'occurredAt', 'userId', 'data'],
            array_keys(json_decode($payload, true, 512, JSON_THROW_ON_ERROR))
        );
        self::assertSame(self::USER_ID, $this->codec->decode($payload)->userId);
        self::assertSame($id, NotificationId::of(strtoupper(self::EVENT_ID), 'user.registered'));
        self::assertNotSame($id, NotificationId::of(self::EVENT_ID, 'user.confirmed'));
    }

    /**
     * @dataProvider unpublishable
     */
    public function testRefusesToWrite(EventEnvelope $envelope): void
    {
        $this->expectException(InvalidEnvelope::class);

        $this->codec->encode($envelope);
    }

    /**
     * @return iterable<string, array{EventEnvelope}>
     */
    public static function unpublishable(): iterable
    {
        $at = new \DateTimeImmutable('@1794650400');
        $make = static fn (array $data, string $id = self::EVENT_ID, string $type = 'a.b', ?\DateTimeImmutable $time = null) => [
            new EventEnvelope($id, $type, $time ?? $at, $data),
        ];

        yield 'e-mail' => $make(['newEmail' => 'x']);
        yield 'nested secret' => $make(['a' => [['client_SECRET' => 'x']]]);
        yield 'token' => $make(['confirmationToken' => 'x']);
        yield 'id' => $make([], 'no-uuid');
        yield 'type with a space' => $make([], self::EVENT_ID, 'a b');
        yield 'long type' => $make([], self::EVENT_ID, str_repeat('a', 129));
        yield 'before 1970' => $make([], self::EVENT_ID, 'a', new \DateTimeImmutable('@-1'));
        yield 'not UTF-8' => $make(['a' => "\xff"]);
        yield 'too big' => $make(['a' => str_repeat('a', 65536)]);
    }

    /**
     * @dataProvider unreadable
     */
    public function testRefusesToRead(string $payload): void
    {
        $this->expectException(InvalidEnvelope::class);

        $this->codec->decode($payload);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadable(): iterable
    {
        yield 'empty' => [''];
        yield 'text' => ['"text"'];
        yield 'no id' => ['{"type":"a","occurredAt":"2026-11-14T10:00:00Z","data":{}}'];
        foreach (['id' => '1', 'type' => 'A b', 'occurredAt' => 'yesterday', 'data' => 'x'] as $name => $wrong) {
            $members = json_decode(self::fixture(), true, 512, JSON_THROW_ON_ERROR);
            $members[$name] = $wrong;
            yield 'wrong ' . $name => [json_encode($members, JSON_THROW_ON_ERROR)];
        }

        yield 'list as data' => [str_replace('{"userId":"' . self::USER_ID . '"}', '["a"]', self::fixture())];
        yield 'time that does not exist' => [str_replace('2026-11-14T10', '2026-13-14T10', self::fixture())];
        yield 'too big' => [str_pad(self::fixture(), 65537)];
    }

    private static function fixture(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 3) . '/resources/fixtures/event.json');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function envelope(array $data, string $time = '@1794650400'): EventEnvelope
    {
        return new EventEnvelope(
            self::EVENT_ID,
            'user.registered',
            new \DateTimeImmutable($time),
            $data
        );
    }
}
