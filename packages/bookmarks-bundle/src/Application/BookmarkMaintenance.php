<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application;

use Phil\BookmarksBundle\Domain\Contract\BookmarkRepositoryInterface;
use Phil\BookmarksBundle\Domain\Identifier;
use Phil\BookmarksBundle\Domain\ValueObject\Target;
use Psr\Clock\ClockInterface;

/**
 * What the application tells the bookmarks of its targets — removed, renamed —, and what the member's privacy rights
 * ask of them: their export for an access request, their erasure.
 */
final readonly class BookmarkMaintenance
{
    public function __construct(
        private BookmarkRepositoryInterface $repository,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Marks every bookmark of the target removed, keeping the first date: they stay, and say the content was removed.
     * Returns how many were marked.
     */
    public function targetRemoved(Target $target): int
    {
        return $this->repository->markTargetRemoved($target, $this->clock->now());
    }

    /**
     * Gives every bookmark of the target the target's new title. Returns how many changed.
     */
    public function targetRelabelled(Target $target, string $label): int
    {
        return $this->repository->relabelTarget($target, Identifier::label($label));
    }

    /**
     * Everything the bundle keeps of the member, for an access request: their lists and bookmarks, without the shared
     * links, which only exist as hashes.
     *
     * @return array{lists: list<array{name: string, shared_at: ?string, created_at: string}>, bookmarks: list<array{target_type: string, target_id: string, label: string, note: string, list: ?string, remind_at: ?string, reminded_at: ?string, target_removed_at: ?string, created_at: string}>}
     */
    public function export(string $member): array
    {
        $member = Identifier::member($member);
        $names = [];
        $lists = [];

        foreach ($this->repository->lists($member) as $list) {
            $names[$list->id()] = $list->name();
            $lists[] = ['name' => $list->name(), 'shared_at' => $list->sharedAt()?->format(\DATE_ATOM), 'created_at' => $list->createdAt()->format(\DATE_ATOM)];
        }

        $bookmarks = [];

        foreach ($this->repository->allOf($member) as $bookmark) {
            $target = $bookmark->target();
            $bookmarks[] = [
                'target_type' => $target->type,
                'target_id' => $target->id,
                'label' => $bookmark->label(),
                'note' => $bookmark->note(),
                'list' => $names[$bookmark->listId() ?? ''] ?? null,
                'remind_at' => $bookmark->remindAt()?->format(\DATE_ATOM),
                'reminded_at' => $bookmark->remindedAt()?->format(\DATE_ATOM),
                'target_removed_at' => $bookmark->targetRemovedAt()?->format(\DATE_ATOM),
                'created_at' => $bookmark->createdAt()->format(\DATE_ATOM),
            ];
        }

        return ['lists' => $lists, 'bookmarks' => $bookmarks];
    }

    /**
     * Erases every bookmark and every list of the member. Returns how many bookmarks went.
     */
    public function forget(string $member): int
    {
        return $this->repository->forget(Identifier::member($member));
    }
}
