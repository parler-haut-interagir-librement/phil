<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Infrastructure\Privacy;

use Override;
use Phil\GalleryBundle\Application\GalleryMaintenance;
use Phil\GalleryBundle\Domain\Exception\InvalidGallery;
use Phil\GalleryBundle\Domain\Model\Album;
use Phil\GalleryBundle\Domain\Model\Photo;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The gallery's part of an access or erasure request, the data subject being the member: the export gives their albums
 * and the photos they contributed; the erasure removes the photos still waiting, forgets who added the others and gives
 * the albums to the stand-in. The files are phil/media-bundle's. A subject that cannot be a member has nothing here.
 * Run twice, it reports the same.
 */
final readonly class GalleryPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'gallery';

    public function __construct(
        private GalleryMaintenance $maintenance,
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
        } catch (InvalidGallery) {
            return [];
        }

        return array_filter($data, static fn (array $rows): bool => [] !== $rows);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        try {
            $this->maintenance->forgetMember($subject->value);
        } catch (InvalidGallery) {
            // Not a member identifier: the bundle never kept anything under it.
        }

        return ErasureReport::of(self::MODULE, [
            Photo::TABLE => ErasureEffect::Deleted,
            Photo::TABLE.'.contributor' => ErasureEffect::Redacted,
            Album::TABLE.'.owner' => ErasureEffect::Pseudonymised,
        ]);
    }
}
