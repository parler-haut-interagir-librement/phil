<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Phil\ProfilesBundle\Application\ProfilePages;
use Phil\ProfilesBundle\Domain\ValueObject\FieldDefinitions;
use Phil\ProfilesBundle\Infrastructure\Access\OpenProfileAccess;
use Phil\ProfilesBundle\Infrastructure\Memory\InMemoryProfileRepository;
use Phil\RateLimit\RateLimitGuard;
use Phil\SpeakersBundle\Application\AttendeeMessages;
use Phil\SpeakersBundle\Application\AvailabilityPlanner;
use Phil\SpeakersBundle\Application\Contract\AttendeeDirectory;
use Phil\SpeakersBundle\Application\Contract\AttendeeIdentity;
use Phil\SpeakersBundle\Application\Contract\MemberProfiles;
use Phil\SpeakersBundle\Application\Contract\SlideInspector;
use Phil\SpeakersBundle\Application\Contract\SlideStorage;
use Phil\SpeakersBundle\Application\Feedbacks;
use Phil\SpeakersBundle\Application\Message\AnnounceToAttendees;
use Phil\SpeakersBundle\Application\Message\SendRequestedLinks;
use Phil\SpeakersBundle\Application\Message\SendSpeakerLink;
use Phil\SpeakersBundle\Application\Message\SendToAttendee;
use Phil\SpeakersBundle\Application\SpeakerEvents;
use Phil\SpeakersBundle\Application\SpeakerLinks;
use Phil\SpeakersBundle\Application\SpeakerPages;
use Phil\SpeakersBundle\Application\Speakers;
use Phil\SpeakersBundle\Application\SpeakerSpace;
use Phil\SpeakersBundle\Application\Talks;
use Phil\SpeakersBundle\Application\TalkSlides;
use Phil\SpeakersBundle\Domain\Contract\FeedbackRepository;
use Phil\SpeakersBundle\Domain\Contract\MessageRepository;
use Phil\SpeakersBundle\Domain\Contract\ParticipationRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerEventRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerRepository;
use Phil\SpeakersBundle\Domain\Contract\TalkRepository;
use Phil\SpeakersBundle\Domain\ValueObject\SpeakerProfile;
use Phil\SpeakersBundle\Infrastructure\DependencyInjection\OptionalServicesPass;
use Phil\SpeakersBundle\Infrastructure\DependencyInjection\SpeakersServices;
use Phil\SpeakersBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineTalkRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\InvitationSchemaListener;
use Phil\SpeakersBundle\Infrastructure\Http\FeedbackController;
use Phil\SpeakersBundle\Infrastructure\Http\LinkRequestController;
use Phil\SpeakersBundle\Infrastructure\Http\SpeakerPageController;
use Phil\SpeakersBundle\Infrastructure\Http\SpeakerSpaceController;
use Phil\SpeakersBundle\Infrastructure\Mailer\SpeakerMail;
use Phil\SpeakersBundle\Infrastructure\Messenger\AnnounceToAttendeesHandler;
use Phil\SpeakersBundle\Infrastructure\Messenger\SendRequestedLinksHandler;
use Phil\SpeakersBundle\Infrastructure\Messenger\SendSpeakerLinkHandler;
use Phil\SpeakersBundle\Infrastructure\Messenger\SendToAttendeeHandler;
use Phil\SpeakersBundle\Infrastructure\Privacy\SpeakersPrivacy;
use Phil\SpeakersBundle\Infrastructure\Profiles\PublicProfiles;
use Phil\SpeakersBundle\Infrastructure\Security\SignedInAttendee;
use Phil\SpeakersBundle\Infrastructure\Storage\FilesystemSlideStorage;
use Phil\SpeakersBundle\PhilSpeakersBundle;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Bus;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Mailbox;
use Phil\SpeakersBundle\Tests\Unit\Fixture\Registrations;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Mime\Address;
use Symfony\Component\Translation\Translator;

