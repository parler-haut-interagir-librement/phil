<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\DependencyInjection;

use Phil\AccessLinks\AccessLinks;
use Phil\AccessLinks\Dbal\DbalInvitationStore;
use Phil\AccessLinks\LinkFormat;
use Phil\AccessLinks\TokenHasher;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\ProfilesBundle\Application\ProfilePages;
use Phil\RateLimit\StrictCacheStorage;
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
use Phil\SpeakersBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineFeedbackRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineMessageRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineParticipationRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineSpeakerEventRepository;
use Phil\SpeakersBundle\Infrastructure\Doctrine\DoctrineSpeakerRepository;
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
use Phil\SpeakersBundle\Infrastructure\RateLimiter\PageRateLimiter;
use Phil\SpeakersBundle\Infrastructure\Security\SignedInAttendee;
use Phil\SpeakersBundle\Infrastructure\Storage\FilesystemSlideStorage;
use Phil\Url\Url;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Twig\Environment;

/**
 * The bundle's services. The space of the speakers and its links are registered with `links.keys`, the feedback with
 * `feedback.key`, the messages and the pages with the components they need.
 *
 * @phpstan-type Config array{enabled: bool, entity_manager: string, connection: string, layout: string, links: array{keys: list<string>, page: ?string, parameter: string, lifetime: string}, slides: array{directory: string, max_bytes: int, per_talk: int, inspector: ?string}, feedback: array{key: ?string, window: string}, rate_limit: array{cache_pool: string, single_server: bool, feedback: array{limit: int, interval: string}, links: array{limit: int, interval: string}, links_per_address: array{limit: int, interval: string}}, messages: array{per_talk: int}, mailer: array{from: ?string}, attendees: ?string, attendee_identity: ?string, member_profiles: ?string, privacy: array{account_kind: string}}
 */
final class SpeakersServices
{
    /** The cache pool of the limits, for `RateLimitGuard` to check when a page counts in it. */
    public const string LIMITED_POOL = '.phil_speakers.limited_pool';

    /**
     * @param Config $config
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        self::repositories($container, $config);
        self::ports($container, $config);
        self::links($container, $config);
        self::application($container, $config);
        self::mails($container, $config);
        self::pages($container, $config);

        if (interface_exists(PersonalDataExporter::class)) {
            $container->register(SpeakersPrivacy::class, SpeakersPrivacy::class)
                ->setArguments([...self::references(Speakers::class, SpeakerRepository::class, ParticipationRepository::class, TalkRepository::class, MessageRepository::class), self::optional(Feedbacks::class), $config['privacy']['account_kind']])
                ->setAutoconfigured(true);
        }
    }

    /**
     * @param Config $config
     */
    private static function repositories(ContainerBuilder $container, array $config): void
    {
        $repositories = [
            SpeakerRepository::class => DoctrineSpeakerRepository::class,
            SpeakerEventRepository::class => DoctrineSpeakerEventRepository::class,
            ParticipationRepository::class => DoctrineParticipationRepository::class,
            TalkRepository::class => DoctrineTalkRepository::class,
            FeedbackRepository::class => DoctrineFeedbackRepository::class,
            MessageRepository::class => DoctrineMessageRepository::class,
        ];

        foreach ($repositories as $port => $repository) {
            $container->register($repository, $repository)->setArguments([new Reference('doctrine.orm.'.$config['entity_manager'].'_entity_manager')]);
            $container->setAlias($port, $repository)->setPublic(true);
        }

        $container->register(BinaryKeysListener::class, BinaryKeysListener::class)->addTag('doctrine.event_listener', ['event' => 'loadClassMetadata']);
    }

    /**
     * @param Config $config
     */
    private static function ports(ContainerBuilder $container, array $config): void
    {
        $container->register(FilesystemSlideStorage::class, FilesystemSlideStorage::class)->setArguments([$config['slides']['directory']]);
        $container->setAlias(SlideStorage::class, FilesystemSlideStorage::class);

        $identity = $config['attendee_identity'];

        if (null === $identity && interface_exists(TokenStorageInterface::class)) {
            $container->register(SignedInAttendee::class, SignedInAttendee::class)->setArguments([self::optional('security.token_storage')]);
            $identity = SignedInAttendee::class;
        }

        $container->register(PublicProfiles::class, PublicProfiles::class)->setArguments([new Reference(ProfilePages::class), $config['privacy']['account_kind']]);

        $chosen = [
            AttendeeDirectory::class => $config['attendees'],
            AttendeeIdentity::class => $identity,
            MemberProfiles::class => $config['member_profiles'] ?? PublicProfiles::class,
            SlideInspector::class => $config['slides']['inspector'],
        ];

        foreach (array_filter($chosen, is_string(...)) as $port => $service) {
            $container->setAlias($port, $service);
        }
    }

