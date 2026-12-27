<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\WikiBundle\Domain\Contract\WikiRepositoryInterface;
use Phil\WikiBundle\Domain\Model\Category;
use Phil\WikiBundle\Domain\Model\Link;
use Phil\WikiBundle\Domain\Model\Page;
use Phil\WikiBundle\Domain\Model\Redirect;
use Phil\WikiBundle\Domain\Model\Revision;
use Phil\WikiBundle\Domain\ValueObject\WantedPage;

/**
 * A store that remembers each call it receives and passes it to another store: what a service asked of the store,
 * which a store holding the very objects it was given — the one in memory — cannot tell from what it did to them.
 */
final class RecordingRepository implements WikiRepositoryInterface
{
    /** @var list<array{string, list<mixed>}> */
    private array $calls = [];

    /** Run once, before the work of the next transaction: another save that comes first. */
    public ?Closure $overtaking = null;

    public function __construct(private readonly WikiRepositoryInterface $inner)
    {
    }

    /**
     * The calls of a method since the start, or since the last reset, each as its arguments.
     *
     * @return list<list<mixed>>
     */
    public function calls(string $method): array
    {
        $arguments = [];

        foreach ($this->calls as [$name, $args]) {
            if ($name === $method) {
                $arguments[] = $args;
            }
        }

        return $arguments;
    }

    /**
     * The identifiers of the pages saved by the calls of `save()`.
     *
     * @return list<string>
     */
    public function savedPages(): array
    {
        return array_map(static fn (array $args): string => $args[0] instanceof Page ? $args[0]->id() : '', $this->calls('save'));
    }

    public function reset(): void
    {
        $this->calls = [];
    }

    #[Override]
    public function transactional(callable $work): mixed
    {
        $overtaking = $this->overtaking;
        $this->overtaking = null;

        if ($overtaking instanceof Closure) {
            $overtaking();
        }

        return $this->inner->transactional($work);
    }

    #[Override]
    public function find(string $id): ?Page
    {
        return $this->inner->find($id);
    }

    #[Override]
    public function findBySlug(string $wiki, string $slug): ?Page
    {
        return $this->inner->findBySlug($wiki, $slug);
    }

    #[Override]
    public function save(Page $page): void
    {
        $this->calls[] = ['save', [$page]];
        $this->inner->save($page);
    }

    #[Override]
    public function remove(Page $page): void
    {
        $this->calls[] = ['remove', [$page]];
        $this->inner->remove($page);
    }

    #[Override]
    public function children(string $wiki, ?string $parentId, int $limit): array
    {
        return $this->inner->children($wiki, $parentId, $limit);
    }

    #[Override]
    public function childrenOf(string $wiki, array $parentIds, int $limit): array
    {
        $this->calls[] = ['childrenOf', [$wiki, $parentIds, $limit]];

        return $this->inner->childrenOf($wiki, $parentIds, $limit);
    }

    #[Override]
    public function countChildren(string $wiki, ?string $parentId): int
    {
        return $this->inner->countChildren($wiki, $parentId);
    }

    #[Override]
    public function recent(string $wiki, int $limit, int $offset): array
    {
        $this->calls[] = ['recent', [$wiki, $limit, $offset]];

        return $this->inner->recent($wiki, $limit, $offset);
    }

    #[Override]
    public function titles(string $wiki, int $limit): array
    {
        $this->calls[] = ['titles', [$wiki, $limit]];

        return $this->inner->titles($wiki, $limit);
    }

    #[Override]
    public function existingSlugs(string $wiki, array $slugs): array
    {
        $this->calls[] = ['existingSlugs', [$wiki, $slugs]];

        return $this->inner->existingSlugs($wiki, $slugs);
    }

    #[Override]
    public function orphans(string $wiki, int $limit, int $offset): array
    {
        $this->calls[] = ['orphans', [$wiki, $limit, $offset]];

        return $this->inner->orphans($wiki, $limit, $offset);
    }

    /**
     * @return list<WantedPage>
     */
    #[Override]
    public function wanted(string $wiki, array $sourceIds, int $limit, int $offset): array
    {
        $this->calls[] = ['wanted', [$wiki, $sourceIds, $limit, $offset]];

        return $this->inner->wanted($wiki, $sourceIds, $limit, $offset);
    }

    #[Override]
    public function wantedSources(string $wiki, int $limit, int $offset): array
    {
        $this->calls[] = ['wantedSources', [$wiki, $limit, $offset]];

        return $this->inner->wantedSources($wiki, $limit, $offset);
    }

    #[Override]
    public function bySlug(string $wiki, int $limit): array
    {
        $this->calls[] = ['bySlug', [$wiki, $limit]];

        return $this->inner->bySlug($wiki, $limit);
    }

    #[Override]
    public function revision(string $pageId, int $number): ?Revision
    {
        return $this->inner->revision($pageId, $number);
    }

    #[Override]
    public function saveRevision(Revision $revision): void
    {
        $this->calls[] = ['saveRevision', [$revision]];
        $this->inner->saveRevision($revision);
    }

    #[Override]
    public function history(string $pageId, int $limit, int $offset): array
    {
        $this->calls[] = ['history', [$pageId, $limit, $offset]];

        return $this->inner->history($pageId, $limit, $offset);
    }

    #[Override]
    public function reassign(string $author, string $replacement): int
    {
        return $this->inner->reassign($author, $replacement);
    }

    /**
     * @param list<Link> $links
     */
    #[Override]
    public function replaceLinks(string $pageId, array $links): void
    {
        $this->calls[] = ['replaceLinks', [$pageId, $links]];
        $this->inner->replaceLinks($pageId, $links);
    }

    #[Override]
    public function linksFrom(string $pageId): array
    {
        return $this->inner->linksFrom($pageId);
    }

    #[Override]
    public function linking(string $wiki, array $slugs, int $limit, int $offset): array
    {
        $this->calls[] = ['linking', [$wiki, $slugs, $limit, $offset]];

        return $this->inner->linking($wiki, $slugs, $limit, $offset);
    }

    #[Override]
    public function redirect(string $wiki, string $slug): ?Redirect
    {
        return $this->inner->redirect($wiki, $slug);
    }

    #[Override]
    public function saveRedirect(Redirect $redirect): void
    {
        $this->inner->saveRedirect($redirect);
    }

    #[Override]
    public function removeRedirect(Redirect $redirect): void
    {
        $this->inner->removeRedirect($redirect);
    }

    #[Override]
    public function redirectsTo(string $pageId): array
    {
        return $this->inner->redirectsTo($pageId);
    }

    /**
     * @param list<Category> $categories
     */
    #[Override]
    public function replaceCategories(string $pageId, array $categories): void
    {
        $this->inner->replaceCategories($pageId, $categories);
    }

    #[Override]
    public function categoriesOf(string $pageId): array
    {
        return $this->inner->categoriesOf($pageId);
    }

    #[Override]
    public function inCategory(string $wiki, string $key, int $limit, int $offset): array
    {
        $this->calls[] = ['inCategory', [$wiki, $key, $limit, $offset]];

        return $this->inner->inCategory($wiki, $key, $limit, $offset);
    }
}
