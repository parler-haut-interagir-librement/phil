<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application;

use DateTimeImmutable;
use Phil\BookmarksBundle\Application\Contract\TargetLinksInterface;
use Phil\BookmarksBundle\Application\Netscape\ExportOmissions;
use Phil\BookmarksBundle\Application\Netscape\ImportPreview;
use Phil\BookmarksBundle\Application\Netscape\ImportRow;
use Phil\BookmarksBundle\Application\Netscape\ImportStatus;
use Phil\BookmarksBundle\Application\Netscape\NetscapeEntry;
use Phil\BookmarksBundle\Application\Netscape\NetscapeReader;
use Phil\BookmarksBundle\Application\Netscape\NetscapeWriter;
use Phil\BookmarksBundle\Domain\Contract\BookmarkRepositoryInterface;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Phil\BookmarksBundle\Domain\Exception\LimitReached;
use Phil\BookmarksBundle\Domain\Identifier;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\ValueObject\Target;

/**
 * A member's bookmarks to and from the Netscape bookmark files of browsers: a preview of what an import does, the
 * import itself, and the export. A folder becomes a list, its path joined by " / "; the note, the title and the date of
 * each link are kept, its tags are not. Every bookmark imported is private, whatever the file says, and no list is
 * shared by an import.
 */
