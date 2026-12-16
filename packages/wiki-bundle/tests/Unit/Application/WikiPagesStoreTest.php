<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application;

use Override;
use Phil\WikiBundle\Application\Contract\WikiPolicyInterface;
use Phil\WikiBundle\Application\Levels;
use Phil\WikiBundle\Application\WikiAccess;
use Phil\WikiBundle\Application\WikiPages;
use Phil\WikiBundle\Domain\Enum\WikiAction;
use Phil\WikiBundle\Domain\Exception\ActionNotAllowed;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Identifier;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Redirect;
use Phil\WikiBundle\Infrastructure\Memory\InMemoryWikiRepository;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\WikiBundle\Tests\Unit\Fixture\RecordingRepository;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

/**
 * What the listings ask of the store — the defaults, the batches, the bounds — and what they refuse before asking.
 */
#[CoversClass(WikiPages::class)]
final class WikiPagesStoreTest extends TestCase
{
    use AssertsThrown;

    private RecordingRepository $store;

    private World $world;

    protected function setUp(): void
    {
        $this->store = new RecordingRepository(new InMemoryWikiRepository());
        $this->world = new World(repository: $this->store);
    }

    private function create(string $title, ?string $parentId = null): Page
    {
        return $this->world->pages->create(World::WIKI, 'alice', $title, World::doc('x'), $parentId);
    }

    /**
     * @param list<Page> $pages
     *
     * @return list<string>
     */
    private function titles(array $pages): array
    {
        return array_map(static fn (Page $page): string => $page->title(), $pages);
    }

    public function testTheListingsAskFiftyRowsByDefault(): void
    {
        $page = $this->create('Page');
        $this->world->pages->categorize($page->id(), 'alice', ['Course']);
        $this->store->reset();

        $this->world->wiki->recent(World::WIKI);
        $this->world->wiki->orphans(World::WIKI);
        $this->world->wiki->wanted(World::WIKI);
        $this->world->wiki->category(World::WIKI, 'Course');
        $this->world->wiki->backlinks($page->id());

        self::assertSame([[World::WIKI, 50, 0]], $this->store->calls('recent'));
        self::assertSame([[World::WIKI, 50, 0]], $this->store->calls('orphans'));
        self::assertSame([[World::WIKI, [], 50, 0]], $this->store->calls('wanted'));
        self::assertSame([[World::WIKI, Identifier::MAX_PAGE, 0]], $this->store->calls('wantedSources'));
        self::assertSame([[World::WIKI, 'course', 50, 0]], $this->store->calls('inCategory'));
        self::assertSame([[World::WIKI, ['page'], 50, 0]], $this->store->calls('linking'));
    }

    public function testASuggestionHoldsFivePagesByDefault(): void
    {
        foreach (['abca', 'abcb', 'abcc', 'abce', 'abcf', 'abcg'] as $title) {
            $this->create($title);
        }

        self::assertCount(5, $this->world->wiki->suggest(World::WIKI, 'abcd'));
        self::assertCount(3, $this->world->wiki->suggest(World::WIKI, 'abcd', limit: 3));
    }

    public function testASuggestionIsAsFarAsAFourthOfTheSlugAtMostTwo(): void
    {
        foreach (['abcdefghijxx', 'abcdefghixyz', 'abcdefxx'] as $title) {
            $this->create($title);
        }

        self::assertSame(['abcdefxx'], $this->titles($this->world->wiki->suggest(World::WIKI, 'abcdefgh')));
        self::assertSame(['abcdefghijxx'], $this->titles($this->world->wiki->suggest(World::WIKI, 'abcdefghijkl')));
    }

    public function testTheClosestSuggestionComesFirst(): void
    {
        foreach (['2026', 'abcdefzz', 'bbcdefgh'] as $title) {
            $this->create($title);
        }

        self::assertSame(['bbcdefgh', 'abcdefzz'], $this->titles($this->world->wiki->suggest(World::WIKI, 'abcdefgh')));
    }

