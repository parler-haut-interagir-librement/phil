<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Integration\EditLock;

use Override;
use Phil\EditLockBundle\Application\BlockStore;
use Phil\EditLockBundle\Domain\ValueObject\Fence;
use Phil\EditLockBundle\Domain\ValueObject\Holder;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\WikiBundle\Application\Pages;

/**
 * The block store of phil/edit-lock-bundle for the pages of a wiki: each block a writer saves, or removes, under its
 * lease is written into the latest revision of the page as an autosave — the writer's own latest revision amended
 * within the window, a new revision otherwise. The resources of the wiki are named by a prefix and the page identifier,
 * `wiki-page:01JKP…`; any other resource goes to the store of the application, when it names one.
 *
 * The bundle calls the store within the claim that checked the lease; with the Doctrine store of the leases, the wiki
 * keeps its tables on the same connection, so that the write is part of that claim's transaction.
 */
final readonly class WikiBlockStore implements BlockStore
{
    public const string PREFIX = 'wiki-page:';

    public function __construct(
        private Pages $pages,
        private string $prefix = self::PREFIX,
        private ?BlockStore $next = null,
    ) {
    }

    /** The resource of a page, for the leases and the controller of phil/edit-lock-bundle. */
    public function resource(string $pageId): string
    {
        return $this->prefix.$pageId;
    }

    #[Override]
    public function save(string $resource, Block $block, string $list, ?string $after, Holder $holder, Fence $fence): void
    {
        $pageId = $this->pageId($resource);

        if (null === $pageId) {
            $this->next?->save($resource, $block, $list, $after, $holder, $fence);

            return;
        }

        $this->pages->autosave($pageId, $holder->id, static fn (Document $content): Document => BlockPlacement::put($content, $block, $list, $after));
    }

    #[Override]
    public function remove(string $resource, string $blockId, Holder $holder, Fence $fence): void
    {
        $pageId = $this->pageId($resource);

        if (null === $pageId) {
            $this->next?->remove($resource, $blockId, $holder, $fence);

            return;
        }

        $this->pages->autosave($pageId, $holder->id, static fn (Document $content): Document => BlockPlacement::remove($content, $blockId));
    }

    #[Override]
    public function descendants(string $resource, string $blockId): array
    {
        $pageId = $this->pageId($resource);

        if (null === $pageId) {
            return $this->next?->descendants($resource, $blockId) ?? [];
        }

        return $this->pages->nestedBlocks($pageId, $blockId);
    }

    private function pageId(string $resource): ?string
    {
        return str_starts_with($resource, $this->prefix) ? substr($resource, \strlen($this->prefix)) : null;
    }
}
