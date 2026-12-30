<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Application\Linking;

use Phil\Ujo\Block;
use Phil\WikiBundle\Application\Content;
use Phil\WikiBundle\Application\Pages;
use Phil\WikiBundle\Application\WikiAccess;
use Phil\WikiBundle\Domain\Enum\WikiAction;
use Phil\WikiBundle\Domain\Exception\RevisionNotFound;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Revision;

/**
 * Links the titles of the other pages of a wiki where the text of a page names them: each title once, at its first
 * place, outside headings, code, links and the `[[ ]]` links written already; a page the text links to already is not
 * proposed again. The proposals are read first and applied after, all of them or those chosen, as a new revision — on
 * the latest content, so that linking runs again on an old page when new pages are written.
 *
 * The service holds no state between calls.
 */
final readonly class TitleLinker
{
    /** The block types never linked, besides those the content skips. */
    public const array SKIPPED_TYPES = ['header'];

    public const string SUMMARY = 'Linked page titles';

    public function __construct(
        private WikiAccess $access,
        private Content $content,
        private Pages $pages,
    ) {
    }

    /**
     * The titles the latest revision of a page could link to pages the reader may read, in reading order.
     *
     * @return list<LinkProposal>
     */
    public function propose(string $pageId, ?string $reader = null): array
    {
        $page = $this->access->page($pageId);
        $this->access->allow(WikiAction::Read, $reader, $page->wiki(), $page);
        $titles = $this->titles($page, $reader);
        $matcher = new TitleMatcher($titles);
        $proposals = [];
        $done = [];

        foreach ($this->content->decode($this->latest($page)->content())->walk() as $block) {
            if (!$this->links($block)) {
                continue;
            }

            foreach ($this->content->textsOf($block) as $text) {
                foreach ($matcher->find($text, $done) as [, $matched, $slug]) {
                    $proposals[] = new LinkProposal($block->id, $slug, $titles[$slug], $matched);
                }
            }
        }

        return $proposals;
    }

    /**
     * Links the titles proposed to the member — only those of the slugs given, when given — as a new revision; the
     * latest revision comes back as it is when nothing was linked.
     *
     * @param list<string>|null $slugs
     */
    public function apply(string $pageId, string $by, ?array $slugs = null, string $summary = self::SUMMARY): Revision
    {
        $page = $this->access->page($pageId);
        $titles = $this->titles($page, $by);

        if (null !== $slugs) {
            $titles = array_intersect_key($titles, array_flip($slugs));
        }

        $matcher = new TitleMatcher($titles);
        $done = [];
        $latest = $this->latest($page);

        $linked = $this->content->mapTexts($this->content->decode($latest->content()), function (string $text, Block $block) use ($matcher, &$done): string {
            if (!$this->links($block)) {
                return $text;
            }

            foreach (array_reverse($matcher->find($text, $done)) as [$offset, $matched]) {
                $text = substr_replace($text, '[['.$matched.']]', $offset, \strlen($matched));
            }

            return $text;
        });

        return $this->pages->edit($page->id(), $by, $linked, $latest->number(), $latest->fingerprint(), $summary);
    }

    private function links(Block $block): bool
    {
        return $this->content->reads($block) && !\in_array($block->type, self::SKIPPED_TYPES, true);
    }

    /**
     * The titles of the other pages of the wiki the member may read, by slug, those the page links to already left out.
     *
     * @return array<int|string, string>
     */
    private function titles(Page $page, ?string $member): array
    {
        $titles = [];

        foreach ($this->access->repository->bySlug($page->wiki(), TitleMatcher::MAX_TITLES + 1) as $target) {
            if ($this->access->readable($member, $target)) {
                $titles[$target->slug()] = $target->title();
            }
        }

        unset($titles[$page->slug()]);

        foreach ($this->access->repository->linksFrom($page->id()) as $link) {
            unset($titles[$link->targetSlug()]);
        }

        return $titles;
    }

    private function latest(Page $page): Revision
    {
        return $this->access->repository->revision($page->id(), $page->latestRevision()) ?? throw RevisionNotFound::of($page->id(), $page->latestRevision());
    }
}
