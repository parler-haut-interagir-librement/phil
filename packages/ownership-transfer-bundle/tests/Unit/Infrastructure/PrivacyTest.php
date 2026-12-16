<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Unit\Infrastructure;

use Phil\OwnershipTransfer\InMemoryOwnerRegistry;
use Phil\OwnershipTransfer\InMemoryOwnershipTransferStore;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransfer\ResourceRef;
use Phil\OwnershipTransfer\Status;
use Phil\OwnershipTransfer\Transfer;
use Phil\OwnershipTransferBundle\Infrastructure\Privacy\OwnershipTransferPrivacy;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(OwnershipTransferPrivacy::class)]
final class PrivacyTest extends TestCase
{
    public function testTheModule(): void
    {
        self::assertSame('ownership_transfer', $this->privacy()[0]->module()->value);
    }

    public function testTheExportGivesEveryTransferOfTheMember(): void
    {
        [$privacy, $transfers] = $this->privacy();

        $export = $privacy->export(DataSubject::fromString('member-1'));

        self::assertSame(['transfers'], array_keys($export));
        self::assertIsArray($export['transfers']);
        self::assertSame($transfers->exportOf('member-1'), $export['transfers']);
        self::assertCount(2, $export['transfers']);
        self::assertSame([], $privacy->export(DataSubject::fromString('member-9')));
    }

    public function testASubjectNoMemberCanBeIsLeftAlone(): void
    {
        [$privacy] = $this->privacy();

        self::assertSame([], $privacy->export(DataSubject::fromString('ada@example.com')));
        self::assertEquals(['phil_ownership_transfers' => ErasureEffect::Anonymised], $privacy->erase(DataSubject::fromString('ada@example.com'))->effects);
    }

    public function testTheErasureCancelsTheOffersAndTakesTheNameOff(): void
    {
        [$privacy, $transfers] = $this->privacy();

        $report = $privacy->erase(DataSubject::fromString('member-1'));

        self::assertSame('ownership_transfer', $report->module->value);
        self::assertEquals(['phil_ownership_transfers' => ErasureEffect::Anonymised], $report->effects);
        self::assertSame([], $privacy->export(DataSubject::fromString('member-1')));
        self::assertSame([], $transfers->offersTo('member-2'));
        $history = $transfers->historyOf(new ResourceRef('page', 'p1'));
        self::assertSame([Status::Cancelled], array_map(static fn (Transfer $transfer): Status => $transfer->status, $history));
        self::assertNull($history[0]->from);
        self::assertSame('member-2', $history[0]->to);
        self::assertEquals($report, $privacy->erase(DataSubject::fromString('member-1')));
    }

    /**
     * @return array{OwnershipTransferPrivacy, OwnershipTransfers}
     */
    private function privacy(): array
    {
        $owners = new InMemoryOwnerRegistry();
        $transfers = new OwnershipTransfers(new InMemoryOwnershipTransferStore(), $owners, new MockClock('2026-06-01 10:00:00 UTC'));
        $owners->own(new ResourceRef('page', 'p1'), 'member-1');
        $owners->own(new ResourceRef('page', 'p2'), 'member-3');

        $transfers->offer(new ResourceRef('page', 'p1'), 'member-1', 'member-2');
        $transfers->offer(new ResourceRef('page', 'p2'), 'member-3', 'member-1');

        return [new OwnershipTransferPrivacy($transfers), $transfers];
    }
}