    /**
     * @param Config $config
     */
    private static function links(ContainerBuilder $container, array $config): void
    {
        if ([] === $config['links']['keys']) {
            return;
        }

        $container->register('phil_speakers.invitation_store', DbalInvitationStore::class)
            ->setArguments([new Reference('doctrine.dbal.'.$config['connection'].'_connection')]);
        $container->register(InvitationSchemaListener::class, InvitationSchemaListener::class)
            ->setArguments([new Reference('phil_speakers.invitation_store')])
            ->addTag('doctrine.event_listener', ['event' => 'postGenerateSchema', 'connection' => $config['connection']]);
        $container->register('phil_speakers.link_format', LinkFormat::class)->setArguments([
            new Definition(Url::class, [(string) $config['links']['page'], true])->setFactory([Url::class, 'fromString']),
            $config['links']['parameter'],
        ]);
        $container->register('phil_speakers.access_links', AccessLinks::class)->setArguments([
            new Reference('phil_speakers.invitation_store'),
            new Definition(TokenHasher::class, $config['links']['keys']),
            new Reference('phil_speakers.link_format'),
            new Reference('clock'),
        ]);
        $container->register(SpeakerLinks::class, SpeakerLinks::class)
            ->setArguments([
                ...self::references('phil_speakers.access_links', ParticipationRepository::class, SpeakerEventRepository::class, 'clock'),
                interface_exists(MessageBusInterface::class) ? self::optional('messenger.default_bus') : null,
                $config['links']['lifetime'],
            ])
            ->setPublic(true);
        $container->register(SpeakerSpace::class, SpeakerSpace::class)
            ->setArguments([
                ...self::references(SpeakerLinks::class, Speakers::class, SpeakerEvents::class, SpeakerRepository::class, TalkRepository::class, TalkSlides::class, FeedbackRepository::class, MessageRepository::class, AttendeeMessages::class, 'clock'),
                self::optional(AttendeeDirectory::class),
                self::optional('event_dispatcher'),
            ])
            ->setPublic(true);
    }

    /**
     * @param Config $config
     */
    private static function application(ContainerBuilder $container, array $config): void
    {
        $container->register(Speakers::class, Speakers::class)
            ->setArguments([
                ...self::references(SpeakerRepository::class, ParticipationRepository::class, TalkRepository::class, MessageRepository::class, 'clock'),
                self::optional('event_dispatcher'),
                self::optional(SpeakerLinks::class),
                self::optional(MemberProfiles::class),
            ])
            ->setPublic(true);
        $container->register(SpeakerEvents::class, SpeakerEvents::class)
            ->setArguments([
                ...self::references(SpeakerEventRepository::class, ParticipationRepository::class, SpeakerRepository::class, TalkRepository::class, 'clock', TalkSlides::class),
                self::optional('event_dispatcher'),
                self::optional(SpeakerLinks::class),
            ])
            ->setPublic(true);
        $container->register(TalkSlides::class, TalkSlides::class)
            ->setArguments([
                ...self::references(TalkRepository::class, SlideStorage::class, 'clock'),
                self::optional('event_dispatcher'),
                self::optional(SlideInspector::class),
                $config['slides']['max_bytes'],
                $config['slides']['per_talk'],
            ])
            ->setPublic(true);
        $container->register(Talks::class, Talks::class)
            ->setArguments([...self::references(TalkRepository::class, SpeakerEventRepository::class, ParticipationRepository::class, TalkSlides::class), self::optional('event_dispatcher')])
            ->setPublic(true);
        $container->register(AvailabilityPlanner::class, AvailabilityPlanner::class)
            ->setArguments(self::references(TalkRepository::class, SpeakerEventRepository::class, ParticipationRepository::class))
            ->setPublic(true);
        $container->register(SpeakerPages::class, SpeakerPages::class)
            ->setArguments(self::references(SpeakerRepository::class, SpeakerEventRepository::class, ParticipationRepository::class, TalkRepository::class))
            ->setPublic(true);
        $container->register(AttendeeMessages::class, AttendeeMessages::class)
            ->setArguments([
                ...self::references(MessageRepository::class, 'clock'),
                self::optional(AttendeeDirectory::class),
                interface_exists(MailerInterface::class) && interface_exists(MessageBusInterface::class) ? self::optional('messenger.default_bus') : null,
                self::optional('event_dispatcher'),
                $config['messages']['per_talk'],
            ])
            ->setPublic(true);

        if (null !== $config['feedback']['key']) {
            $container->register(Feedbacks::class, Feedbacks::class)
                ->setArguments([
                    ...self::references(FeedbackRepository::class, TalkRepository::class, 'clock'),
                    $config['feedback']['key'],
                    self::optional(AttendeeDirectory::class),
                    self::optional('event_dispatcher'),
                    $config['feedback']['window'],
                ])
                ->setPublic(true);
        }
    }

