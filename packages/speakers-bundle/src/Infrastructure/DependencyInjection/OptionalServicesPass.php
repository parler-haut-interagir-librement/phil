<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\SpeakersBundle\Application\AttendeeMessages;
use Phil\SpeakersBundle\Application\SpeakerLinks;
use Phil\SpeakersBundle\Infrastructure\Http\FeedbackController;
use Phil\SpeakersBundle\Infrastructure\Http\SpeakerPageController;
use Phil\SpeakersBundle\Infrastructure\Http\SpeakerSpaceController;
use Phil\SpeakersBundle\Infrastructure\Messenger\AnnounceToAttendeesHandler;
use Phil\SpeakersBundle\Infrastructure\Messenger\SendSpeakerLinkHandler;
use Phil\SpeakersBundle\Infrastructure\Messenger\SendToAttendeeHandler;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Leaves out the services whose collaborators the application did not enable: the handlers without Messenger and the
 * Mailer, and the bus their messages would go through, the pages without Twig and the translator.
 */
final readonly class OptionalServicesPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        $needs = [
            SendSpeakerLinkHandler::class => ['messenger.default_bus', 'mailer.mailer', 'translator'],
            AnnounceToAttendeesHandler::class => ['messenger.default_bus', 'mailer.mailer', 'translator'],
            SendToAttendeeHandler::class => ['messenger.default_bus', 'mailer.mailer', 'translator'],
            SpeakerSpaceController::class => ['twig', 'translator'],
            SpeakerPageController::class => ['twig', 'translator'],
            FeedbackController::class => ['twig', 'translator'],
        ];

        foreach ($needs as $service => $ids) {
            if ($container->hasDefinition($service) && array_any($ids, static fn (string $id): bool => !$container->has($id))) {
                $container->removeDefinition($service);
            }
        }

        // The bus of each service, by the place of its argument: without the handler, a message has nobody to take it.
        foreach ([SpeakerLinks::class => [4, SendSpeakerLinkHandler::class], AttendeeMessages::class => [3, SendToAttendeeHandler::class]] as $service => [$bus, $handler]) {
            if ($container->hasDefinition($service) && !$container->hasDefinition($handler)) {
                $container->getDefinition($service)->replaceArgument($bus, null);
            }
        }
    }
}
