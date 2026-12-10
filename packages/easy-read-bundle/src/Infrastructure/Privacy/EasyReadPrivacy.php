<?php

declare(strict_types=1);

namespace Phil\EasyReadBundle\Infrastructure\Privacy;

use Override;
use Phil\EasyRead\EasyRead;
use Phil\EasyRead\Exception\InvalidVersion;
use Phil\EasyRead\Identifier;
use Phil\EasyRead\Version;
use Phil\EasyReadBundle\Infrastructure\Doctrine\EasyReadTables;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The simpler versions' part of an access or erasure request of phil/privacy-bundle, the data subject being the
 * member's identifier.
 *
 * The export gives the versions the member wrote, revised, reviewed in their current round or withdrew, as
 * `Version::toArray()` gives them, the other members they name left out. The erasure takes the member's name off the
 * versions and their reviews: the versions stay, since their text belongs to the content item they simplify. Running
 * it again finds nothing more and reports the same.
 */
final readonly class EasyReadPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'easy_read';

    public function __construct(
        private EasyRead $easyRead,
        private string $prefix = EasyReadTables::DEFAULT_PREFIX,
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
        $member = $this->member($subject);

        if (null === $member) {
            return [];
        }

        $versions = array_map(static fn (Version $version): array => self::ownPart($version, $member), $this->easyRead->exportOf($member));

        return [] === $versions ? [] : ['versions' => $versions];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $member = $this->member($subject);

        if (null !== $member) {
            $this->easyRead->forgetMember($member);
        }

        $versions = EasyReadTables::versions($this->prefix);

        return ErasureReport::of(self::MODULE, [
            $versions.'.author' => ErasureEffect::Redacted,
            $versions.'.revised_by' => ErasureEffect::Redacted,
            $versions.'.withdrawn_by' => ErasureEffect::Redacted,
            EasyReadTables::reviews($this->prefix).'.reviewer' => ErasureEffect::Redacted,
        ]);
    }

    /**
     * A version as the export gives it: the member's identifier where they stand, null where another member does.
     *
     * @return array<string, mixed>
     */
    private static function ownPart(Version $version, string $member): array
    {
        $exported = $version->toArray();

        foreach (['author', 'revised_by', 'withdrawn_by'] as $field) {
            $exported[$field] = $member === $exported[$field] ? $member : null;
        }

        foreach ($exported['reviews'] as $position => $review) {
            $exported['reviews'][$position]['reviewer'] = $member === $review['reviewer'] ? $member : null;
        }

        return $exported;
    }

    /**
     * The member a subject names, or null for an identifier no member can have.
     */
    private function member(DataSubject $subject): ?string
    {
        try {
            return Identifier::member($subject->value);
        } catch (InvalidVersion) {
            return null;
        }
    }
}
