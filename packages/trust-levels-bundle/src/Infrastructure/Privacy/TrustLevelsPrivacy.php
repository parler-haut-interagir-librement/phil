<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\TrustLevels\Exception\TrustLevelsExceptionInterface;
use Phil\TrustLevels\Identifier;
use Phil\TrustLevels\Pin;
use Phil\TrustLevels\PseudonymRecord;
use Phil\TrustLevels\TrustState;
use Phil\TrustLevelsBundle\Application\Contract\MemberLocksInterface;
use Phil\TrustLevelsBundle\Application\NoMemberLocks;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\DbalPseudonymStore;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\DbalTrustStore;
use Phil\TrustLevelsBundle\Infrastructure\Doctrine\TrustTables;

/**
 * The trust levels' part of an access or erasure request of phil/privacy-bundle, the data subject being the member's
 * identifier.
 *
 * The export gives where the member stands — level, since when, the grace running, the pin set by hand with its reason
 * but not who set it —, the pins they set on others without naming those members, and the pseudonyms they wear. The
 * erasure, under the member's lock so that no evaluation writes the row back, deletes their row and the records of
 * their pseudonyms, and the pins they set name `[erased]`. A pseudonym does not outlive the erasure: the content
 * posted under it stays with its own module, and no moderator can unmask it any more. Running it again finds nothing
 * more and reports the same.
 */
final readonly class TrustLevelsPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'trust_levels';

    public function __construct(
        private DbalTrustStore $levels,
        private DbalPseudonymStore $pseudonyms,
        private MemberLocksInterface $locks = new NoMemberLocks(),
        private string $prefix = TrustTables::DEFAULT_PREFIX,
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

        $state = $this->levels->find($member);

        return array_filter([
            'level' => $state instanceof TrustState ? [
                'level' => $state->level,
                'since' => $state->since->format(DateTimeInterface::ATOM),
                'failing_since' => $state->failingSince?->format(DateTimeInterface::ATOM),
                'pin' => $state->pin instanceof Pin ? $this->pin($state->pin) : null,
            ] : [],
            'pins_set' => array_map($this->pin(...), $this->levels->pinsSetBy($member)),
            'pseudonyms' => array_map(static fn (PseudonymRecord $record): array => [
                'context' => $record->context,
                'handle' => $record->handle,
                'since' => $record->since->format(DateTimeInterface::ATOM),
            ], $this->pseudonyms->of($member)),
        ], static fn (array $part): bool => [] !== $part);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $member = $this->member($subject);

        if (null !== $member) {
            $this->locks->synchronized($member, function () use ($member): void {
                $this->levels->forget($member);
                $this->pseudonyms->forget($member);
            });
        }

        $members = TrustTables::members($this->prefix);

        return ErasureReport::of(self::MODULE, [
            $members => ErasureEffect::Deleted,
            $members.'.pin_by' => ErasureEffect::Redacted,
            TrustTables::pseudonyms($this->prefix) => ErasureEffect::Deleted,
        ]);
    }

    /**
     * A pin as the export gives it: never who set it.
     *
     * @return array{kind: string, level: string, reason: string, at: string}
     */
    private function pin(Pin $pin): array
    {
        return ['kind' => $pin->kind->value, 'level' => $pin->level, 'reason' => $pin->reason, 'at' => $pin->at->format(DateTimeInterface::ATOM)];
    }

    /**
     * The member a subject names, or null for an identifier no member can have.
     */
    private function member(DataSubject $subject): ?string
    {
        try {
            return Identifier::member($subject->value);
        } catch (TrustLevelsExceptionInterface) {
            return null;
        }
    }
}
