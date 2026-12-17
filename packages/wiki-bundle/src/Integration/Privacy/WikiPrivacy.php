<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Integration\Privacy;

use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\WikiBundle\Application\WikiMaintenance;
use Phil\WikiBundle\Domain\Exception\InvalidWiki;
use Phil\WikiBundle\Domain\Model\Revision;

/**
 * The wiki's part of an erasure request, the data subject being the member: their revisions are given to the stand-in,
 * and the pages keep their contents. What a revision says of a person is erased revision by revision, by
 * `Pages::eraseRevision()` naming the request. A subject that cannot be a member — an email address, an empty string —
 * has nothing here. Run twice, it reports the same.
 */
final readonly class WikiPrivacy implements PersonalDataEraser
{
    public const string MODULE = 'wiki';

    public function __construct(
        private WikiMaintenance $maintenance,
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
            $this->maintenance->forgetMember($subject->value);
        } catch (InvalidWiki) {
            // Not a member identifier: the wiki never kept anything under it.
        }

        return ErasureReport::of(self::MODULE, [Revision::TABLE.'.author' => ErasureEffect::Pseudonymised]);
    }
}
