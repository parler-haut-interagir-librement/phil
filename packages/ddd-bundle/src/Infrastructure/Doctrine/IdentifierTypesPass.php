<?php

declare(strict_types=1);

namespace Phil\DddBundle\Infrastructure\Doctrine;

use Doctrine\DBAL\Types\Type;
use Override;
use Phil\DddBundle\Domain\Identifier\Identifier;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

/**
 * One DBAL type per identifier class, registered under the name of the class, and a property typed with that class
 * mapped to it.
 *
 * The identifier classes are the resources tagged `phil_ddd.identifier`: the bundle tags every autoconfigured
 * subclass of `Identifier` the container scans, and a bundle tags its own identifiers with `resourceTag()`. Each one
 * becomes an `IdentifierType` service tagged `doctrine.dbal.type`, which DoctrineBundle registers with each
 * connection before the first one opens; `TypedColumnsPass` then maps the properties. A tagged class that is not a
 * concrete subclass of `Identifier` stops the compilation.
 *
 * Without DoctrineBundle, the pass does nothing.
 */
final class IdentifierTypesPass implements CompilerPassInterface
{
    public const string TAG = 'phil_ddd.identifier';

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!class_exists(Type::class) || !$container->hasParameter('doctrine.connections')) {
            return;
        }

        $classes = [];

        foreach (array_keys($container->findTaggedResourceIds(self::TAG)) as $id) {
            $class = $container->getDefinition($id)->getClass() ?? $id;

            if (!IdentifierType::accepts($class)) {
                throw new InvalidArgumentException(\sprintf('The resource "%s" is tagged "%s", but "%s" is not a concrete subclass of "%s".', $id, self::TAG, $class, Identifier::class));
            }

            $classes[$class] = $class;
        }

        ksort($classes);

        foreach ($classes as $class) {
            $container->register('phil_ddd.identifier_type.'.$class, IdentifierType::class)
                ->setArguments([$class])
                ->addTag('doctrine.dbal.type', ['type_name' => $class]);
        }

        new TypedColumnsPass($classes)->process($container);
    }
}
