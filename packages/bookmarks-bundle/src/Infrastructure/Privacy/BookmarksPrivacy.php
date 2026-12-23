<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Infrastructure\Privacy;

use Override;
use Phil\BookmarksBundle\Application\BookmarkMaintenance;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;
use Phil\BookmarksBundle\Domain\Model\Bookmark;
use Phil\BookmarksBundle\Domain\Model\BookmarkList;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The bookmarks' part of an access or erasure request, the data subject being the member: the export gives their lists
 * and their bookmarks; the erasure deletes both. A subject that cannot be a member has nothing here. Run twice, it
 * reports the same.
 */
final readonly class BookmarksPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'bookmarks';

    public function __construct(
        private BookmarkMaintenance $maintenance,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        try {
            $data = $this->maintenance->export($subject->value);
        } catch (InvalidBookmark) {
            return [];
        }

        return array_filter($data, static fn (array $rows): bool => [] !== $rows);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        try {
            $this->maintenance->forget($subject->value);
        } catch (InvalidBookmark) {
            // Not a member identifier: the bundle never kept anything under it.
        }

        return ErasureReport::of(self::MODULE, [
            Bookmark::TABLE => ErasureEffect::Deleted,
            BookmarkList::TABLE => ErasureEffect::Deleted,
        ]);
    }
}
