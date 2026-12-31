<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Integration\Privacy;

use DateTimeInterface;
use Override;
use Phil\Availability\CalendarDays;
use Phil\AvailabilityBundle\Application\Contract\ResourcePeople;
use Phil\AvailabilityBundle\Domain\Model\StoredAbsence;
use Phil\AvailabilityBundle\Domain\Model\StoredDate;
use Phil\AvailabilityBundle\Domain\Repository\AbsenceRepository;
use Phil\AvailabilityBundle\Domain\Repository\DateRepository;
use Phil\AvailabilityBundle\Domain\Repository\ProfileRepository;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The bundle's part of an access or erasure request. The export gives the resources a person is, their absences with both
 * notes, and their special dates. The erasure removes the absences, forwards nobody to these resources any more, and last
 * the link to the person, so that it can be run again after a failure. The resources, their special dates and their
 * reservations stay: `phil/reservation-bundle` keeps them, under the name they have.
 */
final readonly class AvailabilityPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'availability';

    public function __construct(
        private ResourcePeople $people,
        private AbsenceRepository $absences,
        private DateRepository $dates,
        private ProfileRepository $profiles,
        private string $prefix,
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
        $resources = $this->people->resourcesOf($subject->value);
        $dates = [];

        foreach ($resources as $resource) {
            $dates = [...$dates, ...array_map($this->date(...), $this->dates->between($resource, CalendarDays::FIRST, CalendarDays::LAST))];
        }

        return array_filter([
            'resources' => $resources,
            'absences' => array_map($this->absence(...), $this->absences->of($resources)),
            'special_dates' => $dates,
        ], static fn (array $records): bool => [] !== $records);
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->absences->forget($this->people->resourcesOf($subject->value));
        $profiles = $this->profiles->linkedTo($subject->value);

        foreach ($profiles as $profile) {
            $profile->linkTo(null);
        }

        $this->profiles->save(...$profiles);

        return ErasureReport::of(self::MODULE, [
            $this->prefix.'absence' => ErasureEffect::Deleted,
            $this->prefix.'resource' => ErasureEffect::Redacted,
            $this->prefix.'date' => ErasureEffect::Survives,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function absence(StoredAbsence $absence): array
    {
        return [
            'id' => $absence->id()->toString(),
            'resource' => $absence->resource()->id,
            'starts_at' => $absence->interval()->start->format(DateTimeInterface::ATOM),
            'ends_at' => $absence->interval()->end->format(DateTimeInterface::ATOM),
            'reason' => $absence->reason()->value,
            'shows_reason' => $absence->showsReason(),
            'public_note' => $absence->publicNote(),
            'private_note' => $absence->privateNote(),
            'forward_to' => $absence->forwardTo()?->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function date(StoredDate $date): array
    {
        return ['resource' => $date->resource()->id, 'day' => $date->day(), 'hours' => $date->toException()->hours];
    }
}
