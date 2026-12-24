<?php

declare(strict_types=1);

namespace Phil\SchedulingPollBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\RateLimit\RateLimitGuard;
use Phil\SchedulingPollBundle\Infrastructure\Http\AnswerController;
use Phil\SchedulingPollBundle\Infrastructure\Messenger\AnnounceChosenDateHandler;
use Phil\SchedulingPollBundle\Infrastructure\Messenger\CloseDuePollsHandler;
use Phil\SchedulingPollBundle\Infrastructure\Messenger\EraseRespondentsHandler;
use Phil\SchedulingPollBundle\Infrastructure\Messenger\SendChosenDateHandler;
use Phil\SchedulingPollBundle\Infrastructure\RateLimiter\JoinRateLimiter;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Leaves out the services whose collaborators the application did not enable: the handlers without Messenger's bus,
 * the pages without Twig or the translator. The polls themselves need none of them; the mail goes without the Mailer,
 * and the schedule without its lock, each doing less, as they say. The cache pool of the limit of the pages is given to
 * `RateLimitGuard`, which runs after this pass, only when the pages remain.
 */
final readonly class OptionalServicesPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        $needs = [
            AnnounceChosenDateHandler::class => ['messenger.default_bus'],
            CloseDuePollsHandler::class => ['messenger.default_bus'],
            EraseRespondentsHandler::class => ['messenger.default_bus'],
            SendChosenDateHandler::class => ['messenger.default_bus'],
            AnswerController::class => ['twig', 'translator'],
        ];

        foreach ($needs as $service => $ids) {
            if (array_any($ids, static fn (string $id): bool => !$container->has($id))) {
                $container->removeDefinition($service);
            }
        }

        if (!$container->hasDefinition(AnswerController::class)) {
            $container->removeDefinition(JoinRateLimiter::class);

            return;
        }

        if ($container->hasParameter(SchedulingPollServices::LIMITED_POOL)) {
            /** @var string $pool */
            $pool = $container->getParameter(SchedulingPollServices::LIMITED_POOL);
            RateLimitGuard::watch($container, $pool, 'phil_scheduling_poll.rate_limit.cache_pool', switch: 'enabled');
        }
    }
}
