<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Tests\Unit\Application;

use DateInterval;
use DateTimeImmutable;
use Override;
use Phil\ContentTransfer\Action;
use Phil\ContentTransfer\Exception\InvalidPackage;
use Phil\ContentTransfer\InMemoryIdentityMap;
use Phil\ContentTransfer\ItemRef;
use Phil\ContentTransfer\Rules;
use Phil\ContentTransfer\Strategy;
use Phil\ContentTransferBundle\Application\ContentTransfers;
use Phil\ContentTransferBundle\Application\Exception\ContentTransferBundleExceptionInterface;
use Phil\ContentTransferBundle\Application\Exception\ForeignPackage;
use Phil\ContentTransferBundle\Application\Exception\ReceiptNotFound;
use Phil\ContentTransferBundle\Application\InMemoryReceiptStore;
use Phil\ContentTransferBundle\Application\Receipt;
use Phil\ContentTransferBundle\Tests\Fixture\MemorySite;
use Phil\ContentTransferBundle\Tests\Fixture\Packages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Ulid;

#[CoversClass(ContentTransfers::class)]
#[CoversClass(Receipt::class)]
#[CoversClass(ForeignPackage::class)]
#[CoversClass(ReceiptNotFound::class)]
final class ContentTransfersTest extends TestCase
{
    private InMemoryReceiptStore $receipts;

    private MemorySite $target;

    private InMemoryIdentityMap $identities;

    private MockClock $clock;

    #[Override]
    protected function setUp(): void
    {
        $this->receipts = new InMemoryReceiptStore();
        $this->target = new MemorySite();
        $this->identities = new InMemoryIdentityMap();
        $this->clock = new MockClock('2026-06-02 08:00:00 UTC');
    }

    public function testAPackageReceivedIsKeptWithWhatItHolds(): void
    {
        $json = Packages::json();
        $receipt = $this->transfers()->receive($json, 'site-a', 'site-a.example');

        self::assertTrue(Ulid::isValid($receipt->id, Ulid::FORMAT_BASE_32));
        self::assertSame('2026-06-02 08:00:00', Ulid::fromString($receipt->id)->getDateTime()->format('Y-m-d H:i:s'));
        self::assertSame('site-a.example', $receipt->origin);
        self::assertSame('site-a', $receipt->source);
        self::assertSame(hash('sha256', $json), $receipt->sha256);
        self::assertEquals(new DateTimeImmutable(Packages::EXPORTED_AT), $receipt->exportedAt);
        self::assertEquals($this->clock->now(), $receipt->receivedAt);
        self::assertSame(3, $receipt->items);
        self::assertFalse($receipt->isImported());
        self::assertFalse($receipt->allowLocalhost);
        self::assertSame([], $receipt->counts);
        self::assertSame(0, $receipt->remainingLinks);
        self::assertEquals($receipt, $this->receipts->find($receipt->id));
        self::assertSame($json, $this->receipts->package($receipt->id));
    }

    public function testAPackageFromAnySiteIsReceivedWhenNoneIsExpected(): void
    {
        $receipt = $this->transfers()->receive(Packages::json('site-c.example'));

        self::assertSame('site-c.example', $receipt->origin);
        self::assertNull($receipt->source);
    }

    public function testAPackageFromAnotherSiteThanTheOneExpectedIsRefusedAndNotKept(): void
    {
        try {
            $this->transfers()->receive(Packages::json('site-c.example'), 'site-a', 'site-a.example');
            self::fail('A package of another site was received.');
        } catch (ForeignPackage $foreignPackage) {
            self::assertInstanceOf(ContentTransferBundleExceptionInterface::class, $foreignPackage);
            self::assertSame('The package comes from "site-c.example", not from "site-a.example".', $foreignPackage->getMessage());
        }

        self::assertSame([], $this->receipts->recent(10));
    }

    public function testADocumentThatIsNotAPackageIsRefused(): void
    {
        $this->expectException(InvalidPackage::class);

        $this->transfers()->receive('{"format": "other"}');
    }

    public function testAPackageOnLocalhostIsReadOnlyWhenAllowedAndStaysAllowedForItsImport(): void
    {
        $json = Packages::json('localhost');

        try {
            $this->transfers()->receive($json);
            self::fail('A package on localhost was received without leave.');
        } catch (InvalidPackage) {
        }

        $receipt = $this->transfers()->receive($json, allowLocalhost: true);

        self::assertTrue($receipt->allowLocalhost);
        self::assertSame(3, $this->transfers()->preview($receipt->id)->count(Action::Create));
    }

