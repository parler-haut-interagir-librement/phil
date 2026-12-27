<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Application;

use Closure;
use DateTimeImmutable;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\WikiBundle\Domain\Contract\PageLockInterface;
use Phil\WikiBundle\Domain\Enum\WikiAction;
use Phil\WikiBundle\Domain\Event\PageCreated;
use Phil\WikiBundle\Domain\Event\PageDeleted;
use Phil\WikiBundle\Domain\Event\PageMoved;
use Phil\WikiBundle\Domain\Event\PageProtected;
use Phil\WikiBundle\Domain\Event\PageRevised;
use Phil\WikiBundle\Domain\Event\PageRevisionErased;
use Phil\WikiBundle\Domain\Exception\ActionNotAllowed;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Exception\MoveRefused;
use Phil\WikiBundle\Domain\Exception\PageConflict;
use Phil\WikiBundle\Domain\Exception\PageNotFound;
use Phil\WikiBundle\Domain\Exception\RevisionErased;
use Phil\WikiBundle\Domain\Exception\RevisionNotFound;
use Phil\WikiBundle\Domain\Identifier;
use Phil\WikiBundle\Domain\Model\Category;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Redirect;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Domain\Slugs;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * Creating, revising, restoring, renaming, moving, protecting, filing and deleting pages.
 *
 * Every revision holds the whole content of the page. An edit names the revision it was made on, and the fingerprint of
 * the content read: when another save came in between, the edit is refused rather than written over the other. The links written in the latest revision are
 * indexed at each save. A rename leaves the former slug redirecting to the page. Moving a page carries its subtree, and
 * deleting it hands its children to its parent. One older revision is erased on its own. Each change is dispatched as a PSR-14 event that carries identifiers
 * only. The service holds no state between calls.
 */
