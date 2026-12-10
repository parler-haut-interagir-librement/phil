<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Domain\Contract\FigureStoreInterface;
use Phil\SearchConsoleBundle\Infrastructure\Memory\InMemoryFigureStore;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryFigureStore::class)]
final class InMemoryFigureStoreTest extends FigureStoreContract
{
    private InMemoryFigureStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryFigureStore();
    }

    #[Override]
    protected function store(): FigureStoreInterface
    {
        return $this->store;
    }

    public function testResetForgetsEverything(): void
    {
        $this->store->replaceDay('site', SearchType::Web, $this->day('2026-12-04', 1), []);
        $this->store->reset();

        self::assertNull($this->store->lastFinalDay('site', SearchType::Web));
    }
}
