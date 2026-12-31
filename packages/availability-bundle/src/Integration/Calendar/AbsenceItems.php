<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Integration\Calendar;

use DateTimeImmutable;
use Override;
use Phil\AvailabilityBundle\Domain\Repository\AbsenceRepository;
use Phil\AvailabilityBundle\Infrastructure\Http\Pages;
use Phil\CalendarBundle\Application\View\Item;
use Phil\CalendarBundle\Application\View\ItemSource;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The absences in the views of `phil/calendar-bundle`: the name of the resource and nothing else, neither a reason nor a
 * note.
 */
final readonly class AbsenceItems implements ItemSource
{
    public const string SOURCE = 'absence';

    /** The most absences in one view. */
    private const int LIMIT = 1000;

    public function __construct(
        private AbsenceRepository $absences,
        private TranslatorInterface $translator,
    ) {
    }

    #[Override]
    public function items(DateTimeImmutable $from, DateTimeImmutable $until): array
    {
        $zone = $from->getTimezone();
        $items = [];

        foreach ($this->absences->between($from, $until, self::LIMIT) as $absence) {
            $interval = $absence->interval();
            $name = $absence->resource()->name();
            $items[] = new Item(
                self::SOURCE.':'.$absence->id()->toString(),
                $this->translator->trans('calendar.title', ['name' => $name], Pages::DOMAIN),
                $interval->start->setTimezone($zone),
                $interval->end->setTimezone($zone),
                false,
                self::SOURCE,
                tags: [$name],
            );
        }

        return $items;
    }
}
