<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Infrastructure\DependencyInjection;

use Override;
use Phil\OrganizationsBundle\Infrastructure\Access\MembershipTuples;
use Phil\ResourcePermissions\RelationWriter;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Stops the container when the memberships are to be published as tuples and nothing writes them.
 */
final readonly class AccessBundlePass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(MembershipTuples::class) && !$container->has(RelationWriter::class)) {
            throw new InvalidConfigurationException('"phil_organizations.access.enabled" is true, but phil/access-bundle is not registered: run "composer require phil/access-bundle" and add PhilAccessBundle to config/bundles.php, or remove the option.');
        }
    }
}