#[CoversClass(PhilSpeakersBundle::class)]
#[CoversClass(SpeakersServices::class)]
#[CoversClass(OptionalServicesPass::class)]
final class PhilSpeakersBundleTest extends TestCase
{
    private const array EVERYTHING = [
        'links' => ['keys' => [World::KEY], 'page' => 'https://example.org/speakers/space'],
        'feedback' => ['key' => World::KEY],
        'attendees' => 'app.registrations',
    ];

    private const array SERVICES = [
        'messenger.default_bus' => Bus::class,
        'mailer.mailer' => Mailbox::class,
        'translator' => Translator::class,
        'twig' => Definition::class,
        'ux.twig_component.component_renderer' => Definition::class,
        ProfilePages::class => ProfilePages::class,
    ];

    /**
     * What a service of the application is asked for, and works.
     */
    public function testTheServicesOfAnApplicationThatHasEverything(): void
    {
        $container = $this->container([self::EVERYTHING], self::SERVICES);
        $container->compile(true);

        foreach ([Speakers::class, SpeakerEvents::class, Talks::class, TalkSlides::class, AvailabilityPlanner::class, SpeakerPages::class, AttendeeMessages::class, Feedbacks::class, SpeakerLinks::class, SpeakerSpace::class, SpeakerRepository::class, SpeakerEventRepository::class, ParticipationRepository::class, TalkRepository::class, FeedbackRepository::class, MessageRepository::class] as $service) {
            self::assertInstanceOf($service, $container->get($service));
        }

        $world = new World($this->service($container, Connection::class, 'doctrine.dbal.default_connection'));
        $world->createSchema();

        $event = $this->service($container, SpeakerEvents::class)->save('spring', 'Spring', 'UTC', World::moment('2027-04-10'), World::moment('2027-04-11'));
        $ana = $this->service($container, Speakers::class)->create(new SpeakerProfile('Ana'));
        $this->service($container, SpeakerEvents::class)->invite($event->id, $ana->id);
        $issued = $this->service($container, SpeakerLinks::class)->issue('spring', $ana->id);

        self::assertStringStartsWith('https://example.org/speakers/space?token=', $issued->url->toString());
        self::assertSame('2027-07-10', $issued->invitation->expiresAt->format('Y-m-d'));
        self::assertSame('Ana', $this->service($container, SpeakerSpace::class)->view($issued->token)?->profile->name);
        $this->service($container, SpeakerLinks::class)->send('spring', $ana->id);
        self::assertCount(1, $this->service($container, Bus::class, 'messenger.default_bus')->messages);
        self::assertTrue($this->service($container, AttendeeMessages::class)->areOn());
    }

    /**
     * Each service is built with a value for every parameter of its class.
     */
    public function testEachServiceIsGivenWhatItsClassAsks(): void
    {
        $container = $this->container([self::EVERYTHING], self::SERVICES);
        $checked = 0;

        foreach ($container->getDefinitions() as $id => $definition) {
            if (str_starts_with($id, 'Phil\SpeakersBundle\\')) {
                self::assertSame($id, $definition->getClass());
                self::assertCount(method_exists($id, '__construct') ? new ReflectionMethod($id, '__construct')->getNumberOfParameters() : 0, $definition->getArguments(), $id);
                ++$checked;
            }
        }

        self::assertSame(31, $checked);
    }

