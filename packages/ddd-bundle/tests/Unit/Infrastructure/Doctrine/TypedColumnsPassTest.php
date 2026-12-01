<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Infrastructure\Doctrine;

use ArrayObject;
use Doctrine\ORM\Mapping\ChainTypedFieldMapper;
use Doctrine\ORM\Mapping\DefaultTypedFieldMapper;
use Phil\DddBundle\Infrastructure\Doctrine\TypedColumnsPass;
use Phil\DddBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\ExampleId;
use Phil\DddBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\OtherId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

#[CoversClass(TypedColumnsPass::class)]
final class TypedColumnsPassTest extends TestCase
{
    public function testTheMapperIsChainedAfterTheOneOfEachEntityManager(): void
    {
        $container = $this->container(['example' => true]);
        $container->register('doctrine.orm.default_configuration')
            ->addMethodCall('setNamingStrategy', [new Reference('naming')])
            ->addMethodCall('setTypedFieldMapper', [new Reference('app.mapper')])
            ->addMethodCall('setQuoteStrategy', [new Reference('quotes')]);
        $container->register('doctrine.orm.archive_configuration')
            ->addMethodCall('setTypedFieldMapper', [new Reference('doctrine.orm.typed_field_mapper.default')]);
        $container->register('doctrine.orm.default_configuration.copy')
            ->addMethodCall('setTypedFieldMapper', [new Reference('app.mapper')]);

        new TypedColumnsPass([ExampleId::class => 'example'])->process($container);

        $mapper = $container->getDefinition(TypedColumnsPass::MAPPER);
        self::assertSame(DefaultTypedFieldMapper::class, $mapper->getClass());
        self::assertSame([[ExampleId::class => 'example']], $mapper->getArguments());

        self::assertSame(['setNamingStrategy', 'setTypedFieldMapper', 'setQuoteStrategy'], array_column($container->getDefinition('doctrine.orm.default_configuration')->getMethodCalls(), 0));
        $this->assertChained('app.mapper', $this->mapperOf($container, 'doctrine.orm.default_configuration'));
        $this->assertChained('doctrine.orm.typed_field_mapper.default', $this->mapperOf($container, 'doctrine.orm.archive_configuration'));

        // Only the configuration of an entity manager is touched.
        self::assertEquals(new Reference('app.mapper'), $this->mapperOf($container, 'doctrine.orm.default_configuration.copy'));
    }

    /**
     * An entity manager that sets no mapper uses the ORM's default: the shared mapper, which holds its mappings as
     * well, takes its place.
     */
    public function testAnEntityManagerWithoutMapperReceivesTheSharedOne(): void
    {
        $container = $this->container(['example' => true]);
        $container->register('doctrine.orm.default_configuration')
            ->addMethodCall('setNamingStrategy', [new Reference('naming')]);

        new TypedColumnsPass([ExampleId::class => 'example'])->process($container);

        self::assertEquals(
            [['setNamingStrategy', [new Reference('naming')]], ['setTypedFieldMapper', [new Reference(TypedColumnsPass::MAPPER)]]],
            $container->getDefinition('doctrine.orm.default_configuration')->getMethodCalls(),
        );
    }

    public function testTheNextPassesAddTheirClassesToTheSameMapper(): void
    {
        $container = $this->container(['example' => true, 'other' => true]);
        $container->register('doctrine.orm.default_configuration')
            ->addMethodCall('setTypedFieldMapper', [new Reference('app.mapper')]);

        new TypedColumnsPass([ExampleId::class => 'example'])->process($container);
        new TypedColumnsPass([OtherId::class => 'other', ExampleId::class => 'example'])->process($container);

        self::assertSame([[ExampleId::class => 'example', OtherId::class => 'other']], $container->getDefinition(TypedColumnsPass::MAPPER)->getArguments());

        // Chained once, not once per pass.
        $this->assertChained('app.mapper', $this->mapperOf($container, 'doctrine.orm.default_configuration'));
    }

    public function testAClassMappedToTwoTypesStopsTheCompilation(): void
    {
        $container = $this->container(['example' => true, 'other' => true]);
        new TypedColumnsPass([ExampleId::class => 'example'])->process($container);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The class "%s" cannot map to the DBAL type "other": it already maps to "example".', ExampleId::class));

        new TypedColumnsPass([ExampleId::class => 'other'])->process($container);
    }

