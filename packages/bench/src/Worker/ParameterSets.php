<?php

declare(strict_types=1);

namespace Phil\Bench\Worker;

use Phil\Bench\Exception\InvalidBenchmark;
use ReflectionClass;

/**
 * The parameter sets of a subject, by name. Each process asks the providers again instead of receiving the sets, so a set
 * may hold what cannot be serialized: a closure, a connection, an object graph.
 *
 * @internal
 */
final class ParameterSets
{
    /**
     * @param ReflectionClass<object> $class
     * @param non-empty-list<string>  $providers
     *
     * @return non-empty-array<array<array-key, mixed>>
     */
    public static function of(ReflectionClass $class, array $providers): array
    {
        $combined = null;

        foreach ($providers as $provider) {
            $sets = self::provided($class, $provider);

            if (null === $combined) {
                $combined = $sets;

                continue;
            }

            $previous = $combined;
            $combined = [];

            foreach ($previous as $name => $parameters) {
                foreach ($sets as $other => $more) {
                    $combined[$name.','.$other] = array_merge($parameters, $more);
                }
            }
        }

        return $combined;
    }

    /**
     * @param ReflectionClass<object> $class
     *
     * @return non-empty-array<array<array-key, mixed>>
     */
    private static function provided(ReflectionClass $class, string $provider): array
    {
        $label = $class->name.'::'.$provider.'()';

        if (!$class->hasMethod($provider)) {
            throw new InvalidBenchmark(\sprintf('The parameter provider %s does not exist.', $label));
        }

        $method = $class->getMethod($provider);
        $provided = $method->invoke($method->isStatic() ? null : $class->newInstance());

        if (!is_iterable($provided)) {
            throw new InvalidBenchmark(\sprintf('%s returns the parameter sets as an array or a generator, %s returned.', $label, get_debug_type($provided)));
        }

        $sets = [];

        foreach ($provided as $name => $parameters) {
            if (!\is_int($name) && (!\is_string($name) || !mb_check_encoding($name, 'UTF-8'))) {
                throw new InvalidBenchmark(\sprintf('%s names a parameter set with something else than an integer or a UTF-8 string.', $label));
            }

            if (!\is_array($parameters)) {
                throw new InvalidBenchmark(\sprintf('The parameter set "%s" of %s is not an array.', $name, $label));
            }

            if (isset($sets[$name])) {
                throw new InvalidBenchmark(\sprintf('%s provides the parameter set "%s" twice.', $label, $name));
            }

            $sets[$name] = $parameters;
        }

        if ([] === $sets) {
            throw new InvalidBenchmark(\sprintf('%s provides no parameter set.', $label));
        }

        return $sets;
    }
}
