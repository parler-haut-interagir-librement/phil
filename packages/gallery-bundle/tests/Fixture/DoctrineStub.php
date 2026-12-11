<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Fixture;

use Override;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;

/**
 * An extension under the alias `doctrine`, for the prepending of the mapping.
 */
final class DoctrineStub extends Extension
{
    #[Override]
    public function load(array $configs, ContainerBuilder $container): void
    {
    }

    #[Override]
    public function getAlias(): string
    {
        return 'doctrine';
    }
}
