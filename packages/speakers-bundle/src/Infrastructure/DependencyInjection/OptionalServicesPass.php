<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\ProfilesBundle\Application\ProfilePages;
use Phil\RateLimit\RateLimitGuard;
use Phil\SpeakersBundle\Application\AttendeeMessages;
use Phil\SpeakersBundle\Application\Contract\MemberProfiles;
use Phil\SpeakersBundle\Application\SpeakerLinks;
use Phil\SpeakersBundle\Infrastructure\Http\FeedbackController;
use Phil\SpeakersBundle\Infrastructure\Http\LinkRequestController;
use Phil\SpeakersBundle\Infrastructure\Http\SpeakerPageController;
use Phil\SpeakersBundle\Infrastructure\Http\SpeakerSpaceController;
use Phil\SpeakersBundle\Infrastructure\Messenger\AnnounceToAttendeesHandler;
use Phil\SpeakersBundle\Infrastructure\Messenger\SendRequestedLinksHandler;
use Phil\SpeakersBundle\Infrastructure\Messenger\SendSpeakerLinkHandler;
use Phil\SpeakersBundle\Infrastructure\Messenger\SendToAttendeeHandler;
use Phil\SpeakersBundle\Infrastructure\Profiles\PublicProfiles;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Leaves out the services whose collaborators the application did not enable: the handlers without Messenger and the
 * Mailer, and the bus their messages would go through; the pages without Twig, its components and the translator; the
 * profiles of the members without the bundle that has them. The cache pool of the limits is given to `RateLimitGuard`,
 * which runs after this pass, only when a page counts in it.
 */
final readonly class OptionalServicesPass implements CompilerPassInterface
{
    /** The recipes of the UX kit are components of UX Twig Component. */
    private const array PAGES = ['twig', 'translator', 'ux.twig_component.component_renderer'];

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        $needs = [
            SendSpeakerLinkHandler::class => ['messenger.default_bus', 'mailer.mailer', 'translator'],
            SendRequestedLinksHandler::class => ['messenger.default_bus', 'mailer.mailer', 'translator'],
            AnnounceToAttendeesHandler::class => ['messenger.default_bus', 'mailer.mailer', 'translator'],
            SendToAttendeeHandler::class => ['messenger.default_bus', 'mailer.mailer', 'translator'],
            SpeakerSpaceController::class => self::PAGES,
            SpeakerPageController::class => self::PAGES,
            FeedbackController::class => self::PAGES,
            LinkRequestController::class => [...self::PAGES, SendRequestedLinksHandler::class],
            // An application that has the package without its bundle has no profile to read.
            PublicProfiles::class => [ProfilePages::class],
        ];

        foreach ($needs as $service => $ids) {
            if ($container->hasDefinition($service) && array_any($ids, static fn (string $id): bool => !$container->has($id))) {
                $container->removeDefinition($service);
            }
        }

        if ($container->hasParameter(SpeakersServices::LIMITED_POOL) && ($container->hasDefinition(FeedbackController::class) || $container->hasDefinition(LinkRequestController::class))) {
            /** @var string $pool */
            $pool = $container->getParameter(SpeakersServices::LIMITED_POOL);
            RateLimitGuard::watch($container, $pool, 'phil_speakers.rate_limit.cache_pool');
        }

        if ($container->hasAlias(MemberProfiles::class) && PublicProfiles::class === (string) $container->getAlias(MemberProfiles::class) && !$container->hasDefinition(PublicProfiles::class)) {
            $container->removeAlias(MemberProfiles::class);
        }

        // The bus of each service, by the place of its argument: without the handler, a message has nobody to take it.
        foreach ([SpeakerLinks::class => [4, SendSpeakerLinkHandler::class], AttendeeMessages::class => [3, SendToAttendeeHandler::class]] as $service => [$bus, $handler]) {
            if ($container->hasDefinition($service) && !$container->hasDefinition($handler)) {
                $container->getDefinition($service)->replaceArgument($bus, null);
            }
        }
    }
}
