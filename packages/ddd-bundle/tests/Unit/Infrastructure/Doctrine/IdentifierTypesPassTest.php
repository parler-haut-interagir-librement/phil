<?php

declare(strict_types=1);

namespace Phil\DddBundle\Tests\Unit\Infrastructure\Doctrine;

use Phil\DddBundle\Domain\Identifier\Identifier;
use Phil\DddBundle\Infrastructure\Doctrine\IdentifierType;
use Phil\DddBundle\Infrastructure\Doctrine\IdentifierTypesPass;
use Phil\DddBundle\Infrastructure\Doctrine\TypedColumnsPass;
use Phil\DddBundle\Tests\Unit\Domain\Identifier\Fixture\AbstractExampleId;
use Phil\DddBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\ExampleId;
use Phil\DddBundle\Tests\Unit\Infrastructure\Doctrine\Fixture\OtherId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

#[CoversClass(IdentifierTypesPass::class)]
final class IdentifierTypesPassTest extends TestCase
{
    public function testEachTaggedIdentifierBecomesATypeNamedAfterItsClass(): void
    {
        $container = $this->container();
        $container->register(OtherId::class, OtherId::class)->addResourceTag(IdentifierTypesPass::TAG);
        $container->register('example', ExampleId::class)->addResourceTag(IdentifierTypesPass::TAG);

        new IdentifierTypesPass()->process($container);

        foreach ([ExampleId::class, OtherId::class] as $class) {
            $type = $container->getDefinition('phil_ddd.identifier_type.'.$class);
            self::assertSame(IdentifierType::class, $type->getClass());
            self::assertSame([$class], $type->getArguments());
            self::assertSame([['type_name' => $class]], $type->getTag('doctrine.dbal.type'));
        }

        // Sorted by class, so that the compiled container does not depend on the order of the scan.
        self::assertSame([[ExampleId::class => ExampleId::class, OtherId::class => OtherId::class]], $container->getDefinition(TypedColumnsPass::MAPPER)->getArguments());
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function wrongClasses(): iterable
    {
        yield 'a class that is no identifier' => [stdClass::class];
        yield 'an abstract identifier' => [AbstractExampleId::class];
        yield 'the base class' => [Identifier::class];
    }

    #[DataProvider('wrongClasses')]
    public function testATaggedClassThatIsNoConcreteIdentifierIsRefused(string $class): void
    {
        $container = $this->container();
        $container->register('wrong', $class)->addResourceTag(IdentifierTypesPass::TAG);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('The resource "wrong" is tagged "phil_ddd.identifier", but "%s" is not a concrete subclass of "%s".', $class, Identifier::class));

        new IdentifierTypesPass()->process($container);
    }

    /**
     * An abstract identifier the autoconfiguration tags on behalf of its subclasses is no resource of its own.
     */
    public function testAnAbstractDefinitionIsLeftAlone(): void
    {
        $container = $this->container();
        $container->register('.abstract.'.AbstractExampleId::class, AbstractExampleId::class)->setAbstract(true)->addResourceTag(IdentifierTypesPass::TAG);

        new IdentifierTypesPass()->process($container);

        self::assertFalse($container->hasDefinition('phil_ddd.identifier_type.'.AbstractExampleId::class));
        self::assertFalse($container->hasDefinition(TypedColumnsPass::MAPPER));
    }

    public function testNothingHappensWithoutDoctrineBundle(): void
    {
        $container = new ContainerBuilder();
        $container->register('wrong', stdClass::class)->addResourceTag(IdentifierTypesPass::TAG);

        new IdentifierTypesPass()->process($container);

        self::assertSame(['service_container', 'wrong'], array_keys($container->getDefinitions()));
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('doctrine.connections', ['default' => 'doctrine.dbal.default_connection']);

        return $container;
    }
}