    /**
     * Configured types and tagged types count; the default type name of a tag is its service id.
     */
    public function testOnlyTheTypesAConnectionRegistersAreMapped(): void
    {
        $container = $this->container(['configured' => true]);
        $container->register('tagged.service')->addTag('doctrine.dbal.type', ['type_name' => 'tagged']);
        $container->register('by.id')->addTag('doctrine.dbal.type');

        new TypedColumnsPass([
            ExampleId::class => 'configured',
            OtherId::class => 'tagged',
            Definition::class => 'by.id',
            Reference::class => 'missing',
        ])->process($container);

        self::assertSame([[ExampleId::class => 'configured', OtherId::class => 'tagged', Definition::class => 'by.id']], $container->getDefinition(TypedColumnsPass::MAPPER)->getArguments());
    }

    /**
     * A bundle that registers its types when the kernel boots says so with a parameter of its own.
     */
    public function testATypeRegisteredAtBootCountsWhenItsParameterIsTrue(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('bundle.types', true);
        $container->setParameter('bundle.off', false);
        $container->setParameter('bundle.yes', 'yes');

        new TypedColumnsPass([stdClass::class => 'booted'], 'bundle.off')->process($container);
        new TypedColumnsPass([stdClass::class => 'booted'], 'bundle.yes')->process($container);
        new TypedColumnsPass([stdClass::class => 'booted'], 'bundle.missing')->process($container);
        self::assertFalse($container->hasDefinition(TypedColumnsPass::MAPPER));

        new TypedColumnsPass([stdClass::class => 'booted'], 'bundle.types')->process($container);
        self::assertSame([[stdClass::class => 'booted']], $container->getDefinition(TypedColumnsPass::MAPPER)->getArguments());
    }

    public function testNothingIsRegisteredWithoutAKnownType(): void
    {
        $container = new ContainerBuilder();
        $container->register('doctrine.orm.default_configuration')
            ->addMethodCall('setTypedFieldMapper', [new Reference('app.mapper')]);

        new TypedColumnsPass([ExampleId::class => 'example'])->process($container);

        self::assertFalse($container->hasDefinition(TypedColumnsPass::MAPPER));
        self::assertEquals(new Reference('app.mapper'), $this->mapperOf($container, 'doctrine.orm.default_configuration'));
    }

    /**
     * The id of an entity manager's configuration is matched whole: neither a prefix nor a suffix makes
     *  another service one.
     */
    public function testOnlyTheExactIdOfAConfigurationIsChained(): void
    {
        $container = $this->container(['example' => true]);

        foreach (['app.doctrine.orm.default_configuration', 'doctrine.orm.default_configuration.copy', 'doctrine.orm._configuration'] as $id) {
            $container->register($id);
        }

        $container->register('doctrine.orm.default_configuration');

        new TypedColumnsPass([stdClass::class => 'example'])->process($container);

        $chained = [];

        foreach ($container->getDefinitions() as $id => $definition) {
            if ([] !== $definition->getMethodCalls()) {
                $chained[] = $id;
            }
        }

        self::assertSame(['doctrine.orm.default_configuration'], $chained);
    }

    /**
     * The name of a type that is a number is an integer key once registered: it still matches the name of the class.
     */
    public function testATypeNamedWithDigitsIsFound(): void
    {
        $container = $this->container(['123' => true]);
        $container->register('tagged')->addTag('doctrine.dbal.type', ['type_name' => '456']);

        new TypedColumnsPass([stdClass::class => '123', ArrayObject::class => '456', Definition::class => '1e2'])->process($container);

        self::assertSame([[stdClass::class => '123', ArrayObject::class => '456']], $container->getDefinition(TypedColumnsPass::MAPPER)->getArguments());
    }

    /**
     * @param array<array-key, true> $types
     */
    private function container(array $types): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('doctrine.dbal.connection_factory.types', array_map(static fn (): array => ['class' => 'Type'], $types));

        return $container;
    }

    /**
     * The argument of the one `setTypedFieldMapper` call of a configuration.
     */
    private function mapperOf(ContainerBuilder $container, string $id): mixed
    {
        $mappers = [];

        foreach ($container->getDefinition($id)->getMethodCalls() as $call) {
            self::assertIsArray($call);
            self::assertIsArray($call[1]);

            if ('setTypedFieldMapper' === $call[0]) {
                $mappers[] = $call[1][0];
            }
        }

        self::assertCount(1, $mappers);

        return $mappers[0];
    }

    private function assertChained(string $first, mixed $mapper): void
    {
        self::assertInstanceOf(Definition::class, $mapper);
        self::assertSame(ChainTypedFieldMapper::class, $mapper->getClass());
        self::assertEquals([new Reference($first), new Reference(TypedColumnsPass::MAPPER)], $mapper->getArguments());
    }
}
