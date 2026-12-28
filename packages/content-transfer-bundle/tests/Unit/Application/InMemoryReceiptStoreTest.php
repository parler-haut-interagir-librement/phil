<?php

declare(strict_types=1);

namespace Phil\ContentTransferBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\ContentTransferBundle\Application\Contract\ReceiptStoreInterface;
use Phil\ContentTransferBundle\Application\InMemoryReceiptStore;
use Phil\ContentTransferBundle\Application\Receipt;
use Phil\ContentTransferBundle\Tests\Fixture\PurgesReceipts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryReceiptStore::class)]
final class InMemoryReceiptStoreTest extends TestCase
{
    use PurgesReceipts;

    public function testTheMostRecentComeFirstWithinTheLimit(): void
    {
        $store = new InMemoryReceiptStore();
        $store->add($this->receipt('01JD5Z0000000000000000000B'), '{}');
        $store->add($this->receipt('01JD5Z0000000000000000000C'), '{}');
        $store->add($this->receipt('01JD5Z0000000000000000000A'), '{}');

        self::assertSame(['01JD5Z0000000000000000000C', '01JD5Z0000000000000000000B'], array_map(static fn (Receipt $receipt): string => $receipt->id, $store->recent(2)));
        self::assertCount(3, $store->recent(10));
    }

    public function testAnImportIsRecordedAndItsPackageReleasedOnlyWhenAsked(): void
    {
        $store = new InMemoryReceiptStore();
        $store->add($this->receipt('01JD5Z0000000000000000000A'), 'a');
        $store->add($this->receipt('01JD5Z0000000000000000000B'), 'b');

        $imported = new Receipt('01JD5Z0000000000000000000A', 'site-a.example', null, str_repeat('0', 64), new DateTimeImmutable('@0'), new DateTimeImmutable('@0'), 1, false, new DateTimeImmutable('@60'), ['create' => 1]);

        $store->markImported($imported, false);
        self::assertSame($imported, $store->find('01JD5Z0000000000000000000A'));
        self::assertSame('a', $store->package('01JD5Z0000000000000000000A'));

        $store->markImported($imported, true);
        self::assertNull($store->package('01JD5Z0000000000000000000A'));
        self::assertSame('b', $store->package('01JD5Z0000000000000000000B'));
    }

    public function testAnImportOfAReceiptNeverAddedIsIgnored(): void
    {
        $store = new InMemoryReceiptStore();
        $store->markImported($this->receipt('01JD5Z0000000000000000000A'), true);

        self::assertNull($store->find('01JD5Z0000000000000000000A'));
        self::assertSame([], $store->recent(1));
    }

    #[Override]
    protected function store(): ReceiptStoreInterface
    {
        return new InMemoryReceiptStore();
    }

    private function receipt(string $id): Receipt
    {
        return new Receipt($id, 'site-a.example', 'site-a', str_repeat('0', 64), new DateTimeImmutable('@0'), new DateTimeImmutable('@0'), 1, false);
    }
}