final readonly class Pages
{
    /** The most pages under one parent. */
    public const int MAX_CHILDREN = 1_000;

    /** The most pages moved with one page, its descendants. */
    public const int MAX_SUBTREE = 1_000;

    /** The longest window in which an author's saves amend that author's latest revision. */
    public const int MAX_COALESCE_SECONDS = 3_600;

    public const int DEFAULT_COALESCE_SECONDS = 300;

    /** How many times an autosave applies its change again when another save came first. */
    private const int AUTOSAVE_ATTEMPTS = 3;

    /**
     * @param int $coalesceSeconds the window, after the latest revision of an author, in which that author's autosaves
     *                             amend it rather than add one; 0 adds a revision at every autosave
     */
    public function __construct(
        private WikiAccess $access,
        private Content $content,
        private Levels $levels,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        private int $coalesceSeconds = self::DEFAULT_COALESCE_SECONDS,
    ) {
        if ($coalesceSeconds < 0 || $coalesceSeconds > self::MAX_COALESCE_SECONDS) {
            throw InvalidWiki::because(\sprintf('The window of the autosaves is 0 to %d seconds.', self::MAX_COALESCE_SECONDS));
        }
    }

    /**
     * Creates a page and its first revision, last among the children of its parent, or at the top of the wiki.
     *
     * @param list<string> $categories
     *
     * @throws ActionNotAllowed when the policy refuses the author a page in the wiki
     * @throws PageConflict     when a page of the wiki holds the slug of the title
     * @throws MoveRefused      when the parent is in another wiki, too deep, or holds the most children
     */
    public function create(string $wiki, string $author, string $title, Document $content, ?string $parentId = null, string $summary = '', array $categories = []): Page
    {
        $wiki = Identifier::wiki($wiki);
        $author = Identifier::member($author);
        $now = $this->clock->now();
        $page = new Page(new Ulid()->toBase32(), $wiki, $title, $now);
        $this->access->allow(WikiAction::Create, $author, $wiki, $page);
        $parent = null === $parentId ? null : $this->access->page($parentId);
        $depth = $parent instanceof Page ? $parent->depth() + 1 : 0;

        if ($parent instanceof Page && $parent->wiki() !== $wiki) {
            throw MoveRefused::because('A page and its parent are in the same wiki.');
        }

        if (!$this->levels->allows($depth)) {
            throw MoveRefused::because(\sprintf('No page sits deeper than %d in this wiki.', $this->levels->maxDepth));
        }

        $json = $this->content->encode($content);
        $categories = Identifier::categories($categories);

        $revision = $this->access->repository->transactional(function () use ($page, $parent, $depth, $author, $json, $content, $summary, $categories, $now): Revision {
            $repository = $this->access->repository;

            if ($repository->findBySlug($page->wiki(), $page->slug()) instanceof Page) {
                throw PageConflict::because(\sprintf('A page of the wiki holds the slug "%s" already.', $page->slug()));
            }

            $siblings = $repository->countChildren($page->wiki(), $parent?->id());

            if ($siblings >= self::MAX_CHILDREN) {
                throw MoveRefused::because(\sprintf('A page holds at most %d children.', self::MAX_CHILDREN));
            }

            $redirect = $repository->redirect($page->wiki(), $page->slug());

            if ($redirect instanceof Redirect) {
                $repository->removeRedirect($redirect);
            }

            $page->place($parent?->id(), $depth, $siblings);
            $revision = new Revision(new Ulid()->toBase32(), $page->id(), 1, $author, $page->title(), $json, $summary, $now);
            $page->revised(1, $now);
            $repository->save($page);
            $repository->saveRevision($revision);
            $this->index($page, $content);
            $repository->replaceCategories($page->id(), array_map(static fn (string $name): Category => new Category($page->id(), $page->wiki(), $name), $categories));

            return $revision;
        });

        $this->events?->dispatch(new PageCreated($page->id(), $wiki, $author));
        $this->events?->dispatch(new PageRevised($page->id(), $revision->number(), $author));

        return $page;
    }

    /**
     * Saves a new revision of a page, made on the revision named; the latest revision is returned as it is when the
     * content did not change.
     *
     * @param string|null $baseFingerprint the `Revision::fingerprint()` of the content the edit was made on; without it,
     *                                     an autosave that amended the revision since it was read goes unseen
     *
     * @throws ActionNotAllowed when the policy refuses the author an edit of the page
     * @throws PageConflict     when the page was saved since the edit's base was read, or while the edit is saved
     */
    public function edit(string $pageId, string $author, Document $content, int $baseRevision, string $summary = '', ?string $baseFingerprint = null): Revision
    {
        $page = $this->access->page($pageId);
        $author = Identifier::member($author);
        $this->access->allowEdit($author, $page);

        if ($baseRevision !== $page->latestRevision()) {
            throw PageConflict::because(\sprintf('The edit was made on revision %d; the page is at revision %d.', $baseRevision, $page->latestRevision()));
        }

        $json = $this->content->encode($content);
        $latest = $this->latest($page);

        if ($latest->content() === $json) {
            return $latest;
        }

        if (null !== $baseFingerprint && $latest->fingerprint() !== $baseFingerprint) {
            throw PageConflict::because(\sprintf('Revision %d was amended since the edit was made on it.', $baseRevision));
        }

        [$written, $revision] = $this->commit($page, $latest, $author, $json, $content, $summary);

        return $written ? $revision : throw $this->overtaken();
    }

    /**
     * Saves a change made on the latest revision without naming it, as a collaborative editor does at each block: the
     * author's latest revision is amended when it is the page's latest and was saved within the window, otherwise a
     * revision is added.
     *
     * @param callable(Document): Document $change applied again to the newer content when another save came first
     *
     * @throws ActionNotAllowed when the policy refuses the author an edit of the page
     * @throws PageConflict     when other saves kept coming first
     */
    public function autosave(string $pageId, string $author, callable $change): Revision
    {
        $page = $this->access->page($pageId);
        $author = Identifier::member($author);
        $this->access->allowEdit($author, $page);
        $latest = $this->latest($page);

        for ($attempt = 1; $attempt <= self::AUTOSAVE_ATTEMPTS; ++$attempt) {
            $content = $change($this->content->decode($latest->content()));
            $json = $this->content->encode($content);

            if ($latest->content() === $json) {
                return $latest;
            }

            $now = $this->clock->now();
            [$written, $latest] = $this->amends($latest, $author, $now)
                ? $this->amend($page, $latest, $author, $json, $content, $now)
                : $this->commit($page, $latest, $author, $json, $content, '');

            if ($written) {
                return $latest;
            }
        }

        throw $this->overtaken();
    }

    /**
     * The identifiers of the blocks nested in a block of the page's latest revision, at any depth; none when the
     * block holds none or is not in it. For the block store of phil/edit-lock-bundle, which refuses to replace or
     * remove them with their block while another writer holds one.
     *
     * @return list<string>
     *
     * @throws PageNotFound
     */
    public function nestedBlocks(string $pageId, string $blockId): array
    {
        $block = $this->content->decode($this->latest($this->access->page($pageId))->content())->find($blockId);

        return $block instanceof Block ? \array_slice(array_map(static fn (Block $nested): string => $nested->id, iterator_to_array(new Document([$block])->walk(), false)), 1) : [];
    }

    /**
     * Saves the content of an older revision as a new one, which names it; the latest revision is returned as it is
     * when its content is that one already.
     *
     * @throws RevisionNotFound when the page has no revision of that number
     * @throws RevisionErased   when that revision was erased
     * @throws PageConflict     when the page is saved while the revision is restored
     */
    public function restore(string $pageId, string $by, int $number, string $summary = ''): Revision
    {
        $page = $this->access->page($pageId);
        $by = Identifier::member($by);
        $this->access->allowEdit($by, $page);
        $old = $this->access->repository->revision($page->id(), $number) ?? throw RevisionNotFound::of($page->id(), $number);

        if ($old->isErased()) {
            throw RevisionErased::of($page->id(), $number);
        }
        $latest = $this->latest($page);

        if ($latest->content() === $old->content()) {
            return $latest;
        }

        [$written, $revision] = $this->commit($page, $latest, $by, $old->content(), $this->content->decode($old->content()), $summary, $number);

        return $written ? $revision : throw $this->overtaken();
    }

    /**
     * Erases one older revision of a page: its content, title and summary are emptied in place, and the history keeps
     * its number, author and dates. The latest revision is the page itself and is refused: revise the page without
     * what must go, then erase the older revision. A revision erased already is returned as it is, and announced
     * once. The `PageRevisionErased` event is dispatched inside the erasure's transaction, so that a trail that fails
     * to record it leaves the revision as it was.
     *
     * Whatever a later revision repeats of the erased one stays in that later revision.
     *
     * @param string|null $request the request the erasure answers, such as an erasure request of phil/privacy-bundle
     *
     * @throws ActionNotAllowed when the policy refuses the member the erasure
     * @throws RevisionNotFound when the page has no revision of that number
     * @throws InvalidWiki      when the revision is the latest, or the request reference is not one
     */
    public function eraseRevision(string $pageId, string $by, int $number, ?string $request = null): Revision
    {
        $page = $this->access->page($pageId);
        $by = Identifier::member($by);
        $request = null === $request ? null : Identifier::reference($request);
        $this->access->allow(WikiAction::EraseRevision, $by, $page->wiki(), $page);
        $revision = $this->access->repository->revision($page->id(), $number) ?? throw RevisionNotFound::of($page->id(), $number);

        if ($revision->isErased()) {
            return $revision;
        }

        if ($number === $page->latestRevision()) {
            throw InvalidWiki::because('The latest revision is the page itself: revise the page first, then erase the older revision.');
        }

        $repository = $this->access->repository;
        $at = $this->clock->now();
        $events = $this->events;

        $repository->transactional(static function () use ($revision, $at, $repository, $events, $page, $by, $request): void {
            $revision->erase($at);
            $repository->saveRevision($revision);
            $events?->dispatch(new PageRevisionErased($page->id(), $revision->number(), $by, $request));
        });

        return $revision;
    }

    /**
     * Gives the page another title; when its slug changes, the former slug redirects to the page.
     *
     * @throws ActionNotAllowed when the policy refuses the member the move of the page or, when the slug changes, the
     *                          creation of a page of the new title
     * @throws PageConflict     when another page of the wiki holds the slug of the new title
     */
    public function rename(string $pageId, string $by, string $title): Page
    {
        $page = $this->access->page($pageId);
        $by = Identifier::member($by);
        $this->access->allow(WikiAction::Move, $by, $page->wiki(), $page);
        $title = Identifier::title($title);
        $slug = Slugs::of($title);
        $former = $page->slug();

        if ($slug !== $former) {
            // Taking a slug is creating its title: a title kept from creation is not reached by renaming either.
            $this->access->allow(WikiAction::Create, $by, $page->wiki(), new Page(new Ulid()->toBase32(), $page->wiki(), $title, $this->clock->now()));
        }

        $this->access->repository->transactional(function () use ($page, $title, $slug, $former): void {
            $repository = $this->access->repository;
            $holder = $repository->findBySlug($page->wiki(), $slug);

            if ($holder instanceof Page && $holder->id() !== $page->id()) {
                throw PageConflict::because(\sprintf('A page of the wiki holds the slug "%s" already.', $slug));
            }

            $page->rename($title, $this->clock->now());

            if ($slug !== $former) {
                $redirect = $repository->redirect($page->wiki(), $slug);

                if ($redirect instanceof Redirect) {
                    $repository->removeRedirect($redirect);
                }

                $repository->saveRedirect(new Redirect($page->wiki(), $former, $page->id()));
            }

            $repository->save($page);
        });

        $this->events?->dispatch(new PageMoved($page->id(), $by, $slug === $former ? null : $former));

        return $page;
    }

    /**
     * Moves a page with its subtree under another parent, or to the top of the wiki, before or after one of its new
     * siblings, or last when neither is named.
     *
     * @throws MoveRefused when the parent is the page, one of its descendants or in another wiki; when the subtree
     *                     would sit too deep, or is too large; when the sibling named is not under the parent
     */
    public function move(string $pageId, string $by, ?string $parentId, ?string $before = null, ?string $after = null): Page
    {
        $page = $this->access->page($pageId);
        $by = Identifier::member($by);
        $this->access->allow(WikiAction::Move, $by, $page->wiki(), $page);

        if (null !== $before && null !== $after) {
            throw InvalidWiki::because('A page goes before a sibling, or after one, not both.');
        }

        $parent = null === $parentId ? null : $this->access->page($parentId);
        $this->checkParent($page, $parent);
        $depth = $parent instanceof Page ? $parent->depth() + 1 : 0;
        $subtree = $this->descendants($page);
        $delta = $depth - $page->depth();
        $deepest = array_reduce($subtree, static fn (int $deepest, Page $descendant): int => max($deepest, $descendant->depth()), $page->depth());

        if (!$this->levels->allows($deepest + $delta)) {
            throw MoveRefused::because(\sprintf('No page sits deeper than %d in this wiki.', $this->levels->maxDepth));
        }

        $siblings = array_values(array_filter(
            $this->access->repository->children($page->wiki(), $parent?->id(), self::MAX_CHILDREN),
            static fn (Page $sibling): bool => $sibling->id() !== $page->id(),
        ));

        if (\count($siblings) >= self::MAX_CHILDREN) {
            throw MoveRefused::because(\sprintf('A page holds at most %d children.', self::MAX_CHILDREN));
        }

        $index = $this->indexBeside($siblings, $before, $after);
        array_splice($siblings, $index, 0, [$page]);

        $this->access->repository->transactional(function () use ($page, $parent, $depth, $delta, $subtree, $siblings): void {
            $repository = $this->access->repository;

            foreach ($siblings as $position => $sibling) {
                $sibling === $page ? $page->place($parent?->id(), $depth, $position) : $sibling->rank($position);
                $repository->save($sibling);
            }

            foreach ($subtree as $descendant) {
                $descendant->place($descendant->parentId(), $descendant->depth() + $delta, $descendant->position());
                $repository->save($descendant);
            }
        });

        $this->events?->dispatch(new PageMoved($page->id(), $by));

        return $page;
    }

    /**
     * Protects a page — only those the policy lets edit protected pages revise it — or lifts its protection.
     */
    public function protect(string $pageId, string $by, bool $protected = true): Page
    {
        $page = $this->access->page($pageId);
        $by = Identifier::member($by);
        $this->access->allow(WikiAction::Protect, $by, $page->wiki(), $page);
        $page->protect($protected);
        $this->access->repository->save($page);
        $this->events?->dispatch(new PageProtected($page->id(), $by, $protected));

        return $page;
    }

    /**
     * Files the page under these categories, in place of those it had.
     *
     * @param list<string> $categories
     *
     * @return list<Category>
     */
    public function categorize(string $pageId, string $by, array $categories): array
    {
        $page = $this->access->page($pageId);
        $this->access->allowEdit(Identifier::member($by), $page);
        $filed = array_map(static fn (string $name): Category => new Category($page->id(), $page->wiki(), $name), Identifier::categories($categories));
        $this->access->repository->replaceCategories($page->id(), $filed);

        return $filed;
    }

    /**
     * Deletes a page with its revisions; its children take its place under its parent, in their order.
     *
     * @throws MoveRefused when the subtree is larger than the most pages moved at once
     */
    public function delete(string $pageId, string $by): void
    {
        $page = $this->access->page($pageId);
        $by = Identifier::member($by);
        $this->access->allow(WikiAction::Delete, $by, $page->wiki(), $page);
        $repository = $this->access->repository;
        $children = $repository->children($page->wiki(), $page->id(), self::MAX_CHILDREN);
        $subtree = $this->descendants($page);
        $siblings = $repository->children($page->wiki(), $page->parentId(), self::MAX_CHILDREN);

        if (\count($siblings) - 1 + \count($children) > self::MAX_CHILDREN) {
            throw MoveRefused::because(\sprintf('A page holds at most %d children.', self::MAX_CHILDREN));
        }

        $ordered = [];

        foreach ($siblings as $sibling) {
            array_push($ordered, ...($sibling->id() === $page->id() ? $children : [$sibling]));
        }

        $moved = array_map(static fn (Page $child): string => $child->id(), $children);

        $repository->transactional(static function () use ($page, $subtree, $ordered, $moved, $repository): void {
            foreach ($subtree as $descendant) {
                $descendant->place($descendant->parentId(), $descendant->depth() - 1, $descendant->position());
            }

            foreach ($ordered as $position => $sibling) {
                \in_array($sibling->id(), $moved, true) ? $sibling->place($page->parentId(), $sibling->depth(), $position) : $sibling->rank($position);
            }

            foreach ([...$subtree, ...$ordered] as $changed) {
                $repository->save($changed);
            }

            $repository->remove($page);
        });

        $this->events?->dispatch(new PageDeleted($page->id(), $page->wiki(), $by));
    }

    /**
     * @return array{bool, Revision}
     */
    private function commit(Page $page, Revision $base, string $author, string $json, Document $content, string $summary, ?int $restoredFrom = null): array
    {
        $now = $this->clock->now();

        return $this->write($page, $base, $author, $content, $now, static fn (Revision $latest): Revision => new Revision(new Ulid()->toBase32(), $page->id(), $latest->number() + 1, $author, $page->title(), $json, $summary, $now, $restoredFrom));
    }

    /**
     * @return array{bool, Revision}
     */
    private function amend(Page $page, Revision $base, string $author, string $json, Document $content, DateTimeImmutable $now): array
    {
        return $this->write($page, $base, $author, $content, $now, static function (Revision $latest) use ($json, $now): Revision {
            $latest->amend($json, $now);

            return $latest;
        });
    }

    /**
     * Saves the revision made of the latest one, unless the page was saved since its base was read: nothing is then
     * written, and the latest revision comes back with false. The refusal is not thrown inside the transaction, which
     * would close Doctrine's entity manager before the application shows the newer content.
     *
     * @param Closure(Revision): Revision $make
     *
     * @return array{bool, Revision}
     */
    private function write(Page $page, Revision $base, string $author, Document $content, DateTimeImmutable $now, Closure $make): array
    {
        // Read before the lock, which reads the page again into the same objects.
        $number = $base->number();
        $fingerprint = $base->fingerprint();

        [$written, $revision] = $this->access->repository->transactional(function () use ($page, $number, $fingerprint, $content, $now, $make): array {
            $latest = $this->locked($page);

            if ($latest->number() !== $number || $latest->fingerprint() !== $fingerprint) {
                return [false, $latest];
            }

            $revision = $make($latest);
            $page->revised($revision->number(), $now);
            $this->access->repository->saveRevision($revision);
            $this->access->repository->save($page);
            $this->index($page, $content);

            return [true, $revision];
        });

        if ($written) {
            $this->events?->dispatch(new PageRevised($page->id(), $revision->number(), $author, $revision->restoredFrom()));
        }

        return [$written, $revision];
    }

    private function locked(Page $page): Revision
    {
        $repository = $this->access->repository;

        if (!$repository instanceof PageLockInterface) {
            return $this->latest($page);
        }

        return $repository->lockLatest($page) ?? throw RevisionNotFound::of($page->id(), $page->latestRevision());
    }

    private function overtaken(): PageConflict
    {
        return PageConflict::because('The page was saved by another edit in the meantime.');
    }

    private function amends(Revision $latest, string $author, DateTimeImmutable $now): bool
    {
        return 0 < $this->coalesceSeconds
            && $latest->author() === $author
            && null === $latest->restoredFrom()
            && $now->getTimestamp() - $latest->savedAt()->getTimestamp() <= $this->coalesceSeconds;
    }

    private function latest(Page $page): Revision
    {
        return $this->access->repository->revision($page->id(), $page->latestRevision()) ?? throw RevisionNotFound::of($page->id(), $page->latestRevision());
    }

    /**
     * Replaces the links of the page by those written in its content, each target once, the page itself left out.
     */
    private function index(Page $page, Document $content): void
    {
        $links = [];

        foreach ($this->content->links($content) as $link) {
            if ($link->slug !== $page->slug()) {
                $links[$link->slug] ??= new Link($page->id(), $page->wiki(), $link->slug, $link->title);
            }
        }

        $this->access->repository->replaceLinks($page->id(), array_values($links));
    }

    private function checkParent(Page $page, ?Page $parent): void
    {
        if (!$parent instanceof Page) {
            return;
        }

        if ($parent->wiki() !== $page->wiki()) {
            throw MoveRefused::because('A page and its parent are in the same wiki.');
        }

        $ancestor = $parent;

        for ($steps = 0; $ancestor instanceof Page && $steps <= Levels::MAX_DEPTH; ++$steps) {
            if ($ancestor->id() === $page->id()) {
                throw MoveRefused::because('A page goes under neither itself nor one of its descendants.');
            }

            $ancestor = null === $ancestor->parentId() ? null : $this->access->repository->find($ancestor->parentId());
        }
    }

    /**
     * Every page under the page, at any depth, one depth at a time: one read of the store per depth.
     *
     * @return list<Page>
     */
    private function descendants(Page $page): array
    {
        $found = [];
        $level = [$page->id()];

        for ($depth = 0; [] !== $level && $depth <= Levels::MAX_DEPTH; ++$depth) {
            $children = $this->access->repository->childrenOf($page->wiki(), $level, self::MAX_SUBTREE + 1 - \count($found));
            array_push($found, ...$children);

            if (\count($found) > self::MAX_SUBTREE) {
                throw MoveRefused::because(\sprintf('A page moves with at most %d descendants.', self::MAX_SUBTREE));
            }

            $level = array_map(static fn (Page $child): string => $child->id(), $children);
        }

        return $found;
    }

    /**
     * @param list<Page> $siblings
     */
    private function indexBeside(array $siblings, ?string $before, ?string $after): int
    {
        $anchor = $before ?? $after;

        if (null === $anchor) {
            return \count($siblings);
        }

        foreach ($siblings as $index => $sibling) {
            if ($sibling->id() === $anchor) {
                return null === $before ? $index + 1 : $index;
            }
        }

        throw MoveRefused::because('The sibling named is not under the parent the page goes to.');
    }
}
