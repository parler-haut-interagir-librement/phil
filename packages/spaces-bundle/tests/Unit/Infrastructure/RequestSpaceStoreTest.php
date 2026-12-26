<?php

declare(strict_types=1);

namespace Phil\SpacesBundle\Tests\Unit\Infrastructure;

use Phil\Spaces\Exception\ConcurrentModification;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\SpaceState;
use Phil\SpacesBundle\Infrastructure\RequestSpaceStore;
use Phil\SpacesBundle\Tests\Unit\Fixture\WatchedStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RequestSpaceStore::class)]
final class RequestSpaceStoreTest extends TestCase
{
    private WatchedStore $store;

    private RequestSpaceStore $memory;

    private SpaceRef $space;

    protected function setUp(): void
    {
        $this->memory = new RequestSpaceStore($this->store = new WatchedStore());
        $this->space = new SpaceRef('group', '1');
    }

    public function testASpaceIsReadOnceEvenWhenItHasNoRow(): void
    {
        self::assertNull($this->memory->find($this->space));
        self::assertNull($this->memory->find(new SpaceRef('group', '1')));
        self::assertSame(1, $this->store->reads);
        $this->memory->save(new SpaceState($this->space, 1), 0);
        self::assertSame([1, 1], [$this->memory->find($this->space)?->version, $this->memory->find($this->space)?->version]);
        self::assertSame(2, $this->store->reads);
    }

    public function testARefusedChangeIsForgottenToo(): void
    {
        $this->memory->find($this->space);
        $this->store->save(new SpaceState($this->space, 1), 0);

        try {
            $this->memory->save(new SpaceState($this->space, 1), 0);
            self::fail('The change was not refused.');
        } catch (ConcurrentModification) {
        }

        self::assertSame(1, $this->memory->find($this->space)?->version);
    }

    public function testARemovedSpaceAndTheEndOfTheRequest(): void
    {
        $this->memory->save(new SpaceState($this->space, 1), 0);
        $this->memory->find($this->space);
        $this->memory->remove($this->space);
        self::assertNull($this->memory->find($this->space));
        $this->store->save(new SpaceState($this->space, 1), 0);
        self::assertNull($this->memory->find($this->space));
        $this->memory->reset();
        self::assertSame(1, $this->memory->find($this->space)?->version);
    }

    public function testAHundredSpacesAtMost(): void
    {
        foreach (range(1, 100) as $id) {
            $this->memory->find(new SpaceRef('group', (string) $id));
        }

        $this->memory->find($this->space);
        self::assertSame(100, $this->store->reads);
        $this->memory->find(new SpaceRef('group', '101'));
        $this->memory->find($this->space);
        $this->memory->find(new SpaceRef('group', '101'));
        self::assertSame(102, $this->store->reads);
    }
}
