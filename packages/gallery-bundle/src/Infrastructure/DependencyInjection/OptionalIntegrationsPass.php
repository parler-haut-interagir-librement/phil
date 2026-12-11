<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Infrastructure\DependencyInjection;

use Override;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Removes each integration whose bundle the application did not enable — the participants of the calendar, the terms
 * of the taxonomy, the moderation queue —: the services that take it, by a reference null when it is missing, then go
 * without it.
 */
final readonly class OptionalIntegrationsPass implements CompilerPassInterface
{
    /**
     * @param array<string, string> $integrations the service id of each integration, by the service it needs
     */
    public function __construct(
        private array $integrations,
    ) {
    }

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        foreach ($this->integrations as $needed => $integration) {
            if (!$container->has($needed)) {
                $container->removeDefinition($integration);
            }
        }
    }
}
