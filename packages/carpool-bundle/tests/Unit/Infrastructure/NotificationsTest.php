<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\CarpoolBundle\Domain\Contract\CarpoolRepository;
use Phil\CarpoolBundle\Domain\Enum\Direction;
use Phil\CarpoolBundle\Domain\Event\RideCancelled;
use Phil\CarpoolBundle\Domain\Event\RideChanged;
use Phil\CarpoolBundle\Domain\Event\SeatAccepted;
use Phil\CarpoolBundle\Domain\Event\SeatDeclined;
use Phil\CarpoolBundle\Domain\Event\SeatProposed;
use Phil\CarpoolBundle\Domain\Event\SeatRequested;
use Phil\CarpoolBundle\Domain\Event\SeatWithdrawn;
use Phil\CarpoolBundle\Infrastructure\Notifications\CarpoolNotifier;
use Phil\CarpoolBundle\Infrastructure\Notifications\CarpoolSubjects;
use Phil\CarpoolBundle\Tests\Unit\Fixture\SentNotifications;
use Phil\CarpoolBundle\Tests\Unit\Fixture\World;
use Phil\NotificationsBundle\Application\Handler\SendNotificationHandler;
use Phil\NotificationsBundle\Application\Message\SendNotification;
use Phil\NotificationsBundle\Application\Notifications;
use Phil\NotificationsBundle\Application\NotificationType;
use Phil\NotificationsBundle\Application\NotificationTypes;
use Phil\NotificationsBundle\Application\ResolvedSubject;
use Phil\NotificationsBundle\Domain\ValueObject\SubjectReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\Loader\PhpFileLoader as RoutesLoader;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;

#[CoversClass(CarpoolNotifier::class)]
#[CoversClass(CarpoolSubjects::class)]
final class NotificationsTest extends TestCase
{
    private SentNotifications $bus;

    #[Override]
    protected function setUp(): void
    {
        $this->bus = new SentNotifications();
    }

    /**
     * @param array<string, string|null> $types
     */
    private function notifier(array $types, string ...$declared): CarpoolNotifier
    {
        $known = new NotificationTypes(...array_map(static fn (string $type): NotificationType => new NotificationType($type), array_values($declared)));
        // The handler never runs: the bus keeps the message.
        $handler = new ReflectionClass(SendNotificationHandler::class)->newInstanceWithoutConstructor();

        return new CarpoolNotifier(new Notifications($known, $handler, $this->bus), $known, $types);
    }

    /**
     * @return iterable<string, array{string, SeatRequested|SeatProposed|SeatAccepted|SeatDeclined|SeatWithdrawn|RideChanged|RideCancelled, list<string>, string}>
     */
    public static function events(): iterable
    {
        yield 'a request' => ['seat_requested', new SeatRequested('spring', 'ride', 'request', 'driver'), ['driver'], 'carpool_ride:ride'];
        yield 'a proposal' => ['seat_proposed', new SeatProposed('spring', 'ride', 'request', 'ada'), ['ada'], 'carpool_ride:ride'];
        yield 'an acceptance' => ['seat_accepted', new SeatAccepted('spring', 'ride', 'request', 'ada'), ['ada'], 'carpool_ride:ride'];
        yield 'a refusal' => ['seat_declined', new SeatDeclined('spring', 'ride', 'request', 'ada', false), ['ada'], 'carpool_ride:ride'];
        yield 'a withdrawal' => ['seat_withdrawn', new SeatWithdrawn('spring', 'ride', 'request', 'driver', true), ['driver'], 'carpool_ride:ride'];
        yield 'a change' => ['ride_changed', new RideChanged('spring', 'ride', ['ada', 'bob']), ['ada', 'bob'], 'carpool_ride:ride'];
        yield 'a cancellation' => ['ride_cancelled', new RideCancelled('spring', 'ride', 'driver', ['ada', 'bob']), ['ada', 'bob'], 'carpool_event:spring'];
    }

    /**
     * @param list<string> $recipients
     */
    #[DataProvider('events')]
    public function testWhoIsToldOfWhat(string $key, SeatRequested|SeatProposed|SeatAccepted|SeatDeclined|SeatWithdrawn|RideChanged|RideCancelled $event, array $recipients, string $subject): void
    {
        $notifier = $this->notifier([$key => 'site.told'], 'site.told');
        $notifier($event);
        $notifier($event);

        self::assertSame($event::class, CarpoolNotifier::EVENTS[$key]);
        [$first, $second] = $this->bus->sent;
        self::assertSame(['site.told', $recipients, $subject, ['event' => 'spring'], null], [$first->type, $first->recipients, $first->subjectType.':'.$first->subjectId, $first->data, $first->actor]);
        self::assertNotNull($first->dedupeKey);
        self::assertNotSame($first->dedupeKey, $second->dedupeKey, 'none is a duplicate of another');
    }

