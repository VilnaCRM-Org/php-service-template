<?php

declare(strict_types=1);

namespace VilnaCRM\MessengerKafka\Tests\Unit\Envelope;

use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;
use VilnaCRM\MessengerKafka\Envelope\EnvelopeCodec;
use VilnaCRM\MessengerKafka\Envelope\EventEnvelope;
use VilnaCRM\MessengerKafka\Envelope\NotificationId;
use VilnaCRM\MessengerKafka\Exception\InvalidEnvelope;

final class EnvelopeCodecTest extends TestCase
{
    private const EVENT_ID = '0192f3a0-7c00-7000-8000-000000000001';
    private const USER_ID = '0192f3a0-7c00-7000-8000-0000000000aa';
    // Any version but 0, unlike the id of an event.
    private const PROJECT_ID = '9b2f0d2e-3c4d-4e5f-8a6b-7c8d9e0f1a2b';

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

    public function testWritesWhatTheSchemaAllows(): void
    {
        $schema = (string) file_get_contents(dirname(__DIR__, 3) . '/resources/event-envelope.schema.json');
        $validator = new Validator();
        $notification = new EventEnvelope(
            self::EVENT_ID,
            'user.registered',
            new \DateTimeImmutable('2028-02-29T10:00:00Z'),
            [],
            self::USER_ID,
            self::PROJECT_ID
        );

        foreach ([$this->envelope(['a' => ['b']]), $notification] as $envelope) {
            $payload = json_decode($this->codec->encode($envelope), false, 512, JSON_THROW_ON_ERROR);
            self::assertTrue($validator->validate($payload, $schema)->isValid());
        }

        self::assertFalse($validator->validate((object) ['id' => self::EVENT_ID], $schema)->isValid());
    }

    /** The contract and its examples come from the platform (docs/kafka.md, "Envelope"). */
    public function testReadsEveryValidExampleOfTheContract(): void
    {
        $schema = (string) file_get_contents(dirname(__DIR__, 3) . '/resources/event-envelope.schema.json');
        $examples = self::examples('valid');

        self::assertCount(3, $examples);
        foreach ($examples as $example) {
            $written = $this->codec->encode($this->codec->decode($example));
            $record = json_decode($written, false, 512, JSON_THROW_ON_ERROR);
            self::assertTrue((new Validator())->validate($record, $schema)->isValid());
        }
    }

    /** What may be read is more than what may be written, so a decoded example can pass. */
    public function testWritesNoInvalidExampleOfTheContract(): void
    {
        $schema = (string) file_get_contents(dirname(__DIR__, 3) . '/resources/event-envelope.schema.json');
        $examples = self::examples('invalid');

        self::assertCount(6, $examples);
        foreach ($examples as $name => $example) {
            $record = json_decode($example, false, 512, JSON_THROW_ON_ERROR);
            self::assertFalse((new Validator())->validate($record, $schema)->isValid(), $name);
            try {
                $written = $this->codec->encode($this->codec->decode($example));
            } catch (InvalidEnvelope) {
                continue;
            }

            // The time of another zone is written in UTC.
            self::assertSame('local-time.json', $name);
            self::assertStringContainsString('"2026-12-24T08:15:30Z"', $written);
        }
    }

    public function testReadsALeapSecondAndTheIdOfAnyVersion(): void
    {
        $payload = str_replace(
            ['2026-11-14T10:00:00', self::EVENT_ID],
            ['2026-12-31T23:59:60', self::PROJECT_ID],
            self::fixture()
        );
        $envelope = $this->codec->decode($payload);

        self::assertSame(self::PROJECT_ID, $envelope->id);
        self::assertSame('2027-01-01', $envelope->occurredAt->format('Y-m-d'));
    }

    public function testReadsPastAMemberThatItDoesNotKnow(): void
    {
        $payload = str_replace('"data":', '"added":{"later":[1]},"data":', self::fixture());

        self::assertSame(self::fixture(), $this->codec->encode($this->codec->decode($payload)));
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
            self::USER_ID,
            strtoupper(self::PROJECT_ID)
        );
        $payload = $this->codec->encode($envelope);