    public function testThePreviewWritesNothing(): void
    {
        $receipt = $this->transfers()->receive(Packages::json());
        $plan = $this->transfers()->preview($receipt->id);

        self::assertSame(3, $plan->count(Action::Create));
        self::assertCount(1, $plan->remainingLinks);
        self::assertSame([], $this->target->records);
        self::assertFalse($this->receipts->find($receipt->id)?->isImported());
    }

    public function testTheImportWritesRemembersAndReleasesThePackage(): void
    {
        $receipt = $this->transfers()->receive(Packages::json());
        $this->clock->modify('+1 hour');

        $report = $this->transfers()->import($receipt->id);

        self::assertSame(3, $report->count(Action::Create));
        self::assertSame('r1', $this->identities->targetOf('site-a.example', new ItemRef('author', 'ada')));
        self::assertSame('Welcome', $this->target->records['page'][(string) $report->targetOf(new ItemRef('page', '42'))]['title'] ?? null);

        $imported = $this->receipts->find($receipt->id);
        self::assertNotNull($imported);
        self::assertEquals($this->clock->now(), $imported->importedAt);
        self::assertSame(['create' => 3], $imported->counts);
        self::assertSame(1, $imported->remainingLinks);
        self::assertSame($receipt->sha256, $imported->sha256);
        self::assertNull($this->receipts->package($receipt->id));

        $this->expectExceptionObject(ReceiptNotFound::packageReleased($receipt->id));
        $this->transfers()->import($receipt->id);
    }

    public function testAKeptPackageIsImportedAgainAsUpdates(): void
    {
        $transfers = $this->transfers(release: false);
        $receipt = $transfers->receive(Packages::json());
        $transfers->import($receipt->id);

        self::assertNotNull($this->receipts->package($receipt->id));
        self::assertSame(3, $transfers->import($receipt->id)->count(Action::Update));
        self::assertSame(['update' => 3], $this->receipts->find($receipt->id)?->counts);
    }

    public function testTheRulesOfTheConfigurationApplyUnlessOthersAreGiven(): void
    {
        $this->target->has('author', 'existing', 'ada');
        $transfers = $this->transfers(Rules::defaults()->withKind('author', Strategy::Attach));
        $receipt = $transfers->receive(Packages::json());

        self::assertSame(Action::Link, $transfers->preview($receipt->id)->step(new ItemRef('author', 'ada'))?->action);
        self::assertSame(Action::Skip, $transfers->preview($receipt->id, Rules::defaults()->withKind('author', Strategy::Skip))->step(new ItemRef('author', 'ada'))?->action);
        self::assertSame(Action::Skip, $transfers->import($receipt->id, Rules::defaults()->withKind('author', Strategy::Skip))->steps[2]->action ?? null);
    }

    public function testAnExportLaterThanThePackageAlreadyImportedFromItsSiteIsTold(): void
    {
        $transfers = $this->transfers();
        $old = $transfers->receive(Packages::json(exportedAt: '2026-05-05 10:00:00 UTC'));
        $recent = $transfers->receive(Packages::json(exportedAt: '2026-05-10 10:00:00 UTC'));
        $other = $transfers->receive(Packages::json('site-b.example', '2026-05-01 10:00:00 UTC'));

        self::assertNull($transfers->newerExport($old->id), 'received, not imported');

        $transfers->import($recent->id);

        self::assertEquals(new DateTimeImmutable('2026-05-10 10:00:00 UTC'), $transfers->newerExport($old->id));
        self::assertNull($transfers->newerExport($recent->id));
        self::assertNull($transfers->newerExport($other->id));
        $this->expectException(ReceiptNotFound::class);
        $transfers->newerExport('unknown');
    }

    public function testThePurgeCountsTheRetentionFromNow(): void
    {
        $transfers = $this->transfers();
        $transfers->receive(Packages::json());

        $this->clock->modify('+90 days');
        self::assertSame(0, $transfers->purge(new DateInterval('P90D')));
        $this->clock->modify('+1 second');
        self::assertSame(1, $transfers->purge(new DateInterval('P90D')));
    }

    public function testAnUnknownReceiptIsNotFound(): void
    {
        $this->expectExceptionObject(ReceiptNotFound::id('01JD5Z0000000000000000000A'));

        $this->transfers()->preview('01JD5Z0000000000000000000A');
    }

    public function testTheMessages(): void
    {
        self::assertSame('No package was received under "x".', ReceiptNotFound::id('x')->getMessage());
        self::assertSame('The package received under "x" was let go after its import: receive it again.', ReceiptNotFound::packageReleased('x')->getMessage());
    }

    private function transfers(?Rules $rules = null, bool $release = true): ContentTransfers
    {
        return new ContentTransfers($this->receipts, $this->target, $this->identities, $this->clock, $rules ?? Rules::defaults(), $release);
    }
}
