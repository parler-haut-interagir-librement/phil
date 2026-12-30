<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application\Linking;

use Phil\Ujo\Document;
use Phil\WikiBundle\Application\Linking\TitleLinker;
use Phil\WikiBundle\Application\Linking\TitleMatcher;
use Phil\WikiBundle\Application\Linking\WikiLinkRenderer;
use Phil\WikiBundle\Domain\Exception\PageConflict;
use Phil\WikiBundle\Domain\Exception\RevisionNotFound;
use Phil\WikiBundle\Domain\Identifier;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Infrastructure\Memory\InMemoryWikiRepository;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\WikiBundle\Tests\Unit\Fixture\FakePageUrls;
use Phil\WikiBundle\Tests\Unit\Fixture\RecordingRepository;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Ulid;

/**
 * What the linking asks of the store, and what it does with several titles in one text.
 */
#[CoversClass(TitleLinker::class)]
#[CoversClass(WikiLinkRenderer::class)]
final class LinkingStoreTest extends TestCase
{
    use AssertsThrown;

    private RecordingRepository $store;

    private World $world;

    protected function setUp(): void
    {
        $this->store = new RecordingRepository(new InMemoryWikiRepository());
        $this->world = new World(repository: $this->store);
    }

    public function testSeveralTitlesOfOneTextAreLinkedAtTheirOwnPlace(): void
    {
        $this->world->pages->create(World::WIKI, 'alice', 'Alpha', World::doc('x'));
        $this->world->pages->create(World::WIKI, 'alice', 'Beta', World::doc('x'));

        $home = $this->world->pages->create(World::WIKI, 'alice', 'Home', World::doc('Alpha and Beta, then Alpha.'));

        $revision = $this->world->linker->apply($home->id(), 'alice');

        self::assertSame(['[[Alpha]] and [[Beta]], then Alpha.'], $this->world->content->texts($this->world->content->decode($revision->content())));
    }

    public function testTheTextSavedWhileTheTitlesAreLinkedIsKept(): void
    {
        $this->world->pages->create(World::WIKI, 'alice', 'Alpha', World::doc('x'));
        $home = $this->world->pages->create(World::WIKI, 'alice', 'Home', World::doc('See Alpha.'));
        $this->world->policy->meanwhile = fn (): Revision => $this->world->pages->autosave($home->id(), 'alice', static fn (): Document => World::doc('See Alpha.', 'Added'));

        self::assertThrown(PageConflict::class, 'Revision 1 was amended since the edit was made on it.', fn (): Revision => $this->world->linker->apply($home->id(), 'alice'));
        self::assertStringContainsString('Added', $this->store->revision($home->id(), 1)?->content() ?? '');
    }

    public function testTheTitlesAskedOfTheStoreAreTheMostPlusOne(): void
    {
        $page = $this->world->pages->create(World::WIKI, 'alice', 'Home', World::doc('x'));
        $this->store->reset();

        $this->world->linker->propose($page->id());

        self::assertSame([[World::WIKI, TitleMatcher::MAX_TITLES + 1]], $this->store->calls('bySlug'));
    }

    public function testAPageWithoutItsLatestRevisionIsReportedMissing(): void
    {
        $page = new Page(new Ulid()->toBase32(), World::WIKI, 'Bare', $this->world->clock->now());
        $this->store->save($page);

        self::assertThrown(RevisionNotFound::class, '', fn (): array => $this->world->linker->propose($page->id()));
        self::assertThrown(RevisionNotFound::class, '', fn (): Revision => $this->world->linker->apply($page->id(), 'alice'));
    }

    public function testATextOfTheLongestLengthIsRendered(): void
    {
        $renderer = new WikiLinkRenderer($this->store, new FakePageUrls());
        $html = '[[A]] '.str_repeat('x', Identifier::MAX_CONTENT_BYTES - 6);

        self::assertSame(Identifier::MAX_CONTENT_BYTES, \strlen($html));
        self::assertStringStartsWith('<a class="wiki-link is-wanted"', $renderer->render($html, World::WIKI));
        self::assertSame($html.'x', $renderer->render($html.'x', World::WIKI));
    }

    public function testTheSlugsAskedOfTheStoreAreAListWithoutDuplicates(): void
    {
        $renderer = new WikiLinkRenderer($this->store, new FakePageUrls());
        $this->store->reset();

        $renderer->render('[[A]] [[A]] [[B]]', World::WIKI);

        self::assertSame([[World::WIKI, ['a', 'b']]], $this->store->calls('existingSlugs'));
    }

    public function testTheLabelIsEscapedWithItsQuotes(): void
    {
        $renderer = new WikiLinkRenderer($this->store, new FakePageUrls());

        self::assertStringContainsString('>Tom&apos;s &quot;x&quot;</a>', $renderer->render('[[A|Tom\'s "x"]]', World::WIKI));
    }
}