    public function testTheTagsOfTheServices(): void
    {
        $container = $this->container([self::EVERYTHING], self::SERVICES);

        self::assertSame([['event' => 'loadClassMetadata']], $container->getDefinition(BinaryKeysListener::class)->getTag('doctrine.event_listener'));
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'default']], $container->getDefinition(InvitationSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertTrue($container->getDefinition(SpeakersPrivacy::class)->isAutoconfigured());

        foreach ([SpeakerSpaceController::class, SpeakerPageController::class, FeedbackController::class, LinkRequestController::class] as $controller) {
            self::assertTrue($container->getDefinition($controller)->hasTag('controller.service_arguments'));
            self::assertTrue($container->getDefinition($controller)->isPublic());
        }

        foreach ([SendSpeakerLinkHandler::class => SendSpeakerLink::class, SendRequestedLinksHandler::class => SendRequestedLinks::class, AnnounceToAttendeesHandler::class => AnnounceToAttendees::class, SendToAttendeeHandler::class => SendToAttendee::class] as $handler => $message) {
            self::assertSame([['handles' => $message]], $container->getDefinition($handler)->getTag('messenger.message_handler'));
        }
    }

    public function testTheConfigurationReachesTheServices(): void
    {
        $container = $this->container([[
            'entity_manager' => 'people',
            'connection' => 'links',
            'layout' => 'base.html.twig',
            'links' => ['keys' => [World::KEY, strrev(World::KEY)], 'page' => 'https://example.org/space', 'parameter' => 't', 'lifetime' => 'P1Y2M3W4DT5H6M7S'],
            'slides' => ['directory' => '/slides', 'max_bytes' => 1048576, 'per_talk' => 100, 'inspector' => 'app.inspector'],
            'feedback' => ['key' => World::KEY, 'window' => 'PT36H'],
            'messages' => ['per_talk' => 0],
            'mailer' => ['from' => 'The team <team@example.org>'],
            'attendees' => 'app.registrations',
            'attendee_identity' => 'app.identity',
            'member_profiles' => 'app.profiles',
            'privacy' => ['account_kind' => 'member'],
        ]], self::SERVICES);

        self::assertEquals([new Reference('doctrine.orm.people_entity_manager')], $container->getDefinition(DoctrineTalkRepository::class)->getArguments());
        self::assertEquals([new Reference('doctrine.dbal.links_connection')], $container->getDefinition('phil_speakers.invitation_store')->getArguments());
        self::assertSame([['event' => 'postGenerateSchema', 'connection' => 'links']], $container->getDefinition(InvitationSchemaListener::class)->getTag('doctrine.event_listener'));
        self::assertSame('t', $container->getDefinition('phil_speakers.link_format')->getArgument(1));
        self::assertSame('P1Y2M3W4DT5H6M7S', $container->getDefinition(SpeakerLinks::class)->getArgument(5));
        self::assertSame(['/slides'], $container->getDefinition(FilesystemSlideStorage::class)->getArguments());
        self::assertSame([1048576, 100], \array_slice($container->getDefinition(TalkSlides::class)->getArguments(), 5));
        self::assertSame('PT36H', $container->getDefinition(Feedbacks::class)->getArgument(6));
        self::assertSame(0, $container->getDefinition(AttendeeMessages::class)->getArgument(5));
        self::assertSame('member', $container->getDefinition(SpeakersPrivacy::class)->getArgument(6));
        self::assertSame('member', $container->getDefinition(PublicProfiles::class)->getArgument(1));
        self::assertSame(['app.registrations', 'app.identity', 'app.profiles', 'app.inspector'], array_map(static fn (string $port): string => (string) $container->getAlias($port), [AttendeeDirectory::class, AttendeeIdentity::class, MemberProfiles::class, SlideInspector::class]));
        self::assertFalse($container->hasDefinition(SignedInAttendee::class));

        foreach ([SpeakerSpaceController::class => 5, SpeakerPageController::class => 3, FeedbackController::class => 7, LinkRequestController::class => 5] as $controller => $layout) {
            self::assertSame('base.html.twig', $container->getDefinition($controller)->getArgument($layout));
        }

        $from = $container->getDefinition(SpeakerMail::class)->getArgument(1);
        self::assertInstanceOf(Definition::class, $from);
        self::assertSame([[Address::class, 'create'], ['The team <team@example.org>']], [$from->getFactory(), $from->getArguments()]);
        self::assertSame('%kernel.default_locale%', $container->getDefinition(SpeakerMail::class)->getArgument(2));
    }

    public function testTheApplicationNamesWhoIsAsked(): void
    {
        $container = $this->container([['attendee_identity' => 'app.identity'] + self::EVERYTHING], self::SERVICES);
        self::assertSame('app.identity', (string) $container->getAlias(AttendeeIdentity::class));
    }

    /**
     * An application in development names its page on localhost.
     */
    public function testAPageOnLocalhost(): void
    {
        $container = $this->container([['links' => ['keys' => [World::KEY], 'page' => 'http://localhost:8000/speakers/space']] + self::EVERYTHING], self::SERVICES);
        $container->compile(true);

        $world = new World($this->service($container, Connection::class, 'doctrine.dbal.default_connection'));
        $world->createSchema();
        $world->event();
        self::assertStringStartsWith('http://localhost:8000/speakers/space?token=', $this->service($container, SpeakerLinks::class)->issue('spring', $world->speaker('Ana', 'spring')->id)->url->toString());
    }

    public function testTheDefaults(): void
    {
        $container = $this->container([self::EVERYTHING], self::SERVICES);

        self::assertSame('%kernel.project_dir%/var/speakers/slides', $container->getDefinition(FilesystemSlideStorage::class)->getArgument(0));
        self::assertSame(FilesystemSlideStorage::class, (string) $container->getAlias(SlideStorage::class));
        self::assertSame([52428800, 10], \array_slice($container->getDefinition(TalkSlides::class)->getArguments(), 5));
        self::assertSame(['P90D', 'P30D', 5], [$container->getDefinition(SpeakerLinks::class)->getArgument(5), $container->getDefinition(Feedbacks::class)->getArgument(6), $container->getDefinition(AttendeeMessages::class)->getArgument(5)]);
        self::assertSame(['@PhilSpeakers/layout.html.twig', 'token'], [$container->getDefinition(SpeakerSpaceController::class)->getArgument(5), $container->getDefinition('phil_speakers.link_format')->getArgument(1)]);
        self::assertSame(['user', null], [$container->getDefinition(SpeakersPrivacy::class)->getArgument(6), $container->getDefinition(SpeakerMail::class)->getArgument(1)]);
        self::assertSame([SignedInAttendee::class, PublicProfiles::class], [(string) $container->getAlias(AttendeeIdentity::class), (string) $container->getAlias(MemberProfiles::class)]);
        self::assertFalse($container->hasAlias(SlideInspector::class));
    }

    /**
     * @param array<string, mixed> $config
     * @param list<string>         $absent   what the application does not have
     * @param list<class-string>   $gone     the services left out
     * @param bool                 $sends    whether a link is sent
     * @param bool                 $messages whether speakers write to their attendees
     */
    #[DataProvider('applications')]
    public function testWhatTheApplicationHas(array $config, array $absent, array $gone, bool $sends, bool $messages): void
    {
        $all = [SpeakerSpaceController::class, SpeakerPageController::class, FeedbackController::class, LinkRequestController::class, SendSpeakerLinkHandler::class, SendRequestedLinksHandler::class, AnnounceToAttendeesHandler::class, SendToAttendeeHandler::class, PublicProfiles::class];
        $container = $this->container([$config], array_diff_key(self::SERVICES, array_flip($absent)));
        new OptionalServicesPass()->process($container);

        self::assertSame($gone, array_values(array_filter($all, static fn (string $service): bool => !$container->hasDefinition($service))));
        self::assertSame([$sends, $messages], [
            $container->hasDefinition(SpeakerLinks::class) && null !== $container->getDefinition(SpeakerLinks::class)->getArgument(4),
            null !== $container->getDefinition(AttendeeMessages::class)->getArgument(3),
        ]);
        self::assertSame(!\in_array(PublicProfiles::class, $gone, true), $container->hasAlias(MemberProfiles::class));
        $container->compile(true);
        self::assertInstanceOf(Speakers::class, $container->get(Speakers::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>, list<class-string>, bool, bool}>
     */
    public static function applications(): iterable
    {
        $pages = [SpeakerSpaceController::class, SpeakerPageController::class, FeedbackController::class, LinkRequestController::class];
        $handlers = [SendSpeakerLinkHandler::class, SendRequestedLinksHandler::class, AnnounceToAttendeesHandler::class, SendToAttendeeHandler::class];

        yield 'everything' => [self::EVERYTHING, [], [], true, true];
        yield 'nothing' => [[], array_keys(self::SERVICES), [...$pages, ...$handlers, PublicProfiles::class], false, false];
        yield 'without Twig' => [self::EVERYTHING, ['twig'], $pages, true, true];
        yield 'without the components of Twig' => [self::EVERYTHING, ['ux.twig_component.component_renderer'], $pages, true, true];
        yield 'without the translator' => [self::EVERYTHING, ['translator'], [...$pages, ...$handlers], false, false];
        yield 'without Messenger' => [self::EVERYTHING, ['messenger.default_bus'], [LinkRequestController::class, ...$handlers], false, false];
        yield 'without the Mailer' => [self::EVERYTHING, ['mailer.mailer'], [LinkRequestController::class, ...$handlers], false, false];
        yield 'without the profiles' => [self::EVERYTHING, [ProfilePages::class], [PublicProfiles::class], true, true];
        yield 'without attendees' => [['attendees' => null] + self::EVERYTHING, [], [AnnounceToAttendeesHandler::class, SendToAttendeeHandler::class], true, false];
        yield 'without the key of the links' => [['links' => []] + self::EVERYTHING, [], [SpeakerSpaceController::class, LinkRequestController::class, SendSpeakerLinkHandler::class, SendRequestedLinksHandler::class], false, true];
        yield 'without the key of the feedback' => [['feedback' => []] + self::EVERYTHING, [], [FeedbackController::class], true, true];
    }

    public function testTheLimitsOfTheForms(): void
    {
        self::assertSame([
            [['id' => 'phil_speakers.feedback', 'policy' => 'sliding_window', 'limit' => 20, 'interval' => '10 minutes'], 'cache.app'],
            [['id' => 'phil_speakers.links', 'policy' => 'sliding_window', 'limit' => 30, 'interval' => '1 hour'], 'cache.app'],
            [['id' => 'phil_speakers.links_per_address', 'policy' => 'sliding_window', 'limit' => 3, 'interval' => '1 day'], 'cache.app'],
        ], $this->limits($this->container([self::EVERYTHING], self::SERVICES)));

        $limits = ['cache_pool' => 'app.pool', 'feedback' => ['limit' => 1, 'interval' => '1 minute'], 'links' => ['limit' => 2, 'interval' => '2 minutes'], 'links_per_address' => ['limit' => 1, 'interval' => '3 minutes']];
        self::assertSame([
            [['id' => 'phil_speakers.feedback', 'policy' => 'sliding_window', 'limit' => 1, 'interval' => '1 minute'], 'app.pool'],
            [['id' => 'phil_speakers.links', 'policy' => 'sliding_window', 'limit' => 2, 'interval' => '2 minutes'], 'app.pool'],
            [['id' => 'phil_speakers.links_per_address', 'policy' => 'sliding_window', 'limit' => 1, 'interval' => '3 minutes'], 'app.pool'],
        ], $this->limits($this->container([['rate_limit' => $limits] + self::EVERYTHING], self::SERVICES)));
    }

    /**
     * A pool local to each server is refused in production, when a page counts in it.
     *
     * @param array<string, mixed>                                 $config
     * @param list<string>                                         $absent
     * @param array<string, array{store: string, switch: ?string}> $watched
     */
    #[DataProvider('pools')]
    public function testThePoolOfTheLimits(array $config, array $absent, array $watched): void
    {
        $container = $this->container([$config + self::EVERYTHING], array_diff_key(self::SERVICES, array_flip($absent)));
        new OptionalServicesPass()->process($container);
        self::assertSame($watched, RateLimitGuard::watched($container));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>, array<string, array{store: string, switch: ?string}>}>
     */
    public static function pools(): iterable
    {
        $watched = ['phil_speakers.rate_limit.cache_pool' => ['store' => 'cache.app', 'switch' => null]];

        yield 'everything' => [[], [], $watched];
        yield 'the feedback alone' => [['links' => []], [], $watched];
        yield 'the links alone' => [['feedback' => []], [], $watched];
        yield 'one server' => [['rate_limit' => ['single_server' => true]], [], []];
        yield 'no page' => [[], ['twig'], []];
    }

    /**
     * The guard is there: the pool of the files of one server does not pass in production.
     */
    public function testALocalPoolIsRefusedInProduction(): void
    {
        $container = $this->container([self::EVERYTHING], self::SERVICES);
        $container->setParameter('kernel.environment', 'prod');
        $container->register('cache.app', FilesystemAdapter::class);
        $this->expectExceptionMessageIsOrContains('phil_speakers.rate_limit.cache_pool');
        $container->compile(true);
    }

    /**
     * The profiles of the application stay when the bundle that has them is absent.
     */
    public function testTheProfilesOfTheApplicationStay(): void
    {
        $container = $this->container([['member_profiles' => 'app.profiles']], []);
        new OptionalServicesPass()->process($container);

        self::assertSame('app.profiles', (string) $container->getAlias(MemberProfiles::class));
    }

    /**
     * A directory of attendees given by its interface alone has no handler to send the messages.
     */
    public function testADirectoryGivenByItsInterfaceAloneSendsNothing(): void
    {
        $container = $this->container([['attendees' => null] + self::EVERYTHING], self::SERVICES);
        $container->setAlias(AttendeeDirectory::class, 'app.registrations');
        $container->compile(true);

        self::assertFalse($this->service($container, AttendeeMessages::class)->areOn());
    }

    /**
     * The pass runs before the one of Messenger, which reads the handlers it removes.
     */
    public function testThePassComesBeforeTheOnesOfTheApplication(): void
    {
        $container = new ContainerBuilder();
        $order = [];
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
            }
        });
        new PhilSpeakersBundle()->build($container);

        foreach ($container->getCompilerPassConfig()->getBeforeOptimizationPasses() as $pass) {
            if (!str_starts_with($pass::class, 'Symfony\Component\DependencyInjection\Compiler\\') || str_contains($pass::class, '@anonymous')) {
                $order[] = $pass instanceof OptionalServicesPass ? 'bundle' : 'application';
            }
        }

        self::assertSame(['bundle', 'application', 'application'], $order);
    }

    public function testNothingIsRegisteredWhenTurnedOff(): void
    {
        $container = $this->container([['enabled' => false]], self::SERVICES);
        new OptionalServicesPass()->process($container);

        self::assertFalse($container->getParameter('phil_speakers.enabled'));
        self::assertFalse($container->hasDefinition(Speakers::class));
        self::assertTrue($this->container([[]])->getParameter('phil_speakers.enabled'));
    }

    /**
     * @param array<string, mixed> $config
     */
    #[DataProvider('wrongConfigurations')]
    public function testAWrongConfigurationStopsTheBuild(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains($message);
        $this->container([$config]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function wrongConfigurations(): iterable
    {
        yield 'keys without a page' => [['links' => ['keys' => [World::KEY]]], 'The links need "page", the absolute address of the route phil_speakers_space.'];

        foreach (['', 'P', 'PT', 'P0D', 'PT0S', 'P1', '90 days', 'P1DT', 'P-1D', "P1D\n", 'P1.5D', 90] as $wrong) {
            yield 'a lifetime of '.json_encode($wrong) => [['links' => ['lifetime' => $wrong]], 'The lifetime of a link is an ISO 8601 duration, such as "P90D", longer than nothing;'];
        }

        yield 'a window of nothing' => [['feedback' => ['window' => 'P0D']], 'The window of the feedback is an ISO 8601 duration, such as "P30D", longer than nothing; "P0D" is not.'];
        yield 'files too small' => [['slides' => ['max_bytes' => 1048575]], 'max_bytes'];
        yield 'files too large' => [['slides' => ['max_bytes' => 1073741825]], 'max_bytes'];
        yield 'no slides' => [['slides' => ['per_talk' => 0]], 'per_talk'];
        yield 'too many slides' => [['slides' => ['per_talk' => 101]], 'per_talk'];
        yield 'fewer than no message' => [['messages' => ['per_talk' => -1]], 'per_talk'];
        yield 'too many messages' => [['messages' => ['per_talk' => 101]], 'per_talk'];

        foreach (['entity_manager', 'connection', 'layout'] as $name) {
            yield 'no '.$name => [[$name => ''], $name];
        }

        yield 'no pool' => [['rate_limit' => ['cache_pool' => '']], 'cache_pool'];

        foreach (['feedback', 'links', 'links_per_address'] as $limit) {
            yield 'a limit of nothing for '.$limit => [['rate_limit' => [$limit => ['limit' => 0]]], $limit];
            yield 'no interval for '.$limit => [['rate_limit' => [$limit => ['interval' => '']]], $limit];
            yield 'no limit for '.$limit => [['rate_limit' => [$limit => false]], $limit];
        }

        yield 'no directory' => [['slides' => ['directory' => '']], 'directory'];
        yield 'no kind of account' => [['privacy' => ['account_kind' => '']], 'account_kind'];
    }

    public function testTheBoundsOfTheConfiguration(): void
    {
        $this->container([['slides' => ['max_bytes' => 1048576, 'per_talk' => 1], 'messages' => ['per_talk' => 0]]]);
        $container = $this->container([['slides' => ['max_bytes' => 1073741824, 'per_talk' => 100], 'messages' => ['per_talk' => 100], 'feedback' => ['key' => World::KEY, 'window' => 'P10D'], 'links' => ['keys' => [], 'page' => null]]]);

        self::assertSame([1073741824, 100], \array_slice($container->getDefinition(TalkSlides::class)->getArguments(), 5));
        self::assertSame('P10D', $container->getDefinition(Feedbacks::class)->getArgument(6));
    }

    /**
     * @param list<array<string, mixed>> $configs
     * @param array<string, mixed>       $expected
     */
    #[DataProvider('mappings')]
    public function testTheMappingGoesToTheEntityManager(array $configs, array $expected): void
    {
        $container = $this->builder();
        $doctrine = self::createStub(ExtensionInterface::class);
        $doctrine->method('getAlias')->willReturn('doctrine');
        $container->registerExtension($doctrine);

        $extension = new PhilSpeakersBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $container->registerExtension($extension);

        foreach ($configs as $config) {
            $container->loadFromExtension('phil_speakers', $config);
        }

        $extension->prepend($container);
        self::assertSame([['orm' => $expected]], $container->getExtensionConfig('doctrine'));
    }

    /**
     * @return iterable<string, array{list<array<string, mixed>>, array<string, mixed>}>
     */
    public static function mappings(): iterable
    {
        $mappings = ['mappings' => ['PhilSpeakersBundle' => ['type' => 'attribute', 'is_bundle' => false, 'dir' => \dirname(__DIR__, 2).'/src/Domain/Model', 'prefix' => 'Phil\SpeakersBundle\Domain\Model']]];

        yield 'by default' => [[[]], $mappings];
        yield 'named' => [[['entity_manager' => 'people']], ['entity_managers' => ['people' => $mappings]]];
        yield 'the last file wins' => [[['entity_manager' => 'first'], ['layout' => 'base.html.twig'], ['entity_manager' => 'last'], ['entity_manager' => '']], ['entity_managers' => ['last' => $mappings]]];
    }

    public function testNoMappingWithoutDoctrine(): void
    {
        $container = $this->builder();
        $extension = new PhilSpeakersBundle()->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        self::assertSame([], $container->getExtensionConfig('doctrine'));
    }

    /**
     * The bundle beside services of the application, those of Doctrine on a SQLite database in memory.
     *
     * @param list<array<string, mixed>>  $configs
     * @param array<string, class-string> $services
     */
    private function container(array $configs, array $services = []): ContainerBuilder
    {
        $container = $this->builder();
        $bundle = new PhilSpeakersBundle();
        $bundle->build($container);
        ($bundle->getContainerExtension() ?? throw new LogicException('No extension.'))->load($configs, $container);
        $container->register('clock', MockClock::class)->setArguments(['2027-03-01 12:00:00', 'UTC']);
        $container->register('event_dispatcher', EventDispatcher::class);
        $container->register('cache.app', ArrayAdapter::class);
        $container->register('app.registrations', Registrations::class);
        $container->register('app.inspector', Definition::class);
        $container->register('app.profiles', Definition::class);
        $container->register('doctrine.dbal.default_connection', Connection::class)->setPublic(true)->setFactory([DriverManager::class, 'getConnection'])->setArguments([['driver' => 'pdo_sqlite', 'memory' => true]]);
        $container->register('doctrine.orm.default_entity_manager', EntityManagerInterface::class)->setFactory([World::class, 'entityManager'])->setArguments([new Reference('doctrine.dbal.default_connection')]);

        foreach ($services as $id => $class) {
            $definition = $container->register($id, $class)->setPublic(true);

            $definition->setArguments(match ($class) {
                Translator::class => ['en'],
                ProfilePages::class => [new Definition(InMemoryProfileRepository::class), new Definition(FieldDefinitions::class, [[]]), new Definition(OpenProfileAccess::class)],
                default => [],
            });
        }

        return $container;
    }

    /**
     * @return list<array{mixed, string}> the options of each limiter and its pool
     */
    private function limits(ContainerBuilder $container): array
    {
        $limits = [];

        foreach ([[FeedbackController::class, 4, World::KEY], [LinkRequestController::class, 1, World::KEY], [LinkRequestController::class, 2, World::KEY]] as [$controller, $place, $secret]) {
            $limiter = $container->getDefinition($controller)->getArgument($place);
            self::assertInstanceOf(Definition::class, $limiter);
            self::assertSame($secret, $limiter->getArgument(1));
            $factory = $limiter->getArgument(0);
            self::assertInstanceOf(Definition::class, $factory);
            $storage = $factory->getArgument(1);
            self::assertInstanceOf(Definition::class, $storage);
            self::assertEquals(new Reference('lock.factory', ContainerInterface::NULL_ON_INVALID_REFERENCE), $factory->getArgument(2));
            $pool = $storage->getArgument(0);
            self::assertInstanceOf(Reference::class, $pool);
            $limits[] = [$factory->getArgument(0), (string) $pool];
        }

        return $limits;
    }

    private function builder(): ContainerBuilder
    {
        return new ContainerBuilder(new ParameterBag([
            'kernel.bundles' => [],
            'kernel.environment' => 'test',
            'kernel.build_dir' => sys_get_temp_dir(),
            'kernel.project_dir' => sys_get_temp_dir().'/phil-speakers-test',
            'kernel.default_locale' => 'en',
            'kernel.debug' => true,
        ]));
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(ContainerBuilder $container, string $class, ?string $id = null): object
    {
        $service = $container->get($id ?? $class);
        self::assertInstanceOf($class, $service);

        return $service;
    }
}
