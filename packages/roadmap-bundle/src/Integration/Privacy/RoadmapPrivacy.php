<?php

declare(strict_types=1);

namespace Phil\RoadmapBundle\Integration\Privacy;

use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\RoadmapBundle\Application\RoadmapMaintenance;
use Phil\RoadmapBundle\Domain\Exception\InvalidRoadmapItem;
use Phil\RoadmapBundle\Domain\Model\IdeaLink;
use Phil\RoadmapBundle\Domain\Model\RoadmapItem;

/**
 * The roadmap's part of an erasure request, the data subject being the member: the items they created and the links
 * they made stay, given to the stand-in. A subject that cannot be a member, such as an email address, has nothing here.
 * Run twice, it reports the same.
 */
final readonly class RoadmapPrivacy implements PersonalDataEraser
{
    public const string MODULE = 'roadmap';

    public function __construct(
        private RoadmapMaintenance $maintenance,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        try {
            $this->maintenance->forget($subject->value);
        } catch (InvalidRoadmapItem) {
            // Not a member identifier: nothing was ever kept under it.
        }

        return ErasureReport::of(self::MODULE, [
            RoadmapItem::TABLE.'.created_by' => ErasureEffect::Pseudonymised,
            IdeaLink::TABLE.'.linked_by' => ErasureEffect::Pseudonymised,
        ]);
    }
}
