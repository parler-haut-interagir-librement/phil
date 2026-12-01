<?php

declare(strict_types=1);

namespace Phil\Outbox\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Outbox\Codecs;
use Phil\Outbox\Exception\InvalidRecord;
use Phil\Outbox\Exception\UnknownEventType;
use Phil\Outbox\Memory\InMemoryOutboxStore;
use Phil\Outbox\RecordState;
use Phil\Outbox\StoreOutbox;
use Phil\Outbox\Tests\Unit\Fixture\CompletionCodec;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

#[CoversClass(StoreOutbox::class)]
final class StoreOutboxTest extends TestCase
{
    use ClockSensitiveTrait;

    public function testARecordIsAddedPendingAndDatedByTheClock(): void
    {
        $store = new InMemoryOutboxStore();
        $outbox = new StoreOutbox($store, new Codecs([new CompletionCodec()]), new MockClock('2026-11-17 10:00:00', 'UTC'));

        $id = $outbox->record('set.completed', ['set' => 's1', 'holder' => 7], 'set:s1', 'completion:s1:7');

        $record = $store->find($id);
        self::assertNotNull($record);
        self::assertSame('set.completed', $record->type);
        self::assertSame(['set' => 's1', 'holder' => 7], $record->payload()->values);
        self::assertSame('set:s1', $record->orderingKey);
        self::assertSame('completion:s1:7', $record->idempotencyKey);
        self::assertSame('2026-11-17 10:00:00', $record->occurredAt->format('Y-m-d H:i:s'));
        self::assertSame(RecordState::Pending, $record->state);
        self::assertSame($id->value, $outbox->record('set.completed', ['set' => 's1', 'holder' => 7], null, 'completion:s1:7')->value);
        self::assertSame(1, $store->count(RecordState::Pending));
        self::assertNotSame($id->value, $outbox->record('set.completed')->value);
    }

    public function testATypeOutOfTheAllowlistIsRefused(): void
    {
        $store = new InMemoryOutboxStore();

        try {
            new StoreOutbox($store, new Codecs([new CompletionCodec()]))->record('set.forgotten', ['set' => 's1']);
            self::fail('A type without a codec is recorded.');
        } catch (UnknownEventType) {
            self::assertSame(0, $store->count(RecordState::Pending));
        }
    }

    public function testAPayloadOutOfBoundsIsRefused(): void
    {
        $this->expectException(InvalidRecord::class);

        new StoreOutbox(new InMemoryOutboxStore(), new Codecs([new CompletionCodec()]))->record('set.completed', ['amount' => 1.5]);
    }

    public function testWithoutAClockARecordIsDatedByTheGlobalClockInUtc(): void
    {
        self::mockTime(new DateTimeImmutable('2026-12-31 18:59:59', new DateTimeZone('America/Toronto')));
        $store = new InMemoryOutboxStore();

        $occurredAt = $store->find(new StoreOutbox($store, new Codecs([new CompletionCodec()]))->record('set.completed'))?->occurredAt;

        self::assertSame('2026-12-31T23:59:59+00:00', $occurredAt?->format(\DATE_ATOM));
    }
}