final readonly class BookmarkFiles
{
    public const string FOLDER_SEPARATOR = ' / ';

    public function __construct(
        private Bookmarks $bookmarks,
        private BookmarkLists $lists,
        private BookmarkRepositoryInterface $repository,
        private TargetLinksInterface $links,
        private NetscapeReader $reader = new NetscapeReader(),
        private NetscapeWriter $writer = new NetscapeWriter(),
    ) {
    }

    /**
     * What importing the file would do, without writing anything.
     *
     * @throws InvalidBookmark when the file is too large or holds too many links
     */
    public function preview(string $member, string $html): ImportPreview
    {
        $member = Identifier::member($member);
        $entries = $this->reader->read($html);
        $targets = array_map(fn (NetscapeEntry $entry): ?Target => $this->links->targetOf($entry->url), $entries);
        $kept = $this->kept($member, array_filter($targets));
        $lists = [];

        foreach ($this->lists->lists($member) as $list) {
            $lists[$list->nameKey()] = $list->name();
        }

        $seen = [];
        $rows = [];
        $newLists = [];

        foreach ($entries as $index => $entry) {
            $target = $targets[$index];
            $status = match (true) {
                null === $target => ImportStatus::Unlinked,
                isset($seen[$target->key()]) => ImportStatus::Repeated,
                isset($kept[$target->key()]) => ImportStatus::Kept,
                !$this->bookmarks->allows($member, $target) => ImportStatus::Refused,
                default => ImportStatus::New,
            };

            if ($target instanceof Target) {
                $seen[$target->key()] = $target;
            }

            $list = $this->listOf($entry);

            if (ImportStatus::New === $status && null !== $list) {
                $key = Identifier::nameKey($list);

                if (!isset($lists[$key])) {
                    $lists[$key] = $list;
                    $newLists[] = $list;
                }

                $list = $lists[$key];
            }

            $rows[] = new ImportRow(
                $entry,
                $status,
                $target,
                Identifier::label('' === $entry->title ? $entry->url : $entry->title),
                Identifier::note(mb_substr($entry->note, 0, Identifier::MAX_NOTE_LENGTH)),
                $list,
                mb_strlen($entry->note) > Identifier::MAX_NOTE_LENGTH,
            );
        }

        return new ImportPreview($rows, $newLists);
    }

    /**
     * Imports the file: bookmarks the links of the preview marked new, in the order of the file, with their date when
     * it is past, and creates the lists of their folders. Nothing is written when the bookmarks or the lists would
     * pass the member's limits.
     *
     * @throws InvalidBookmark when the file is too large or holds too many links
     * @throws LimitReached    when the member would keep more bookmarks or lists than allowed
     */
    public function import(string $member, string $html): ImportPreview
    {
        $member = Identifier::member($member);
        $preview = $this->preview($member, $html);
        $existing = $this->lists->lists($member);

        if ($this->bookmarks->count($member) + $preview->count(ImportStatus::New) > $this->bookmarks->limit()) {
            throw LimitReached::bookmarks($this->bookmarks->limit());
        }

        if (\count($existing) + \count($preview->newLists) > $this->lists->limit()) {
            throw LimitReached::lists($this->lists->limit());
        }

        $listIds = [];

        foreach ($existing as $list) {
            $listIds[$list->nameKey()] = $list->id();
        }

        foreach ($preview->newLists as $name) {
            $listIds[Identifier::nameKey($name)] = $this->lists->create($member, $name)->id();
        }

        foreach ($preview->rows as $row) {
            if (ImportStatus::New !== $row->status || !$row->target instanceof Target) {
                continue;
            }

            // In one write: a subscriber of BookmarkAdded that fails stops the import, and the import run again leaves the
            // bookmarks already kept as they are.
            $this->bookmarks->add($member, $row->target, $row->label, $row->entry->addedAt, $row->note, null === $row->list ? null : $listIds[Identifier::nameKey($row->list)]);
        }

        return $preview;
    }

    /**
     * The member's bookmarks as a Netscape file: each list as a folder, by name, then the bookmarks in no list, each the
     * oldest first, with its note and its date, marked private. A target without an address is left out, and so are the
     * reminders: `omissions()` says which.
     */
    public function export(string $member, string $title = 'Bookmarks'): string
    {
        $member = Identifier::member($member);
        $names = [];
        $filed = [];

        foreach ($this->repository->lists($member) as $list) {
            $names[$list->id()] = $list->name();
            $filed[$list->id()] = [];
        }

        $loose = [];

        foreach ($this->repository->allOf($member) as $bookmark) {
            $url = $this->links->urlOf($bookmark->target());

            if (null === $url) {
                continue;
            }

            $listId = $bookmark->listId() ?? '';
            $entry = new NetscapeEntry($url, $bookmark->label(), $bookmark->note(), isset($names[$listId]) ? [$names[$listId]] : [], $bookmark->createdAt(), true);

            if (isset($names[$listId])) {
                $filed[$listId][] = $entry;
            } else {
                $loose[] = $entry;
            }
        }

        return $this->writer->write([...array_merge(...array_values($filed)), ...$loose], $title);
    }

    /** What the file of `export()` leaves out, to tell the member before they rely on it. */
    public function omissions(string $member): ExportOmissions
    {
        $withoutAddress = [];
        $withoutReminder = [];

        foreach ($this->repository->allOf(Identifier::member($member)) as $bookmark) {
            if (null === $this->links->urlOf($bookmark->target())) {
                $withoutAddress[] = $bookmark;
            } elseif ($bookmark->remindAt() instanceof DateTimeImmutable) {
                $withoutReminder[] = $bookmark;
            }
        }

        return new ExportOmissions($withoutAddress, $withoutReminder);
    }

    /**
     * The targets among these that the member keeps already, by key.
     *
     * @param array<int, Target> $targets
     *
     * @return array<string, Bookmark>
     */
    private function kept(string $member, array $targets): array
    {
        $kept = [];

        foreach (array_chunk($targets, Identifier::MAX_AMONG) as $chunk) {
            $kept += $this->bookmarks->among($member, $chunk);
        }

        return $kept;
    }

    private function listOf(NetscapeEntry $entry): ?string
    {
        if ([] === $entry->folders) {
            return null;
        }

        return Identifier::listName(mb_substr(implode(self::FOLDER_SEPARATOR, $entry->folders), 0, Identifier::MAX_LIST_NAME_LENGTH));
    }
}
