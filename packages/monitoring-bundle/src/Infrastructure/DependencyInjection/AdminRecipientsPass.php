<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\MonitoringBundle\Application\DeadManSwitch;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Notifier\AdminRecipientsProviderInterface;

/**
 * Keeps the provider of the admin recipients of the dead man's switch only when its service, once decorated, still
 * provides them: a notifier decorated by a class that does not implement `AdminRecipientsProviderInterface` leaves the
 * switch without a provider, and its alerts without an admin recipient are logged, instead of failing the container.
 * It runs once the decorators are in place, before the unused services are removed.
 */
final class AdminRecipientsPass implements CompilerPassInterface
{
    /**
     * The argument of `DeadManSwitch` that receives the provider.
     */
    public const int ARGUMENT = 8;

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(DeadManSwitch::class)) {
            return;
        }

        $switch = $container->getDefinition(DeadManSwitch::class);
        $provider = $switch->getArguments()[self::ARGUMENT] ?? null;

        if (!$provider instanceof Reference) {
            return;
        }

        if (!$container->has((string) $provider) || !$this->provides($container, (string) $provider)) {
            $switch->replaceArgument(self::ARGUMENT, null);
        }
    }

    private function provides(ContainerBuilder $container, string $id): bool
    {
        $class = $container->getParameterBag()->resolveValue($container->findDefinition($id)->getClass() ?? $id);

        return \is_string($class) && is_a($class, AdminRecipientsProviderInterface::class, true);
    }
}
