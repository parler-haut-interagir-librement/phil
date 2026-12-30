<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Fixture;

use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\WikiBundle\Application\Content;
use Phil\WikiBundle\Application\Levels;
use Phil\WikiBundle\Application\Linking\TitleLinker;
use Phil\WikiBundle\Application\Pages;
use Phil\WikiBundle\Application\Revisions;
use Phil\WikiBundle\Application\WikiAccess;
use Phil\WikiBundle\Application\WikiMaintenance;
use Phil\WikiBundle\Application\WikiPages;
use Phil\WikiBundle\Domain\Contract\WikiRepositoryInterface;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Infrastructure\Memory\InMemoryWikiRepository;
use Symfony\Component\Clock\MockClock;

/**
 * The services over a store — in memory unless given —, a mock clock, a recording dispatcher and the rules policy.
 */
final readonly class World
{
    public const string WIKI = 'course-1';

    public WikiRepositoryInterface $repository;

    public MockClock $clock;

    public RecordingDispatcher $events;

    public RulesPolicy $policy;

    public Content $content;

    public Pages $pages;

    public WikiPages $wiki;

    public Revisions $revisions;

    public TitleLinker $linker;

    public WikiMaintenance $maintenance;

    public function __construct(?Levels $levels = null, int $coalesceSeconds = 300, ?WikiRepositoryInterface $repository = null)
    {
        $this->repository = $repository ?? new InMemoryWikiRepository();
        $this->clock = new MockClock('2026-12-02 10:00:00 UTC');
        $this->events = new RecordingDispatcher();
        $this->policy = new RulesPolicy();
        $this->content = new Content();
        $levels ??= new Levels(['book', 'chapter', 'page'], 4);
        $access = new WikiAccess($this->repository, $this->policy);
        $this->pages = new Pages($access, $this->content, $levels, $this->clock, $this->events, $coalesceSeconds);
        $this->wiki = new WikiPages($access, $levels);
        $this->revisions = new Revisions($access, $this->content);
        $this->linker = new TitleLinker($access, $this->content, $this->pages);
        $this->maintenance = new WikiMaintenance($this->repository, 'ghost');
    }

    /**
     * Saves an edit as an editor opened on the stored content of the revision named would.
     */
    public function edit(string $pageId, string $author, Document $content, int $baseRevision, string $summary = ''): Revision
    {
        return $this->pages->edit($pageId, $author, $content, $baseRevision, $this->fingerprint($pageId, $baseRevision), $summary);
    }

    public function fingerprint(string $pageId, int $number): string
    {
        return $this->repository->revision($pageId, $number)?->fingerprint() ?? '';
    }

    /**
     * A document of paragraphs, one per text, identified p1, p2….
     */
    public static function doc(string ...$texts): Document
    {
        $blocks = [];

        foreach (array_values($texts) as $index => $text) {
            $blocks[] = new Block('p'.($index + 1), 'paragraph', ['text' => $text]);
        }

        return new Document($blocks);
    }
}
