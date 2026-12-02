<?php

declare(strict_types=1);

namespace Phil\Spaces\Tests\Unit;

use Phil\Spaces\Exception\ConcurrentModification;
use Phil\Spaces\InMemorySpaceStore;
use Phil\Spaces\ModuleState;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\SpaceState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SpaceState::class)]
#[CoversClass(ModuleState::class)]
#[CoversClass(InMemorySpaceStore::class)]
#[CoversClass(ConcurrentModification::class)]
final class SpaceStateTest extends TestCase
{
    public function testAnEmptyStateChoseNothing(): void
    {
        $space = new SpaceRef('group', '42');
        $state = SpaceState::empty($space);

        self::assertSame($space, $state->space);
        self::assertSame(0, $state->version);
        self::assertSame([], $state->modules);
        self::assertSame([], $state->tabOrder);
        self::assertSame([], $state->roles);
        self::assertNull($state->module('forum'));
        self::assertFalse($state->isEnabled('forum'));
    }

    public function testEachChangeGivesANewState(): void
    {
        $state = SpaceState::empty(new SpaceRef('group', '42'))->withVersion(3);
        $forum = new ModuleState(true, ['slow_mode' => true]);

        $changed = $state->withModule('forum', $forum)
            ->withModule('polls', new ModuleState(false))
            ->withTabOrder(['polls', 'forum'])
            ->withRoles('forum.post', ['member'])
            ->withRoles('forum.moderate', [])
            ->withVersion(4);

        self::assertSame([], $state->modules);
        self::assertSame(3, $state->version);
        self::assertSame(4, $changed->version);
        self::assertSame($forum, $changed->module('forum'));
        self::assertTrue($changed->isEnabled('forum'));
        self::assertFalse($changed->isEnabled('polls'));
        self::assertSame(['polls', 'forum'], $changed->tabOrder);
        self::assertSame(['forum.post' => ['member'], 'forum.moderate' => []], $changed->roles);
        self::assertSame(['forum.moderate' => []], $changed->withRoles('forum.post', null)->roles);
        self::assertSame(['forum', 'polls'], array_keys($changed->withVersion(9)->withTabOrder([])->modules));
        self::assertSame(['forum.post' => ['member'], 'forum.moderate' => []], $changed->withModule('audit', new ModuleState(true))->roles);
        self::assertSame(['polls', 'forum'], $changed->withRoles('x.y', null)->tabOrder);
        self::assertSame(4, $changed->withTabOrder([])->version);
        self::assertSame(4, $changed->withModule('a', new ModuleState(true))->version);
        self::assertSame(4, $changed->withRoles('a.b', [])->version);
        self::assertSame(['polls', 'forum'], $changed->withModule('a', new ModuleState(true))->tabOrder);
        self::assertSame(['forum.post' => ['member'], 'forum.moderate' => []], $changed->withTabOrder([])->roles);
        self::assertSame(['forum', 'polls'], array_keys($changed->withRoles('a.b', [])->modules));
    }

    public function testAModuleStateKeepsItsSettingsWhenDisabled(): void
    {
        $state = new ModuleState(true, ['slow_mode' => true]);

        self::assertFalse($state->withEnabled(false)->enabled);
        self::assertSame(['slow_mode' => true], $state->withEnabled(false)->settings);
        self::assertSame(['per_page' => 10], $state->withSettings(['per_page' => 10])->settings);
        self::assertTrue($state->withSettings([])->enabled);
        self::assertSame([], new ModuleState(false)->settings);
    }

    public function testTheMemoryStoreComparesTheVersionBeforeSaving(): void
    {
        $store = new InMemorySpaceStore();
        $space = new SpaceRef('group', '42');
        $other = new SpaceRef('group', '43');

        self::assertNull($store->find($space));

        $first = SpaceState::empty($space)->withVersion(1);
        $store->save($first, 0);
        self::assertSame($first, $store->find($space));
        self::assertNull($store->find($other));

        $second = $first->withVersion(2);
        $store->save($second, 1);
        self::assertSame($second, $store->find($space));

        try {
            $store->save($first->withVersion(2), 1);
            self::fail('A stale save was accepted.');
        } catch (ConcurrentModification $concurrentModification) {
            self::assertSame('The space "group:42" is at version 2, not 1.', $concurrentModification->getMessage());
        }

        $store->remove($space);
        self::assertNull($store->find($space));

        $this->expectException(ConcurrentModification::class);
        $this->expectExceptionMessageIsOrContains('The space "group:43" is at version 0, not 1.');

        $store->save(SpaceState::empty($other)->withVersion(2), 1);
    }
}
