<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Tests\Functional;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Phil\Availability\CalendarDays;
use Phil\AvailabilityBundle\Application\Absences;
use Phil\AvailabilityBundle\Domain\Model\ResourceProfile;
use Phil\AvailabilityBundle\Domain\Repository\ProfileRepository;
use Phil\AvailabilityBundle\Tests\Functional\App\RecordedEvents;
use Phil\AvailabilityBundle\Tests\Functional\App\TestKernel;
use Phil\Reservation\Interval;
use Phil\ReservationBundle\Application\Reservations;
use Phil\ReservationBundle\Domain\Contract\ResourceRepository;
use Phil\ReservationBundle\Domain\Model\BookableResource;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The application of the tests, with Ana and Bob, each the resource of the account of the same name.
 */
abstract class AvailabilityTestCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected BookableResource $ana;

    protected BookableResource $bob;

    #[Override]
    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    #[Override]
    protected function setUp(): void
    {
        $this->client = self::createClient(['environment' => $this->environment()]);
        $this->client->disableReboot();

        $kernel = self::$kernel;
        self::assertInstanceOf(TestKernel::class, $kernel);
        $kernel->resetDatabase();
        $this->ana = $this->resource('Ana', 'ana');
        $this->bob = $this->resource('Bob', 'bob');
    }

    /**
     * The environment of the kernel, which chooses its database.
     */
    protected function environment(): string
    {
        return 'test';
    }

    protected function resource(string $name, ?string $person): BookableResource
    {
        $resource = BookableResource::create($name, 1, 'America/Toronto');
        $this->service(ResourceRepository::class)->save($resource);
        $profile = new ResourceProfile($resource);
        $profile->linkTo($person);
        $profile->follow(['quebec']);
        $this->service(ProfileRepository::class)->save($profile);

        return $resource;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function service(string $class, ?string $id = null): object
    {
        $service = self::getContainer()->get($id ?? $class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    protected function absences(): Absences
    {
        return $this->service(Absences::class);
    }

    protected function reservations(): Reservations
    {
        return $this->service(Reservations::class);
    }

    protected function events(): RecordedEvents
    {
        return $this->service(RecordedEvents::class);
    }

    protected function clock(): MockClock
    {
        return $this->service(MockClock::class, 'clock');
    }

    /**
     * Forgets the entities read, as another request would.
     */
    protected function forget(): void
    {
        $this->service(EntityManagerInterface::class)->clear();
    }

    protected function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone('America/Toronto'));
    }

    protected function days(string $first, string $last): Interval
    {
        return CalendarDays::interval($first, $last, new DateTimeZone('America/Toronto'));
    }
}
