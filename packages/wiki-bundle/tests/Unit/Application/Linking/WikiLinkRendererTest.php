<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Application\Linking;

use Phil\WikiBundle\Application\Linking\WikiLinkRenderer;
use Phil\WikiBundle\Domain\Contract\WikiRepositoryInterface;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Tests\Unit\Fixture\AssertsThrown;
use Phil\WikiBundle\Tests\Unit\Fixture\FakePageUrls;
use Phil\WikiBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WikiLinkRenderer::class)]
final class WikiLinkRendererTest extends TestCase
{
    use AssertsThrown;

    public function testLinksToPagesAndToMissingOnes(): void
    {
        $world = new World();
        $page = $world->pages->create(World::WIKI, 'alice', 'Algebra', World::doc('x'));
        $world->pages->rename($page->id(), 'mod', 'Linear algebra');
        $renderer = new WikiLinkRenderer($world->repository, new FakePageUrls());

        self::assertSame(
            '<p>See <a class="wiki-link" href="/course-1/algebra">Algebra</a>, <a class="wiki-link" href="/course-1/linear-algebra#Proof">the &lt;proof&gt;</a> and <a class="wiki-link is-wanted" href="/course-1/new?title=R%26D&amp;x=&quot;y&quot;" rel="nofollow">R&amp;D</a>.</p>',
            $renderer->render('<p>See [[Algebra]], [[Linear algebra#Proof|the &lt;proof&gt;]] and [[R&amp;D]].</p>', World::WIKI),
        );
    }

    public function testWhatStaysAsWritten(): void
    {
        $repository = $this->createMock(WikiRepositoryInterface::class);
        $repository->expects(self::never())->method('existingSlugs');
        $renderer = new WikiLinkRenderer($repository, new FakePageUrls());

        foreach (['<p>No link</p>', '<code>[[Algebra]]</code>', '<a href="x">[[Algebra]]</a>', '[[#anchor]] [[???]]', "\xff[[A]]", str_repeat(' ', 1_048_577).'[[A]]'] as $html) {
            self::assertSame($html, $renderer->render($html, World::WIKI));
        }
    }

    public function testTheExistenceIsReadOnceForEverySlug(): void
    {
        $repository = $this->createMock(WikiRepositoryInterface::class);
        $repository->expects(self::once())->method('existingSlugs')->with(World::WIKI, ['a', 'b'])->willReturn(['b']);
        $html = new WikiLinkRenderer($repository, new FakePageUrls())->render('[[A]] [[B]] [[a]]', World::WIKI);

        self::assertSame(2, substr_count($html, 'is-wanted'));
        self::assertSame(3, substr_count($html, '<a '));
    }

    public function testTheMostLinks(): void
    {
        $repository = self::createStub(WikiRepositoryInterface::class);
        $repository->method('existingSlugs')->willReturn([]);
        $html = new WikiLinkRenderer($repository, new FakePageUrls())->render(str_repeat('[[A]] ', 501), World::WIKI);

        self::assertSame(500, substr_count($html, '<a '));
        self::assertStringEndsWith('[[A]] ', $html);
    }

    public function testABadWiki(): void
    {
        $renderer = new WikiLinkRenderer(self::createStub(WikiRepositoryInterface::class), new FakePageUrls());

        self::assertThrown(InvalidWiki::class, 'A wiki', static fn (): string => $renderer->render('[[A]]', '-'));
    }
}
