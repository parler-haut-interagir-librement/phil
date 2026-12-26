<?php

declare(strict_types=1);

/*
 * One racer of ServerTestCase: connects to the server, waits until the starting file exists, does one thing, and prints
 * what came of it: what it did, the reason of a refusal, "refused" when the time is taken, or "conflict" when another
 * process wrote the same row first.
 */

use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Tools\DsnParser;
use Doctrine\ORM\OptimisticLockException;
use Phil\BookingBundle\Application\Exception\GuestRefused;
use Phil\BookingBundle\Tests\Fixture\World;
use Phil\ReservationBundle\Application\Exception\ReservationRefused;

// The monorepo's, or that of the package installed alone.
foreach ([dirname(__DIR__, 4).'/vendor/autoload.php', dirname(__DIR__, 2).'/vendor/autoload.php'] as $autoload) {
    if (is_file($autoload)) {
        require $autoload;

        break;
    }
}

$arguments = is_array($_SERVER['argv'] ?? null) ? array_map(static fn (mixed $argument): string => is_string($argument) ? $argument : '', array_values($_SERVER['argv'])) : [];
[, $url, $action, $target, $start, $barrier] = [...$arguments, '', '', '', '', '', ''];
$connection = DriverManager::getConnection(new DsnParser(['mysql' => 'pdo_mysql', 'postgresql' => 'pdo_pgsql', 'postgres' => 'pdo_pgsql'])->parse($url));
$connection->getServerVersion();
$world = new World($connection, create: false);
$bookings = $world->bookings;
$guest = World::guest();

$deadline = microtime(true) + 10.0;

while (!file_exists($barrier) && microtime(true) < $deadline) {
    usleep(500);
}

try {
    switch ($action) {
        case 'book':
            $bookings->book($target, World::at($start), $guest);
            echo "booked\n";

            break;
        case 'link':
            $bookings->book('private', World::at($start), $guest, link: $target);
            echo "booked\n";

            break;
        case 'accept':
            $bookings->accept($target, World::at($start), $guest);
            echo "booked\n";

            break;
        case 'package':
            $bookings->book('consultation', World::at($start), $guest, holder: 'user-1', package: $target);
            echo "booked\n";

            break;
        case 'sell':
            $world->packages->sell('user-1', 2, World::dollars('60.00'), reference: $target);
            echo "sold\n";

            break;
        case 'paid':
            echo $bookings->depositPaid($target) ? "paid\n" : "not_paid\n";

            break;
        case 'cancel':
            $bookings->cancel($target);
            echo "cancelled\n";

            break;
        default:
            throw new InvalidArgumentException($action);
    }
} catch (GuestRefused $refused) {
    echo $refused->reason, "\n";
} catch (ReservationRefused) {
    echo "refused\n";
} catch (OptimisticLockException|UniqueConstraintViolationException) {
    echo "conflict\n";
}
