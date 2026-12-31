<?php

declare(strict_types=1);

/*
 * One request of the races of the integration tests, in its own process and on its own connection: it prints `ready`,
 * waits for the delay in microseconds it reads on its input, does what is asked, and prints what became of it.
 *
 *     php request.php <environment> absence|book|change|feed|forward <subject> [<absence>|<resource>]
 */
use Phil\Availability\CalendarDays;
use Phil\Availability\Holidays\FeedState;
use Phil\Availability\Holidays\Holiday;
use Phil\Availability\Holidays\HolidayFeed;
use Phil\Availability\OverlapAlert;
use Phil\AvailabilityBundle\Application\AbsenceDraft;
use Phil\AvailabilityBundle\Application\Absences;
use Phil\AvailabilityBundle\Application\Contract\FeedStates;
use Phil\AvailabilityBundle\Application\Exception\AbsenceConflict;
use Phil\AvailabilityBundle\Domain\ValueObject\AbsenceId;
use Phil\AvailabilityBundle\Tests\Functional\App\TestKernel;
use Phil\ReservationBundle\Application\Exception\ReservationRefused;
use Phil\ReservationBundle\Application\Reservations;
use Psr\Container\ContainerInterface;

$package = dirname(__DIR__, 2);
$autoload = array_find([$package.'/../../vendor/autoload.php', $package.'/vendor/autoload.php'], static fn (string $file): bool => is_file($file));
$arguments = array_values(array_filter((array) ($_SERVER['argv'] ?? []), is_string(...)));

if (null === $autoload || count($arguments) < 4) {
    fwrite(\STDERR, "Usage: php request.php <environment> absence|book|change|feed|forward <subject> [<absence>|<resource>]\n");

    exit(2);
}

require $autoload;

[, $environment, $action, $subject] = $arguments;
$kernel = new TestKernel($environment, true);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');
assert($container instanceof ContainerInterface);
$absences = $container->get(Absences::class);
$reservations = $container->get(Reservations::class);
$states = $container->get(FeedStates::class);
assert($absences instanceof Absences && $reservations instanceof Reservations && $states instanceof FeedStates);

$zone = new DateTimeZone('America/Toronto');
$draft = new AbsenceDraft($subject, CalendarDays::interval('2027-03-08', 'change' === $action ? '2027-03-13' : '2027-03-12', $zone), forwardTo: 'forward' === $action ? $arguments[4] : null);

$save = static function (string $feed) use ($states): string {
    $states->save(FeedState::of(new HolidayFeed($feed, 'https://calendar.example/'))->succeeded([new Holiday('national', 'Fête nationale', '2027-06-24')], new DateTimeImmutable()));

    return 'saved';
};

echo "ready\n";
usleep((int) fgets(\STDIN));

try {
    echo match ($action) {
        'absence', 'forward' => trim('recorded '.implode(' ', $absences->record($draft)->alert?->bookingIds() ?? [])),
        'book' => 'booked '.$reservations->book($subject, new DateTimeImmutable('2027-03-10 10:00', $zone), new DateTimeImmutable('2027-03-10 11:00', $zone))->id,
        'change' => $absences->change(AbsenceId::fromString($arguments[4]), $draft, 1)->alert instanceof OverlapAlert ? 'overlapped' : 'changed',
        'feed' => $save($subject),
        default => 'unknown',
    };
} catch (ReservationRefused) {
    echo 'refused';
} catch (AbsenceConflict) {
    echo 'conflict';
}
