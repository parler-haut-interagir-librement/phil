<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Infrastructure\Memory\InMemoryMentionStore;
use Phil\WebmentionBundle\Tests\Fixtures\Web;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryMentionStore::class)]
final class InMemoryMentionStoreTest extends MentionStoreContract
{
    #[Override]
    protected function store(): MentionStore
    {
        return new InMemoryMentionStore();
    }

    public function testTheStoreIsEmptiedByReset(): void
    {
        $store = new InMemoryMentionStore();
        $store->save(Web::mention());

        $store->attempt(Web::ID, Web::at(), Web::at());

        $store->reset();

        self::assertNull($store->find(Web::ID));
        $store->save(Web::mention());
        self::assertSame(1, $store->attempt(Web::ID, Web::at(), Web::at('2026-12-05 09:00:00')));
    }
}
