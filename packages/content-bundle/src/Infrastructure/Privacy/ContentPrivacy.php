<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Privacy;

use Override;
use Phil\ContentBundle\Application\Editing\AuthorPrivacy;
use Phil\ContentBundle\Domain\Draft\WorkingCopy;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The contents' part of an access or erasure request, the data subject being an author by their user identifier: the
 * export gives their autosaves and named drafts, the erasure deletes the first and takes their name off the second. Run
 * twice, it reports the same.
 */
final readonly class ContentPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'content';

    public function __construct(
        private AuthorPrivacy $authors,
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
        return array_filter($this->authors->export($subject->value), static fn (array $copies): bool => [] !== $copies);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->authors->forget($subject->value);

        return ErasureReport::of(self::MODULE, [
            WorkingCopy::TABLE => ErasureEffect::Deleted,
            WorkingCopy::TABLE.'.author' => ErasureEffect::Redacted,
        ]);
    }
}
