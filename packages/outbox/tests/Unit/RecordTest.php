<?php

declare(strict_types=1);

namespace Phil\Outbox\Tests\Unit;

use DateTimeImmutable;
use LogicException;
use Phil\Outbox\Exception\InvalidRecord;
use Phil\Outbox\Exception\UnknownEventType;
use Phil\Outbox\OutboxRecord;
use Phil\Outbox\Payload;
use Phil\Outbox\RecordId;
use Phil\Outbox\RecordState;
use Phil\Outbox\Tests\Unit\Fixture\Exception\OutboxShaped;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(OutboxRecord::class)]
#[CoversClass(RecordId::class)]
#[CoversClass(RecordState::class)]
#[CoversClass(InvalidRecord::class)]
final class RecordTest extends TestCase
{
    public function testAnIdentifierIsAUuidVersion7(): void
    {
        $id = RecordId::generate();

        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $id->value);
        self::assertSame(RecordId::MAX_LENGTH, \strlen($id->value));
        self::assertSame($id->value, (string) $id);
        self::assertNotSame($id->value, RecordId::generate()->value);
        self::assertTrue($id->equals(RecordId::fromString($id->value)));
        self::assertFalse($id->equals(RecordId::generate()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedIdentifiers(): iterable
    {
        yield 'too short' => [str_repeat('a', 31)];
        yield 'too long' => [str_repeat('a', 33)];
        yield 'uppercase' => [str_repeat('A', 32)];
        yield 'a newline' => [str_repeat('a', 32)."\n"];
        yield 'an uppercase UUID' => ['01890A5D-AC96-774B-BCCE-B302099A8057'];
        yield 'a UUID and a newline' => ["01890a5d-ac96-774b-bcce-b302099a8057\n"];
        yield 'a space and a UUID' => [' 01890a5d-ac96-774b-bcce-b302099a8057'];
    }

    public function testAnIdentifierOfBefore040IsStillRead(): void
    {
        self::assertSame('0123456789abcdef0123456789abcdef', RecordId::fromString('0123456789abcdef0123456789abcdef')->value);
        self::assertSame('01890a5d-ac96-774b-bcce-b302099a8057', RecordId::fromString('01890a5d-ac96-774b-bcce-b302099a8057')->value);
    }

    #[DataProvider('refusedIdentifiers')]
    public function testAnIdentifierOfAnotherShapeIsRefused(string $value): void
    {
        $this->expectException(InvalidRecord::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('"%s" is not a record identifier: a lowercase UUID, or 32 lowercase hexadecimal digits.', $value));

        RecordId::fromString($value);
    }

    public function testALongIdentifierIsCutInTheMessage(): void
    {
        $this->expectExceptionMessageIsOrContains('"'.str_repeat('z', 39).'…" is not a record identifier');

        RecordId::fromString(str_repeat('z', 50));
    }

    public function testAPendingRecordIsAvailableWhenItOccurs(): void
    {
        $id = RecordId::generate();
        $at = new DateTimeImmutable('2026-11-17 10:00:00 UTC');
        $record = OutboxRecord::pending($id, 'sets.set_completed-v2', Payload::of(['set' => 's']), 'set:42/holder~7', '!', $at);

        self::assertSame($id, $record->id);
        self::assertSame('sets.set_completed-v2', $record->type);
        self::assertSame('{"set":"s"}', $record->payloadJson);
        self::assertSame(['set' => 's'], $record->payload()->values);
        self::assertSame('set:42/holder~7', $record->orderingKey);
        self::assertSame('!', $record->idempotencyKey);
        self::assertSame($at, $record->occurredAt);
        self::assertSame($at, $record->availableAt);
        self::assertSame(RecordState::Pending, $record->state);
        self::assertSame(0, $record->attempts);
        self::assertNull($record->lastError);
        self::assertNull($record->settledAt);
    }

    public function testTheLongestTypeAndKeysAreAccepted(): void
    {
        $type = str_repeat('a', 120);
        $key = str_repeat('~', 190);
        $record = OutboxRecord::pending(RecordId::generate(), $type, Payload::of([]), $key, $key, new DateTimeImmutable());

        self::assertSame($type, $record->type);
        self::assertSame($key, $record->orderingKey);
    }

    /**
     * @return iterable<string, array{string, ?string, ?string, string}>
     */
    public static function refusedRecords(): iterable
    {
        $type = '" is not an event type: 1 to 120 lowercase letters and digits, in words joined by ".", "_" or "-".';

        yield 'an empty type' => ['', null, null, '"'.$type];
        yield 'an uppercase type' => ['Sets.done', null, null, '"Sets.done'.$type];
        yield 'a doubled separator' => ['sets..done', null, null, '"sets..done'.$type];
        yield 'a trailing separator' => ['sets.', null, null, '"sets.'.$type];
        yield 'a leading separator' => ['.sets', null, null, '".sets'.$type];
        yield 'a space' => ['sets done', null, null, '"sets done'.$type];
        yield 'a newline after the type' => ["sets\n", null, null, "\"sets\n".$type];
        yield 'a long type' => [str_repeat('a', 121), null, null, '"'.str_repeat('a', 121).$type];
        yield 'a very long type' => [str_repeat('a', 140), null, null, '"'.str_repeat('a', 129).'…'.$type];
        yield 'an empty ordering key' => ['a', '', null, '"" is not an ordering key: 1 to 190 visible ASCII characters.'];
        yield 'a space in the ordering key' => ['a', 'set 1', null, '"set 1" is not an ordering key: 1 to 190 visible ASCII characters.'];
        yield 'a newline after the ordering key' => ['a', "k\n", null, "\"k\n\" is not an ordering key: 1 to 190 visible ASCII characters."];
        yield 'an accent in the idempotency key' => ['a', 'k', 'é', '"é" is not an idempotency key: 1 to 190 visible ASCII characters.'];
        yield 'a long idempotency key' => ['a', null, str_repeat('k', 191), '"'.str_repeat('k', 191).'" is not an idempotency key: 1 to 190 visible ASCII characters.'];
        yield 'a very long idempotency key' => ['a', null, str_repeat('k', 210), '"'.str_repeat('k', 199).'…" is not an idempotency key: 1 to 190 visible ASCII characters.'];
    }

    #[DataProvider('refusedRecords')]
    public function testATypeOrAKeyOutOfBoundsIsRefused(string $type, ?string $orderingKey, ?string $idempotencyKey, string $message): void
    {
        $this->expectException(InvalidRecord::class);
        $this->expectExceptionMessageIsOrContains($message);

        OutboxRecord::pending(RecordId::generate(), $type, Payload::of([]), $orderingKey, $idempotencyKey, new DateTimeImmutable());
    }

    /**
     * A mail server refusing an address, a database quoting a duplicate value: the message of an exception of the
     * application can quote personal data, and an error is kept until its record is purged.
     */
    public function testAnErrorKeepsTheClassAndTheCodeOfAnExceptionOfTheApplication(): void
    {
        self::assertSame('RuntimeException (code 550)', OutboxRecord::error(new RuntimeException('550 5.1.1 <jane.doe@example.org>: Recipient address rejected', 550)));
        self::assertSame('LogicException (code 0)', OutboxRecord::error(new LogicException('jane.doe@example.org')));
    }

    public function testAnErrorKeepsACodeThatIsAString(): void
    {
        $exception = new class("Duplicate entry 'jane.doe@example.org'") extends RuntimeException {
            public function __construct(string $message)
            {
                parent::__construct($message);
                $this->code = '23000';
            }
        };

        self::assertSame($exception::class.' (code 23000)', OutboxRecord::error($exception));
    }

    public function testAnErrorKeepsTheMessageOfAnExceptionOfThePackage(): void
    {
        self::assertSame('Phil\Outbox\Exception\UnknownEventType (code 0): No codec rebuilds the event type "sets.gone": register one before recording it.', OutboxRecord::error(UnknownEventType::named('sets.gone')));
        self::assertSame('Phil\Outbox\Exception\InvalidRecord (code 0): The payload has no string "set".', OutboxRecord::error(InvalidRecord::because('The payload has no string "set".', new RuntimeException('jane.doe@example.org'))));
    }

    public function testAnErrorOfTheApplicationNamedLikeThePackageKeepsNoMessage(): void
    {
        self::assertSame(OutboxShaped::class.' (code 0)', OutboxRecord::error(new OutboxShaped('jane.doe@example.org')));
    }

    public function testAnErrorIsCutOnACharacterBoundary(): void
    {
        $error = OutboxRecord::error(InvalidRecord::because('a'.str_repeat('é', 300)));
        $prefix = 'Phil\Outbox\Exception\InvalidRecord (code 0): ';

        self::assertSame(499, \strlen($error));
        self::assertSame($prefix.'a'.str_repeat('é', intdiv(499 - \strlen($prefix) - 1, 2)), $error);
    }

    public function testAnErrorOfInvalidUtf8IsMadeValid(): void
    {
        self::assertSame('Phil\Outbox\Exception\InvalidRecord (code 0): a?b', OutboxRecord::error(InvalidRecord::because("a\xC3b")));
    }

    public function testAnErrorOfExactly500BytesIsKept(): void
    {
        $prefix = 'Phil\Outbox\Exception\InvalidRecord (code 0): ';
        $message = str_repeat('a', 500 - \strlen($prefix));

        self::assertSame($prefix.$message, OutboxRecord::error(InvalidRecord::because($message)));
    }

    public function testAKeptPayloadThatIsNotOneIsRefusedWhenRead(): void
    {
        $record = new OutboxRecord(RecordId::generate(), 'a', '{"a":[1]}', null, null, new DateTimeImmutable(), new DateTimeImmutable());

        $this->expectException(InvalidRecord::class);

        $record->payload();
    }

    public function testTheStatesAreNamedAsTheStoresKeepThem(): void
    {
        self::assertSame(['pending', 'delivered', 'skipped', 'dead'], array_map(static fn (RecordState $state): string => $state->value, RecordState::cases()));
    }

    public function testOnlyTheDeliveredAndSkippedRecordsAreSettledForGood(): void
    {
        self::assertSame(['delivered', 'skipped'], array_values(array_map(static fn (RecordState $state): string => $state->value, array_filter(RecordState::cases(), static fn (RecordState $state): bool => $state->isSettled()))));
    }
}
