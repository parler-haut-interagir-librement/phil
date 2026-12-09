<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\TimelineBundle\Domain\Contract\EntryStoreInterface;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\ValueObject\Entry;
use Phil\TimelineBundle\Infrastructure\Memory\InMemoryEntryStore;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryEntryStore::class)]
final class InMemoryEntryStoreTest extends EntryStoreContract
{
    public function testResetForgetsEveryTimeline(): void
    {
        $store = new InMemoryEntryStore();
        $store->save('career', new Entry('e1', 'E', FuzzyDate::parse('2001')));
        $store->reset();

        self::assertNull($store->find('career', 'e1'));
    }

    #[Override]
    protected function store(): EntryStoreInterface
    {
        return new InMemoryEntryStore();
    }
}