    /**
     * @param Config $config
     */
    private static function mails(ContainerBuilder $container, array $config): void
    {
        if (!interface_exists(MessageBusInterface::class) || !interface_exists(MailerInterface::class)) {
            return;
        }

        $container->register(SpeakerMail::class, SpeakerMail::class)->setArguments([
            self::optional('translator'),
            null === $config['mailer']['from'] ? null : new Definition(Address::class, [$config['mailer']['from']])->setFactory([Address::class, 'create']),
            '%kernel.default_locale%',
        ]);

        if ($container->hasDefinition(SpeakerLinks::class)) {
            $container->register(SendSpeakerLinkHandler::class, SendSpeakerLinkHandler::class)
                ->setArguments(self::references(ParticipationRepository::class, SpeakerRepository::class, SpeakerEventRepository::class, SpeakerLinks::class, SpeakerMail::class, 'mailer.mailer'))
                ->addTag('messenger.message_handler', ['handles' => SendSpeakerLink::class]);
        }

        if ($container->hasDefinition(SpeakerLinks::class)) {
            $container->register(SendRequestedLinksHandler::class, SendRequestedLinksHandler::class)
                ->setArguments(self::references(SpeakerRepository::class, ParticipationRepository::class, SpeakerLinks::class, 'messenger.default_bus'))
                ->addTag('messenger.message_handler', ['handles' => SendRequestedLinks::class]);
        }

        if (null !== $config['attendees']) {
            $container->register(AnnounceToAttendeesHandler::class, AnnounceToAttendeesHandler::class)
                ->setArguments(self::references(MessageRepository::class, TalkRepository::class, AttendeeDirectory::class, 'messenger.default_bus'))
                ->addTag('messenger.message_handler', ['handles' => AnnounceToAttendees::class]);
            $container->register(SendToAttendeeHandler::class, SendToAttendeeHandler::class)
                ->setArguments(self::references(MessageRepository::class, TalkRepository::class, SpeakerRepository::class, SpeakerEventRepository::class, AttendeeDirectory::class, SpeakerMail::class, 'clock', 'mailer.mailer'))
                ->addTag('messenger.message_handler', ['handles' => SendToAttendee::class]);
        }
    }

    /**
     * @param Config $config
     */
    private static function pages(ContainerBuilder $container, array $config): void
    {
        if (!class_exists(Environment::class)) {
            return;
        }

        $csrf = self::optional('security.csrf.token_manager');
        $controllers = [SpeakerPageController::class => [...self::references(SpeakerPages::class, TalkSlides::class, 'twig'), $config['layout']]];

        if ($container->hasDefinition(SpeakerSpace::class)) {
            $controllers[SpeakerSpaceController::class] = [...self::references(SpeakerSpace::class, TalkSlides::class, 'phil_speakers.link_format', 'twig'), $csrf, $config['layout']];
        }

        if ($container->hasDefinition(Feedbacks::class) && $container->hasAlias(AttendeeIdentity::class)) {
            $controllers[FeedbackController::class] = [...self::references(Feedbacks::class, TalkRepository::class, AttendeeIdentity::class, 'clock'), self::limiter($config, 'feedback', (string) $config['feedback']['key']), new Reference('twig'), $csrf, $config['layout']];
        }

        if ($container->hasDefinition(SendRequestedLinksHandler::class)) {
            $secret = $config['links']['keys'][0];
            $controllers[LinkRequestController::class] = [new Reference(SpeakerLinks::class), self::limiter($config, 'links', $secret), self::limiter($config, 'links_per_address', $secret), new Reference('twig'), $csrf, $config['layout'], self::optional('logger')];
        }

        if (!$config['rate_limit']['single_server']) {
            $container->setParameter(self::LIMITED_POOL, $config['rate_limit']['cache_pool']);
        }

        foreach ($controllers as $controller => $arguments) {
            $container->register($controller, $controller)->setArguments($arguments)->addTag('controller.service_arguments')->setPublic(true);
        }
    }

    /**
     * @param Config                                 $config
     * @param 'feedback'|'links'|'links_per_address' $name
     */
    private static function limiter(array $config, string $name, #[SensitiveParameter] string $secret): Definition
    {
        ['limit' => $limit, 'interval' => $interval] = $config['rate_limit'][$name];

        return new Definition(PageRateLimiter::class, [
            new Definition(RateLimiterFactory::class, [
                ['id' => 'phil_speakers.'.$name, 'policy' => 'sliding_window', 'limit' => $limit, 'interval' => $interval],
                new Definition(StrictCacheStorage::class, [new Reference($config['rate_limit']['cache_pool'])]),
                self::optional('lock.factory'),
            ]),
            $secret,
        ]);
    }

    /**
     * @return list<Reference>
     */
    private static function references(string ...$ids): array
    {
        return array_map(static fn (string $id): Reference => new Reference($id), array_values($ids));
    }

    private static function optional(string $id): Reference
    {
        return new Reference($id, ContainerInterface::NULL_ON_INVALID_REFERENCE);
    }
}
