<?php

declare(strict_types=1);

namespace Phil\WorkshopsBundle\Integration\Privacy;

use DateTimeInterface;
use Override;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;
use Phil\WorkshopsBundle\Application\Workshops;
use Phil\WorkshopsBundle\Domain\Contract\ParticipantRegistrations;
use Phil\WorkshopsBundle\Domain\Model\Registration;
use Psr\Clock\ClockInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The workshops' part of an access or erasure request, the data subject being the participant: the export gives each
 * registration with its workshop and its session; the erasure cancels those of the sessions to come, as the participant
 * would have, so that the seats go to someone else, then replaces the participant by a random pseudonym on all of
 * them, which keeps the attendance of past sessions. Run twice, it reports the same.
 */
final readonly class WorkshopsPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'workshops';

    public function __construct(
        private ParticipantRegistrations $registrations,
        private Workshops $workshops,
        private ClockInterface $clock,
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
        $registrations = array_map(static fn (Registration $registration): array => [
            'workshop' => $registration->session()->workshop()->title(),
            'starts_at' => $registration->session()->span()->start->format(DateTimeInterface::ATOM),
            'ends_at' => $registration->session()->span()->end->format(DateTimeInterface::ATOM),
            'seats' => $registration->seats(),
            'status' => $registration->status()->value,
            'registered_at' => $registration->createdAt()->format(DateTimeInterface::ATOM),
            'cancelled_at' => $registration->cancelledAt()?->format(DateTimeInterface::ATOM),
        ], $this->registrations->ofParticipant($subject->value));

        return [] === $registrations ? [] : ['registrations' => $registrations];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $registrations = $this->registrations->ofParticipant($subject->value);
        $now = $this->clock->now();
        $pseudonym = 'erased-'.Uuid::v4()->toRfc4122();

        foreach ($registrations as $registration) {
            if ($registration->status()->isLive() && $registration->session()->span()->start > $now) {
                $this->workshops->cancel($registration->id);
            }

            $registration->pseudonymise($pseudonym);
        }

        $this->registrations->saveAll($registrations);

        return ErasureReport::of(self::MODULE, [Registration::TABLE => ErasureEffect::Pseudonymised]);
    }
}
