<?php

declare(strict_types=1);

namespace Phil\DddBundle\Infrastructure\DependencyInjection;

/**
 * The `doctrine` configuration that maps the `Domain/` folder of each context by attributes, given what the application
 * and the other bundles configure themselves.
 *
 * DoctrineBundle merges the application's configuration after this one, by mapping name: a mapping it names after the
 * context replaces the whole mapping, `false` included. Three cases escape that merge, and are settled here:
 *
 * - Two mappings of different types may overlap under different names, and the first one registered, this one, would
 *   answer for the classes of both: a context the application maps in another format is left to it.
 * - A context mapped in another entity manager would be mapped in two.
 * - DoctrineBundle discovers the entities the container scans only while nothing is mapped: the first mapping would
 *   switch that off, for the entities outside the contexts too.
 *
 * @internal
 */
final readonly class ContextMappings
{
    /**
     * @param array<array-key, array<array-key, mixed>> $configs the `doctrine` configurations, before they are processed
     */
    public function __construct(private array $configs)
    {
    }

    /**
     * @param array<string, string> $domains   the name of the context, by path of its `Domain/` folder
     * @param string                $namespace the namespace of the source directory
     *
     * @return array<string, mixed> empty when there is nothing to map, or no ORM to map it in
     */
    public function configuration(array $domains, string $namespace): array
    {
        $managers = $this->managers();

        if (null === $managers) {
            return [];
        }

        $manager = $this->defaultManager(array_keys($managers));
        $mappings = [];

        foreach ($domains as $directory => $context) {
            $prefix = $namespace.'\\'.$context.'\\Domain';

            if (!$this->isTaken($managers, $manager, $prefix)) {
                $mappings[$context] = ['type' => 'attribute', 'is_bundle' => false, 'dir' => $directory, 'prefix' => $prefix];
            }
        }

        if ([] === $mappings) {
            return [];
        }

        $configuration = ['mappings' => $mappings];

        if ($this->discoversEntities($managers[$manager] ?? [])) {
            $configuration['auto_discover_entities'] = true;
        }

        return ['orm' => ['entity_managers' => [$manager => $configuration]]];
    }

    /**
     * The configurations of each entity manager, by name. DoctrineBundle takes the options of a single manager directly
     * under `orm` as well.
     *
     * @return array<string, list<array<array-key, mixed>>>|null null without an `orm` configuration, which must not be
     *                                                           what switches the ORM on
     */
    private function managers(): ?array
    {
        $managers = null;

        foreach ($this->configs as $config) {
            if (!\array_key_exists('orm', $config)) {
                continue;
            }

            $managers ??= [];
            $orm = \is_array($config['orm']) ? $config['orm'] : [];
            $named = $orm['entity_managers'] ?? null;

            if (!\is_array($named)) {
                $name = $orm['default_entity_manager'] ?? null;
                $named = [\is_string($name) ? $name : 'default' => $orm];
            }

            foreach ($named as $name => $options) {
                $managers[(string) $name][] = \is_array($options) ? $options : [];
            }
        }

        return $managers;
    }

    /**
     * As DoctrineBundle chooses it: the one named, or else the first.
     *
     * @param list<string> $names
     */
    private function defaultManager(array $names): string
    {
        $default = null;

        foreach ($this->configs as $config) {
            $orm = $config['orm'] ?? null;
            $name = \is_array($orm) ? $orm['default_entity_manager'] ?? null : null;
            $default = \is_string($name) ? $name : $default;
        }

        return $default ?? $names[0] ?? 'default';
    }

    /**
     * @param array<string, list<array<array-key, mixed>>> $managers
     */
    private function isTaken(array $managers, string $manager, string $prefix): bool
    {
        foreach ($managers as $name => $configs) {
            foreach (array_column($configs, 'mappings') as $mappings) {
                foreach (\is_array($mappings) ? $mappings : [] as $mapping) {
                    $mapped = \is_array($mapping) ? $mapping['prefix'] ?? null : null;

                    if (!\is_string($mapped) || !$this->overlap($mapped, $prefix)) {
                        continue;
                    }

                    if ($name !== $manager || 'attribute' !== ($mapping['type'] ?? 'attribute')) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private function overlap(string $one, string $other): bool
    {
        $one = trim($one, '\\').'\\';
        $other .= '\\';

        return str_starts_with($one, $other) || str_starts_with($other, $one);
    }

    /**
     * Whether DoctrineBundle would discover the entities by itself, had the contexts no mapping.
     *
     * @param list<array<array-key, mixed>> $configs
     */
    private function discoversEntities(array $configs): bool
    {
        return array_all($configs, static fn (array $config): bool => !([] !== ($config['mappings'] ?? []) || false !== ($config['auto_mapping'] ?? false) || isset($config['auto_discover_entities'])));
    }
}
