<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit;

use Override;
use Phil\CuratedLists\Contract\CuratedListsStoreInterface;
use Phil\CuratedLists\InMemoryCuratedListsStore;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryCuratedListsStore::class)]
final class InMemoryCuratedListsStoreTest extends StoreTestCase
{
    #[Override]
    protected function newStore(): CuratedListsStoreInterface
    {
        return new InMemoryCuratedListsStore();
    }

    public function testAListAndAnEntryAreKeptAsTheyWereGiven(): void
    {
        $list = $this->list('L1', 'ada');
        $entry = $this->entry('E1', 'L1', '1');

        self::assertSame($list, $this->store()->find('L1'));
        self::assertSame($entry, $this->store()->findEntry('L1', 'E1'));
    }
}