        self::assertSame(
            ['id', 'type', 'occurredAt', 'userId', 'projectId', 'data'],
            array_keys(json_decode($payload, true, 512, JSON_THROW_ON_ERROR))
        );
        self::assertSame(self::USER_ID, $this->codec->decode($payload)->userId);
        self::assertSame(self::PROJECT_ID, $this->codec->decode($payload)->projectId);
        self::assertSame($id, NotificationId::of(strtoupper(self::EVENT_ID), 'user.registered'));
        self::assertNotSame($id, NotificationId::of(self::EVENT_ID, 'user.confirmed'));
    }

    public function testTheLargestEnvelope(): void
    {
        $empty = strlen($this->codec->encode($this->envelope(['a' => ''])));
        $payload = $this->codec->encode($this->envelope(['a' => str_repeat('a', 65536 - $empty)]));

        self::assertSame(65536, strlen($payload));
        self::assertSame($payload, $this->codec->encode($this->codec->decode($payload)));
        $this->expectException(InvalidEnvelope::class);
        $this->codec->encode($this->envelope(['a' => str_repeat('a', 65537 - $empty)]));
    }

    /** The record and `data` are two of the 64 levels. */
    public function testTheDeepestEnvelope(): void
    {
        $nest = static fn (int $levels): array => (array) json_decode(
            str_repeat('{"a":', $levels) . '1' . str_repeat('}', $levels),
            true
        );
        $payload = $this->codec->encode($this->envelope($nest(62)));

        self::assertSame($payload, $this->codec->encode($this->codec->decode($payload)));
        $this->expectException(InvalidEnvelope::class);
        $this->codec->encode($this->envelope($nest(63)));
    }

    public function testWritesIdsInLowerCaseAndTheTimesOfFourDigitYears(): void
    {
        $envelope = new EventEnvelope(
            strtoupper(self::EVENT_ID),
            str_repeat('a', 128),
            new \DateTimeImmutable('9999-12-31T23:59:59Z'),
            [],
            strtoupper(self::USER_ID)
        );
        $payload = $this->codec->encode($envelope);

        self::assertStringContainsString(self::EVENT_ID, $payload);
        self::assertStringContainsString(self::USER_ID, $payload);
        self::assertStringContainsString('"9999-12-31T23:59:59Z"', $payload);
        self::assertStringContainsString(
            '"1970-01-01T00:00:00Z"',
            $this->codec->encode($this->envelope([], '@0'))
        );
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
        yield 'random id' => $make([], self::PROJECT_ID);
        yield 'type with a space' => $make([], self::EVENT_ID, 'a b');
        yield 'long type' => $make([], self::EVENT_ID, str_repeat('a', 129));
        yield 'before 1970' => $make([], self::EVENT_ID, 'a', new \DateTimeImmutable('@-1'));
        yield 'after 9999' => $make([], self::EVENT_ID, 'a', new \DateTimeImmutable('@253402300800'));
        yield 'user' => [new EventEnvelope(self::EVENT_ID, 'a', $at, [], 'no-uuid')];
        yield 'user without a version' => [new EventEnvelope(self::EVENT_ID, 'a', $at, [], '00000000-0000-0000-0000-000000000000')];
        yield 'project' => [new EventEnvelope(self::EVENT_ID, 'a', $at, [], null, 'no-uuid')];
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

        yield 'user that is no text' => [str_replace('"data":', '"userId":1,"data":', self::fixture())];
        yield 'user that is no id' => [str_replace('"data":', '"userId":"x","data":', self::fixture())];
        yield 'project that is no text' => [str_replace('"data":', '"projectId":1,"data":', self::fixture())];
        yield 'project that is no id' => [str_replace('"data":', '"projectId":"x","data":', self::fixture())];
        yield 'list as data' => [str_replace('{"userId":"' . self::USER_ID . '"}', '["a"]', self::fixture())];
        yield 'time that does not exist' => [str_replace('2026-11-14T10', '2026-13-14T10', self::fixture())];
        foreach (['2026-02-30T10', '2026-02-29T10', '2026-11-14T24'] as $time) {
            yield $time => [str_replace('2026-11-14T10', $time, self::fixture())];
        }

        yield 'too big' => [str_pad(self::fixture(), 65537)];
    }

    /**
     * @return array<string, string>
     */
    private static function examples(string $kind): array
    {
        $files = (array) glob(dirname(__DIR__, 3) . "/resources/fixtures/contract/{$kind}/*.json");

        return array_combine(
            array_map(basename(...), $files),
            array_map(static fn (string $file): string => (string) file_get_contents($file), $files)
        );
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