    public function testBacklinksFollowEveryRedirect(): void
    {
        $target = $this->create('Target');
        $x = $this->create('X');
        $y = $this->create('Y');
        $this->store->saveRedirect(new Redirect(World::WIKI, 'old-a', $target->id()));
        $this->store->saveRedirect(new Redirect(World::WIKI, 'old-b', $target->id()));
        $this->store->replaceLinks($x->id(), [new Link($x->id(), World::WIKI, 'old-a', 'Old a')]);
        $this->store->replaceLinks($y->id(), [new Link($y->id(), World::WIKI, 'old-b', 'Old b')]);

        self::assertSame(['X', 'Y'], $this->titles($this->world->wiki->backlinks($target->id())));
        self::assertSame([[World::WIKI, ['target', 'old-a', 'old-b'], 50, 0]], $this->store->calls('linking'));
    }

    public function testBacklinksRefuseABadLimit(): void
    {
        $page = $this->create('Page');

        self::assertThrown(InvalidWiki::class, 'A listing returns 1 to 200 rows', fn (): array => $this->world->wiki->backlinks($page->id(), null, 0));
        self::assertThrown(InvalidWiki::class, 'A listing returns 1 to 200 rows', fn (): array => $this->world->wiki->backlinks($page->id(), null, 5, -1));
    }

    public function testTheAncestorsAreBounded(): void
    {
        $parentId = null;
        $last = null;

        for ($i = 0; $i < Levels::MAX_DEPTH + 4; ++$i) {
            $last = new Page(new Ulid()->toBase32(), World::WIKI, 'Level '.$i, $this->world->clock->now());
            $last->place($parentId, $i, 0);
            $this->store->save($last);
            $parentId = $last->id();
        }

        self::assertInstanceOf(Page::class, $last);
        self::assertCount(Levels::MAX_DEPTH + 1, $this->world->wiki->ancestors($last->id()));
    }

    public function testAMissingParentEndsTheAncestors(): void
    {
        $page = new Page(new Ulid()->toBase32(), World::WIKI, 'Orphan', $this->world->clock->now());
        $page->place(new Ulid()->toBase32(), 3, 0);

        $this->store->save($page);

        self::assertSame([], $this->world->wiki->ancestors($page->id()));
    }

    public function testTheListingsAreRefusedToThoseThePolicyRefusesToRead(): void
    {
        $access = new WikiAccess($this->store, new class implements WikiPolicyInterface {
            #[Override]
            public function allows(WikiAction $action, ?string $member, string $wiki, ?Page $page = null): bool
            {
                return 'banned' !== $member;
            }
        });
        $wiki = new WikiPages($access, new Levels());

        self::assertThrown(ActionNotAllowed::class, '"read"', static fn (): array => $wiki->children(World::WIKI, null, 'banned'));
        self::assertThrown(ActionNotAllowed::class, '"read"', static fn (): array => $wiki->recent(World::WIKI, 'banned'));
        self::assertSame([], $wiki->recent(World::WIKI, 'alice'));
        self::assertSame([], $wiki->children(World::WIKI, null, 'alice'));
    }

    public function testTheStoreIsReadOnceWhenTheFirstBatchFillsTheListing(): void
    {
        $this->create('One');
        $this->create('Two');
        $this->create('Three');
        $this->store->reset();

        self::assertCount(2, $this->world->wiki->recent(World::WIKI, null, 2));
        self::assertSame([[World::WIKI, 2, 0]], $this->store->calls('recent'));
    }

    public function testTheStoreIsReadOnceWhenItRunsOut(): void
    {
        $this->create('One');
        $this->store->reset();

        self::assertCount(1, $this->world->wiki->recent(World::WIKI, null, 5));
        self::assertSame([[World::WIKI, 5, 0]], $this->store->calls('recent'));
    }
}
