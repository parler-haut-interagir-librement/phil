<?php

declare(strict_types=1);

namespace Phil\ContentWarningsBundle\Infrastructure\Doctrine;

use Doctrine\ORM\Mapping\ChainTypedFieldMapper;
use Doctrine\ORM\Mapping\DefaultTypedFieldMapper;
use Override;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Maps a property typed with one of the given classes to its DBAL type, so that its `#[ORM\Column]` needs no `type`.
 *
 * The bundles that map their classes this way share one ORM `DefaultTypedFieldMapper`, the service
 * `phil.doctrine.typed_field_mapper`. The first of their passes to run creates it and chains it after the typed field
 * mapper of each entity manager, the application's or DoctrineBundle's, which keeps the first say; the next ones add
 * their classes to it. A column that names its `type` keeps it.
 *
 * A type that no connection registers, neither through `doctrine.dbal.types` nor through the `doctrine.dbal.type`
 * tag, is left out, so that a mapping never names a type DBAL does not know. A bundle that registers its types itself,
 * when the kernel boots, names instead the boolean container parameter that says it does. A class already mapped to
 * another type stops the compilation.
 */
final readonly class TypedColumnsPass implements CompilerPassInterface
{
    public const string MAPPER = 'phil.doctrine.typed_field_mapper';

    /**
     * @param array<class-string, string> $types     the DBAL type name of each class
     * @param string|null                 $enabledBy the boolean parameter that says the types are registered, for a
     *                                               bundle that registers them itself; null to look for them in the
     *                                               configuration of DoctrineBundle
     */
    public function __construct(
        private array $types,
        private ?string $enabledBy = null,
    ) {
    }

    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!class_exists(DefaultTypedFieldMapper::class)) {
            return;
        }

        if (null === $this->enabledBy) {
            $registered = $this->registeredTypes($container);
            $types = array_filter($this->types, static fn (string $name): bool => \array_key_exists($name, $registered));
        } else {
            $types = $container->hasParameter($this->enabledBy) && true === $container->getParameter($this->enabledBy) ? $this->types : [];
        }

        if ([] === $types) {
            return;
        }

        if ($container->hasDefinition(self::MAPPER)) {
            $this->addTo($container->getDefinition(self::MAPPER), $types);

            return;
        }

        $container->setDefinition(self::MAPPER, new Definition(DefaultTypedFieldMapper::class, [$types]));
        $mapper = new Reference(self::MAPPER);

        foreach ($container->getDefinitions() as $id => $configuration) {
            if (1 === preg_match('/^doctrine\.orm\.\w+_configuration\z/', $id)) {
                $this->chain($configuration, $mapper);
            }
        }
    }

    /**
     * @param array<class-string, string> $types
     */
    private function addTo(Definition $mapper, array $types): void
    {
        /** @var array<class-string, string> $known */
        $known = $mapper->getArgument(0);

        foreach ($types as $class => $name) {
            if (isset($known[$class]) && $known[$class] !== $name) {
                throw new InvalidArgumentException(\sprintf('The class "%s" cannot map to the DBAL type "%s": it already maps to "%s".', $class, $name, $known[$class]));
            }

            $known[$class] = $name;
        }

        $mapper->replaceArgument(0, $known);
    }

    /**
     * The mapper the entity manager already has comes first; without one, the shared mapper replaces the ORM's
     * default, whose mappings it holds as well.
     */
    private function chain(Definition $configuration, Reference $mapper): void
    {
        $calls = [];
        $chained = false;

        foreach ($configuration->getMethodCalls() as $call) {
            if (\is_array($call) && 'setTypedFieldMapper' === ($call[0] ?? null) && \is_array($call[1] ?? null)) {
                $call[1] = [new Definition(ChainTypedFieldMapper::class, [$call[1][0] ?? null, $mapper])];
                $chained = true;
            }

            $calls[] = $call;
        }

        if (!$chained) {
            $calls[] = ['setTypedFieldMapper', [$mapper]];
        }

        $configuration->setMethodCalls($calls);
    }

    /**
     * The names are the keys: their values mean nothing.
     *
     * @return array<array-key, null>
     */
    private function registeredTypes(ContainerBuilder $container): array
    {
        $registered = [];

        if ($container->hasParameter('doctrine.dbal.connection_factory.types')) {
            $configured = $container->getParameter('doctrine.dbal.connection_factory.types');

            foreach (\is_array($configured) ? array_keys($configured) : [] as $name) {
                $registered[$name] = null;
            }
        }

        foreach ($container->findTaggedServiceIds('doctrine.dbal.type') as $id => $tags) {
            foreach ($tags as $tag) {
                $name = \is_array($tag) ? $tag['type_name'] ?? $id : $id;
                $registered[\is_string($name) ? $name : $id] = null;
            }
        }

        return $registered;
    }
}
