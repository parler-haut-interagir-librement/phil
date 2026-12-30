<?php

declare(strict_types=1);

namespace Phil\WaitlistBundle\Integration\Privacy;

use DateTimeInterface;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\WaitlistBundle\Application\Waitlists;
use Phil\WaitlistBundle\Domain\Contract\ParticipantEntries;
use Phil\WaitlistBundle\Domain\Model\Entry;

/**
 * The waiting lists' part of an access or erasure request, the data subject being the participant: the export gives
 * each entry with what it waits for and the offer it holds or held; the erasure takes the participant out of the lists,
 * as they would have left them, so that the places offered to them go to the next in line, then deletes their entries.
 * Run twice, it reports the same.
 */
final readonly class WaitlistPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'waitlist';

    public function __construct(
        private ParticipantEntries $entries,
        private Waitlists $waitlists,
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
        $entries = array_map(static fn (Entry $entry): array => [
            'subject_type' => $entry->waitlist()->subjectType(),
            'subject_id' => $entry->waitlist()->subjectId(),
            'places' => $entry->places(),
            'status' => $entry->status()->value,
            'joined_at' => $entry->createdAt()->format(DateTimeInterface::ATOM),
            'offered_at' => $entry->offeredAt()?->format(DateTimeInterface::ATOM),
            'offer_expires_at' => $entry->offerExpiresAt()?->format(DateTimeInterface::ATOM),
            'ended_at' => $entry->endedAt()?->format(DateTimeInterface::ATOM),
        ], $this->entries->ofParticipant($subject->value));

        return [] === $entries ? [] : ['entries' => $entries];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $entries = $this->entries->ofParticipant($subject->value);

        foreach ($entries as $entry) {
            if ($entry->status()->isLive()) {
                $this->waitlists->leave($entry->id);
            }
        }

        $this->entries->remove($entries);

        return ErasureReport::of(self::MODULE, [Entry::TABLE => ErasureEffect::Deleted]);
    }
}
