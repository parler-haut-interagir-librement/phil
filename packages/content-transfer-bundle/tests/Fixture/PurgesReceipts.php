<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Tests\Fixture;

use DateTimeImmutable;
use Phil\ContentTransferBundle\Application\Contract\ReceiptStoreInterface;
use Phil\ContentTransferBundle\Application\Receipt;

/**
 * What every store of receipts does with those that grew old: the same rule in memory and on each database.
 */
trait PurgesReceipts
{
    abstract protected function store(): ReceiptStoreInterface;

    public function testAPackageNeverImportedIsPurgedOnceOlderThanTheRetention(): void
    {
        $store = $this->store();
        $this->received($store, 'A', '2026-01-01 08:00:00');
        $this->received($store, 'B', '2026-01-02 08:00:00');
        $this->received($store, 'C', '2026-01-03 08:00:00');

        self::assertSame(1, $store->purge(new DateTimeImmutable('2026-01-02 08:00:00 UTC')));
        self::assertSame(['C', 'B'], $this->left($store));
        self::assertSame('{"id": "B"}', $store->package(self::id('B')));
        self::assertSame(0, $store->purge(new DateTimeImmutable('2026-01-02 08:00:00 UTC')));
    }

    public function testAnImportStartsTheRetentionAgain(): void
    {
        $store = $this->store();
        $this->imported($store, 'A', received: '2026-01-01 08:00:00', at: '2026-04-01 08:00:00');

        self::assertSame(0, $store->purge(new DateTimeImmutable('2026-03-31 08:00:00 UTC')));
        self::assertSame('{"id": "A"}', $store->package(self::id('A')));
    }

    public function testTheLastExportImportedFromEachSiteStaysWithoutItsPackage(): void
    {
        $store = $this->store();
        $this->imported($store, 'A', exported: '2026-01-05 08:00:00');
        $this->imported($store, 'B', exported: '2026-01-09 08:00:00');
        $this->imported($store, 'C', exported: '2026-01-09 08:00:00');
        $this->imported($store, 'D', exported: '2026-01-07 08:00:00');
        $this->imported($store, 'E', exported: '2026-01-01 08:00:00', origin: 'site-b.example');
        $this->received($store, 'F', '2026-01-10 08:00:00', '2026-01-10 08:00:00');

        self::assertSame(4, $store->purge(new DateTimeImmutable('2026-05-01 08:00:00 UTC')));
        self::assertSame(['E', 'C'], $this->left($store));
        self::assertNull($store->package(self::id('C')));
        self::assertNull($store->package(self::id('E')));
        self::assertSame('2026-01-09 08:00:00', $store->lastExportImported('site-a.example')?->format('Y-m-d H:i:s'));
    }

    public function testTheLastExportImportedIsThatOfTheSite(): void
    {
        $store = $this->store();
        self::assertNull($store->lastExportImported('site-a.example'));

        $this->received($store, 'A', '2026-01-10 08:00:00', '2026-01-10 08:00:00');
        self::assertNull($store->lastExportImported('site-a.example'));

        $this->imported($store, 'B', exported: '2026-01-05 08:00:00');
        $this->imported($store, 'C', exported: '2026-01-02 08:00:00');
        $this->imported($store, 'D', exported: '2026-01-08 08:00:00', origin: 'site-b.example');

        self::assertEquals(new DateTimeImmutable('2026-01-05 08:00:00 UTC'), $store->lastExportImported('site-a.example'));
    }

    public function testEveryOldReceiptIsPurgedHoweverMany(): void
    {
        $store = $this->store();

        for ($number = 0; $number < 501; ++$number) {
            $this->received($store, \sprintf('%03d', $number), '2026-01-01 08:00:00');
        }

        $this->received($store, 'Z', '2026-05-01 08:00:00');

        self::assertSame(501, $store->purge(new DateTimeImmutable('2026-05-01 08:00:00 UTC')));
        self::assertSame(['Z'], $this->left($store));
    }

    private static function id(string $end): string
    {
        return str_pad($end, 26, '0', \STR_PAD_LEFT);
    }

    /**
     * @return list<string>
     */
    private function left(ReceiptStoreInterface $store): array
    {
        return array_map(static fn (Receipt $receipt): string => ltrim($receipt->id, '0'), $store->recent(1000));
    }

    private function received(ReceiptStoreInterface $store, string $end, string $received, string $exported = '2025-12-01 08:00:00', string $origin = 'site-a.example'): Receipt
    {
        $receipt = new Receipt(self::id($end), $origin, null, str_repeat('0', 64), new DateTimeImmutable($exported.' UTC'), new DateTimeImmutable($received.' UTC'), 1, false);
        $store->add($receipt, \sprintf('{"id": "%s"}', $end));

        return $receipt;
    }

    private function imported(ReceiptStoreInterface $store, string $end, string $received = '2026-01-10 08:00:00', string $at = '2026-01-10 09:00:00', string $exported = '2025-12-01 08:00:00', string $origin = 'site-a.example'): void
    {
        $receipt = $this->received($store, $end, $received, $exported, $origin);
        $store->markImported(new Receipt($receipt->id, $origin, null, $receipt->sha256, $receipt->exportedAt, $receipt->receivedAt, 1, false, new DateTimeImmutable($at.' UTC'), ['create' => 1]), false);
    }
}
