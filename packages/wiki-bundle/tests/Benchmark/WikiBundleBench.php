<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Benchmark;

use Override;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\WikiBundle\Application\Content;
use Phil\WikiBundle\Application\Contract\PageUrlsInterface;
use Phil\WikiBundle\Application\Levels;
use Phil\WikiBundle\Application\Linking\TitleMatcher;
use Phil\WikiBundle\Application\Linking\WikiLinkRenderer;
use Phil\WikiBundle\Application\Pages;
use Phil\WikiBundle\Application\WikiAccess;
use Phil\WikiBundle\Infrastructure\Memory\InMemoryWikiRepository;
use Phil\WikiBundle\Infrastructure\Policy\OpenWikiPolicy;
use Symfony\Component\Clock\MockClock;

/**
 * The paths a page takes on each request or save, over a memory store: the links of a page of 200 paragraphs read at
 * each save, its rendered HTML with 200 links turned into anchors, and its text matched against 2,000 titles.
 */
#[Groups('wiki-bundle')]
final readonly class WikiBundleBench
{
    private Content $content;

    private Document $document;

    private WikiLinkRenderer $renderer;

    private string $html;

    private TitleMatcher $matcher;

    private string $text;

    public function __construct()
    {
        $repository = new InMemoryWikiRepository();
        $clock = new MockClock('2026-12-02 10:00:00 UTC');
        $this->content = new Content();
        $pages = new Pages(new WikiAccess($repository, new OpenWikiPolicy()), $this->content, new Levels(), $clock);
        $titles = [];

        for ($i = 0; $i < 100; ++$i) {
            $pages->create('wiki', 'author', 'Page '.$i, new Document([new Block('a', 'paragraph', ['text' => 'x'])]));
        }

        for ($i = 0; $i < 2_000; ++$i) {
            $titles['title-'.$i] = 'Title '.$i;
        }

        $blocks = [];
        $html = '';

        for ($i = 0; $i < 200; ++$i) {
            $text = 'A paragraph that links to [[Page '.($i % 150).']] and names Title '.($i * 7).' in passing, with some more words around it.';
            $blocks[] = new Block('b'.$i, 'paragraph', ['text' => $text]);
            $html .= '<p>'.$text.'</p>';
        }

        $this->document = new Document($blocks);
        $this->html = $html;
        $this->text = $html;
        $this->matcher = new TitleMatcher($titles);
        $this->renderer = new WikiLinkRenderer($repository, new class implements PageUrlsInterface {
            #[Override]
            public function page(string $wiki, string $slug, ?string $anchor = null): string
            {
                return '/'.$wiki.'/'.$slug;
            }

            #[Override]
            public function create(string $wiki, string $title): string
            {
                return '/'.$wiki.'/new';
            }
        });
    }

    #[Revs(20)]
    #[Iterations(5)]
    public function benchTheLinksOfAPage(): void
    {
        $this->content->links($this->document);
    }

    #[Revs(20)]
    #[Iterations(5)]
    public function benchRenderingTheLinks(): void
    {
        $this->renderer->render($this->html, 'wiki');
    }

    #[Revs(5)]
    #[Iterations(5)]
    public function benchMatchingTheTitles(): void
    {
        $this->matcher->find($this->text);
    }
}
