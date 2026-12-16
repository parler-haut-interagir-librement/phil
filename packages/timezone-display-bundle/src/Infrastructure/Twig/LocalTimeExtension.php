<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplayBundle\Infrastructure\Twig;

use DateTimeInterface;
use DateTimeZone;
use Phil\TimezoneDisplay\Attendance;
use Phil\TimezoneDisplay\DisplayedTime;
use Phil\TimezoneDisplay\EventTime;
use Phil\TimezoneDisplay\LocalTimeFormatter;
use Phil\TimezoneDisplay\ReportedTimeZone;
use Phil\TimezoneDisplayBundle\Application\Exception\InvalidTimeArgument;
use Phil\TimezoneDisplayBundle\Application\VisitorTimeZone;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;

/**
 * The Twig functions that write a time in the visitor's zone, in the locale of the request.
 *
 * - `phil_local_time(instant)`: a `<time>` element the `local-time` controller rewrites in the browser's zone.
 * - `phil_event_time(instant, zone, attendance = 'in-person')`: the time of an event; in person, the venue's time,
 *   then the visitor's when its offset differs.
 * - `phil_displayed_time(instant, zone = null, attendance = 'online')`: the parts of either, for a template of the
 *   application's own.
 * - `phil_time_zone(zone = null)`: the IANA name of the zone the server writes in, the account's first.
 *
 * A zone is a `DateTimeZone` or an IANA name; an attendance is an `Attendance` or its value.
 */
final readonly class LocalTimeExtension
{
    public const string TEMPLATE = '@PhilTimezoneDisplay/time.html.twig';

    public function __construct(
        private VisitorTimeZone $zones,
        private LocalTimeFormatter $formatter,
        private RequestStack $requests,
        private string $defaultLocale,
    ) {
    }

    #[AsTwigFunction(name: 'phil_time_zone')]
    public function timeZone(DateTimeZone|string|null $zone = null): string
    {
        return $this->zones->resolve($this->zone($zone))->getName();
    }

    #[AsTwigFunction(name: 'phil_displayed_time')]
    public function displayedTime(DateTimeInterface $instant, DateTimeZone|string|null $zone = null, Attendance|string $attendance = Attendance::Online): DisplayedTime
    {
        $event = $this->zone($zone);
        $visitor = $this->zones->resolve($event);
        $locale = $this->requests->getCurrentRequest()?->getLocale() ?? $this->defaultLocale;

        return $this->formatter->formatEvent(new EventTime($instant, $event ?? $visitor, $this->attendance($attendance)), $visitor, $locale);
    }

    #[AsTwigFunction(name: 'phil_local_time', needsEnvironment: true, isSafe: ['html'])]
    public function localTime(Environment $twig, DateTimeInterface $instant): string
    {
        return $this->render($twig, $this->displayedTime($instant), false);
    }

    #[AsTwigFunction(name: 'phil_event_time', needsEnvironment: true, isSafe: ['html'])]
    public function eventTime(Environment $twig, DateTimeInterface $instant, DateTimeZone|string $zone, Attendance|string $attendance = Attendance::InPerson): string
    {
        $attendance = $this->attendance($attendance);

        return $this->render($twig, $this->displayedTime($instant, $zone, $attendance), Attendance::InPerson === $attendance);
    }

    private function render(Environment $twig, DisplayedTime $time, bool $inPerson): string
    {
        return $twig->render(self::TEMPLATE, ['time' => $time, 'in_person' => $inPerson, 'controller' => LocalTimeFormatter::CONTROLLER]);
    }

    private function zone(DateTimeZone|string|null $zone): ?DateTimeZone
    {
        if (!\is_string($zone)) {
            return $zone;
        }

        return ReportedTimeZone::parse($zone) ?? throw InvalidTimeArgument::zone($zone);
    }

    private function attendance(Attendance|string $attendance): Attendance
    {
        if (!\is_string($attendance)) {
            return $attendance;
        }

        return Attendance::tryFrom($attendance) ?? throw InvalidTimeArgument::attendance($attendance);
    }
}
