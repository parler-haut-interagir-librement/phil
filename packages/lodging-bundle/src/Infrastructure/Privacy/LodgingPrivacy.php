<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Infrastructure\Privacy;

use Override;
use Phil\LodgingBundle\Application\Contract\LodgingStore;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The lodging's part of an access or erasure request of phil/privacy-bundle, the data subject being the guest's
 * identifier. The export gives each stay — nights, needs, the guests asked for, the rooms preferred — and the bed
 * given; it never says who asked for the guest. The erasure removes the guest's stays and beds in every event; running
 * it again finds nothing more and reports the same.
 */
final readonly class LodgingPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'lodging';

    /**
     * @param list<string> $tables the tables of the store, named in the erasure report
     */
    public function __construct(
        private LodgingStore $store,
        private array $tables,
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
        $beds = $this->store->assignmentsOf($subject->value);
        $stays = array_map(static function (Stay $stay) use ($beds): array {
            $bed = array_find($beds, static fn (BedAssignment $assignment): bool => $assignment->event === $stay->event);

            return [
                'event' => $stay->event,
                'arrival' => $stay->dates->arrivalDate(),
                'departure' => $stay->dates->departureDate(),
                'needs' => array_map(static fn (LodgingNeed $need): string => $need->value, $stay->needs),
                'roommates_asked' => $stay->roommates,
                'preferred_rooms' => $stay->preferences,
                'bed' => $bed instanceof BedAssignment ? ['room' => $bed->room, 'bed' => $bed->bed] : null,
            ];
        }, $this->store->staysOf($subject->value));

        return [] === $stays ? [] : ['stays' => $stays];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->store->forget($subject->value);

        return ErasureReport::of(self::MODULE, array_fill_keys($this->tables, ErasureEffect::Deleted));
    }
}
