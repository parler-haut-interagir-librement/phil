<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Infrastructure;

use Phil\GalleryBundle\Infrastructure\DependencyInjection\OptionalIntegrationsPass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;

#[CoversClass(OptionalIntegrationsPass::class)]
final class OptionalIntegrationsPassTest extends TestCase
{
    public function testAnIntegrationGoesWithTheServiceItNeeds(): void
    {
        $container = new ContainerBuilder();
        $container->register('present', stdClass::class);
        $container->setAlias('aliased', 'present');
        $container->register('kept', stdClass::class);
        $container->register('kept-by-alias', stdClass::class);
        $container->register('removed', stdClass::class);

        new OptionalIntegrationsPass(['present' => 'kept', 'aliased' => 'kept-by-alias', 'missing' => 'removed', 'also-missing' => 'never-registered'])->process($container);

        self::assertTrue($container->hasDefinition('kept'));
        self::assertTrue($container->hasDefinition('kept-by-alias'));
        self::assertFalse($container->hasDefinition('removed'));
    }
}
