<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Application;

use Phil\TextDiff\TextDiff;
use Phil\TextDiff\Ujo\DocumentDiff;
use Phil\Ujo\Html\HtmlRenderer;
use Phil\WikiBundle\Domain\Enum\WikiAction;
use Phil\WikiBundle\Domain\Exception\RevisionErased;
use Phil\WikiBundle\Domain\Exception\RevisionNotFound;
use Phil\WikiBundle\Domain\Identifier;
use Phil\WikiBundle\Domain\Model\Revision;

/**
 * The history of a page and the comparison of two of its revisions by phil/text-diff: block by block — kept, changed,
 * moved, added, removed —, then word by word inside a changed text, as a list of changes or as HTML with `<ins>` and
 * `<del>`. An erased revision stays in the history, emptied, and is neither read nor compared. The service holds no
 * state between calls.
 */
final readonly class Revisions
{
    private TextDiff $diff;

    public function __construct(
        private WikiAccess $access,
        private Content $content,
        ?TextDiff $diff = null,
        private ?HtmlRenderer $renderer = null,
    ) {
        $this->diff = $diff ?? new TextDiff();
    }

    /**
     * The revisions of a page, the newest first.
     *
     * @return list<Revision>
     */
    public function history(string $pageId, ?string $reader = null, int $limit = 50, int $offset = 0): array
    {
        Identifier::page($limit, $offset);
        $page = $this->access->page($pageId);
        $this->access->allow(WikiAction::Read, $reader, $page->wiki(), $page);

        return $this->access->repository->history($page->id(), $limit, $offset);
    }

    /**
     * @throws RevisionNotFound
     * @throws RevisionErased
     */
    public function revision(string $pageId, int $number, ?string $reader = null): Revision
    {
        $page = $this->access->page($pageId);
        $this->access->allow(WikiAction::Read, $reader, $page->wiki(), $page);
        $revision = $this->access->repository->revision($page->id(), $number) ?? throw RevisionNotFound::of($page->id(), $number);

        if ($revision->isErased()) {
            throw RevisionErased::of($page->id(), $number);
        }

        return $revision;
    }

    /**
     * What changed from one revision to another; the older may come second, which reads the changes backwards.
     */
    public function compare(string $pageId, int $from, int $to, ?string $reader = null): DocumentDiff
    {
        return $this->diff->documents(
            $this->content->decode($this->revision($pageId, $from, $reader)->content()),
            $this->content->decode($this->revision($pageId, $to, $reader)->content()),
        );
    }

    /**
     * The comparison in HTML: each block of the newer revision rendered, the changed words marked by `<ins>` and
     * `<del>`, the removed blocks shown where they were.
     */
    public function compareHtml(string $pageId, int $from, int $to, ?string $reader = null): string
    {
        return $this->diff->documentToHtml($this->compare($pageId, $from, $to, $reader), $this->renderer);
    }
}
