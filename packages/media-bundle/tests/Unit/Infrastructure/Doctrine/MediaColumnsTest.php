<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Infrastructure\Doctrine;

use Phil\MediaBundle\Domain\ValueObject\MediaId;
use Phil\MediaBundle\Infrastructure\Doctrine\MediaType;
use Phil\MediaBundle\Infrastructure\Doctrine\TypedColumnsPass;
use Phil\MediaBundle\PhilMediaBundle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * A `MediaId` column names no type: the bundle maps the class to `phil_media` once DoctrineBundle registers the type.
 */
#[CoversClass(PhilMediaBundle::class)]
final class MediaColumnsTest extends TestCase
{
    public function testAMediaIdPropertyMapsToTheMediaType(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('doctrine.dbal.connection_factory.types', [MediaType::NAME => ['class' => MediaType::class]]);
        new PhilMediaBundle()->build($container);

        foreach ($container->getCompilerPassConfig()->getBeforeOptimizationPasses() as $pass) {
            if ($pass instanceof TypedColumnsPass) {
                $pass->process($container);
            }
        }

        self::assertSame([[MediaId::class => MediaType::NAME]], $container->getDefinition(TypedColumnsPass::MAPPER)->getArguments());
    }
}