    public function testNothingIsSentWithoutATypeNorAPassenger(): void
    {
        $event = new SeatRequested('spring', 'ride', 'request', 'driver');
        $this->notifier(['seat_requested' => null], 'site.told')($event);
        $this->notifier([], 'site.told')($event);
        $this->notifier(['seat_requested' => 'site.unknown'], 'site.told')($event);
        $this->notifier(['ride_changed' => 'site.told'], 'site.told')(new RideChanged('spring', 'ride', []));

        self::assertSame([], $this->bus->sent);
    }

    public function testASeatGivenAgainAfterARefusalUndoneIsTold(): void
    {
        $notifier = $this->notifier(['seat_accepted' => 'site.accepted', 'seat_declined' => 'site.declined'], 'site.accepted', 'site.declined');
        $world = new World();
        $world->event();

        $request = $world->accepted($world->ride(), 'ada');
        $world->seats->decline($request->id, 'driver');
        $world->seats->reconsider($request->id, 'driver');
        $world->seats->accept($request->id, 'driver');

        foreach ($world->dispatcher->events as $event) {
            if ($event instanceof SeatAccepted || $event instanceof SeatDeclined) {
                $notifier($event);
            }
        }

        self::assertSame(['site.accepted', 'site.declined', 'site.accepted'], array_map(static fn (SendNotification $one): string => $one->type, $this->bus->sent));
        self::assertCount(3, array_unique(array_map(static fn (SendNotification $one): ?string => $one->dedupeKey, $this->bus->sent)));
    }

    private function subjects(World $world, ?RouteCollection $routes): CarpoolSubjects
    {
        $root = \dirname(__DIR__, 3);
        $translator = new Translator('en');
        $translator->addLoader('php', new PhpFileLoader());

        foreach (['en', 'fr'] as $locale) {
            $translator->addResource('php', $root.'/translations/phil_carpool.'.$locale.'.php', $locale, 'phil_carpool');
        }

        return new CarpoolSubjects($world->repository, $translator, $routes instanceof RouteCollection ? new UrlGenerator($routes, new RequestContext(host: 'example.org', scheme: 'https')) : null);
    }

    public function testARideIsNamedByItsNeighbourhood(): void
    {
        $world = new World();
        $world->event();

        $there = $world->ride();
        $back = $world->ride(direction: Direction::FromEvent);
        $subjects = $this->subjects($world, new RoutesLoader(new FileLocator(\dirname(__DIR__, 3).'/config'))->load('routes.php'));

        self::assertEquals(new ResolvedSubject('Ride from Rosemont to Spring Days', 'https://example.org/spring/rides/'.$there->id), $subjects->resolve(new SubjectReference('carpool_ride', $there->id), 'en'));
        self::assertSame('Ride back from Spring Days to Rosemont', $subjects->resolve(new SubjectReference('carpool_ride', $back->id), null)?->label);
        self::assertStringStartsWith('Trajet', (string) $subjects->resolve(new SubjectReference('carpool_ride', $there->id), 'fr')?->label);
        self::assertEquals(new ResolvedSubject('Spring Days', 'https://example.org/spring'), $subjects->resolve(new SubjectReference('carpool_event', 'spring'), 'en'));
        self::assertNull($subjects->resolve(new SubjectReference('carpool_event', 'autumn'), 'en'));
        self::assertNull($subjects->resolve(new SubjectReference('carpool_ride', 'gone'), 'en'));
        self::assertNull($subjects->resolve(new SubjectReference('comment', $there->id), 'en'));

        foreach ([null, new RouteCollection()] as $routes) {
            self::assertNull($this->subjects($world, $routes)->resolve(new SubjectReference('carpool_ride', $there->id), 'en')?->url);
            self::assertNull($this->subjects($world, $routes)->resolve(new SubjectReference('carpool_event', 'spring'), 'en')?->url);
        }
    }

    public function testARideWithoutItsEventHasNoName(): void
    {
        $world = new World();
        $world->event();

        $repository = self::createStub(CarpoolRepository::class);
        $repository->method('ride')->willReturn($world->ride());

        self::assertNull(new CarpoolSubjects($repository, new Translator('en'))->resolve(new SubjectReference(CarpoolNotifier::RIDE, 'ride'), 'en'));
    }
}
