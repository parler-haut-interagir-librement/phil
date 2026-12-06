<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application;

use Phil\TextDiff\TextDiff;
use Phil\WikiBundle\Application\Content;
use Phil\WikiBundle\Application\Revisions;
use Phil\WikiBundle\Application\WikiAccess;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Infrastructure\Memory\InMemoryWikiRepository;
use Phil\WikiBundle\Tests\Unit\Fixture\RecordingRepository;
use Phil\WikiBundle\Tests\Unit\Fixture\RulesPolicy;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Revisions::class)]
final class RevisionsStoreTest extends TestCase
{
    public function testTheHistoryHoldsFiftyRevisionsByDefault(): void
    {
        $store = new RecordingRepository(new InMemoryWikiRepository());
        $world = new World(repository: $store);
        $page = $world->pages->create(World::WIKI, 'alice', 'Page', World::doc('x'));

        for ($number = 2; $number <= 60; ++$number) {
            $store->saveRevision(new Revision(\sprintf('01JKR%021d', $number), $page->id(), $number, 'alice', 'Page', '{"blocks":[]}', '', $world->clock->now()));
        }

        $store->reset();

        self::assertCount(50, $world->revisions->history($page->id()));
        self::assertSame([[$page->id(), 50, 0]], $store->calls('history'));
    }

    public function testTheDiffGivenIsTheOneUsed(): void
    {
        $world = new World();
        $page = $world->pages->create(World::WIKI, 'alice', 'Page', World::doc('one two three four'));
        $world->pages->edit($page->id(), 'bob', World::doc('one 2 three 4 five'), 1);
        $access = new WikiAccess($world->repository, new RulesPolicy());

        self::assertStringContainsString('<del>two</del><ins>2</ins>', new Revisions($access, new Content())->compareHtml($page->id(), 1, 2));
        self::assertStringContainsString('<del>two three four</del>', new Revisions($access, new Content(), new TextDiff(0))->compareHtml($page->id(), 1, 2));
    }
}
