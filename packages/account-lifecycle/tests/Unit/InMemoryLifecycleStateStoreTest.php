<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle\Tests\Unit;

use DateTimeImmutable;
use Phil\AccountLifecycle\Exception\StaleLifecycleState;
use Phil\AccountLifecycle\InMemoryLifecycleStateStore;
use Phil\AccountLifecycle\LifecycleState;
use Phil\AccountLifecycle\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InMemoryLifecycleStateStore::class)]
#[CoversClass(StaleLifecycleState::class)]
final class InMemoryLifecycleStateStoreTest extends TestCase
{
    public function testAStateIsSavedAtTheNextRevision(): void
    {
        $store = new InMemoryLifecycleStateStore();

        $saved = $store->save($this->state('a'));
        self::assertSame(1, $saved->revision);
        self::assertSame($saved, $store->find('a'));
        self::assertNull($store->find('b'));

        self::assertSame(2, $store->save($saved)->revision);
    }

    public function testANewStateIsRefusedOverAStoredOne(): void
    {
        $store = new InMemoryLifecycleStateStore();
        $store->save($this->state('a'));

        $this->expectException(StaleLifecycleState::class);
        $this->expectExceptionMessageIsOrContains('The lifecycle state of account "a" was read at revision 0 but the store holds revision 1.');
        $store->save($this->state('a'));
    }

    public function testAStateReadBeforeAnotherSaveIsRefused(): void
    {
        $store = new InMemoryLifecycleStateStore();
        $read = $store->save($this->state('a'));
        $store->save($read);

        $this->expectException(StaleLifecycleState::class);
        $this->expectExceptionMessageIsOrContains('read at revision 1 but the store holds revision 2');
        $store->save($read);
    }

    public function testAStateWithARevisionIsRefusedWhenNoneIsStored(): void
    {
        $this->expectException(StaleLifecycleState::class);
        $this->expectExceptionMessageIsOrContains('read at revision 1 but the store holds none');
        new InMemoryLifecycleStateStore()->save($this->state('a')->atRevision(1));
    }

    public function testAStateIsRemovedAtItsRevision(): void
    {
        $store = new InMemoryLifecycleStateStore();
        $saved = $store->save($this->state('a'));

        $store->remove($saved);
        self::assertNull($store->find('a'));

        $this->expectException(StaleLifecycleState::class);
        $this->expectExceptionMessageIsOrContains('read at revision 1 but the store holds none');
        $store->remove($saved);
    }

    public function testAStaleStateIsNotRemoved(): void
    {
        $store = new InMemoryLifecycleStateStore();
        $read = $store->save($this->state('a'));
        $store->save($read);

        try {
            $store->remove($read);
            self::fail('A stale state was removed.');
        } catch (StaleLifecycleState) {
            self::assertSame(2, $store->find('a')?->revision);
        }
    }

    public function testTheDueStatesComeByIdentifierAfterTheCursor(): void
    {
        $store = new InMemoryLifecycleStateStore();

        foreach (['c', '10', 'a', '9', 'b'] as $id) {
            $store->save($this->state($id));
        }

        $store->save($this->state('later', '2026-02-02'));
        $now = new DateTimeImmutable('2026-02-01');

        self::assertSame(['10', '9', 'a', 'b', 'c'], $this->ids($store->due($now, null, 10)));
        self::assertSame(['10', '9'], $this->ids($store->due($now, null, 2)));
        self::assertSame(['a', 'b'], $this->ids($store->due($now, '9', 2)));
        self::assertSame([], $this->ids($store->due($now, 'c', 2)));
        self::assertSame(['10', '9', 'a', 'b', 'c', 'later'], $this->ids($store->due(new DateTimeImmutable('2026-02-02'), null, 10)));
    }

    private function state(string $id, string $next = '2026-02-01'): LifecycleState
    {
        return new LifecycleState($id, Stage::Warned, new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-03-02'), new DateTimeImmutable($next));
    }

    /**
     * @param list<LifecycleState> $states
     *
     * @return list<string>
     */
    private function ids(array $states): array
    {
        return array_map(static fn (LifecycleState $state): string => $state->accountId, $states);
    }
}
