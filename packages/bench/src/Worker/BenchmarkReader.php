<?php

declare(strict_types=1);

namespace Phil\Bench\Worker;

use Phil\Bench\Attribute\AfterMethods;
use Phil\Bench\Attribute\BeforeMethods;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;
use Phil\Bench\Attribute\Warmup;
use Phil\Bench\Attribute\WorkerMode;
use Phil\Bench\Exception\InvalidBenchmark;
use Phil\Bench\Variant;
use ReflectionClass;
use ReflectionMethod;

/**
 * Reads what a file measures: the public methods named `bench*` of its classes, and their attributes. An attribute of
 * the method replaces the one of the class, which replaces the one of a parent class.
 *
 * @internal
 */
final class BenchmarkReader
{
    private const string ANNOTATIONS = '/^[\s\/*]*@(?:Revs|Iterations|Warmup|ParamProviders|BeforeMethods|AfterMethods|Groups)\b/m';

    /**
     * @return list<Variant>
     */
    public static function read(string $file): array
    {
        $real = realpath($file);

        if (false === $real) {
            throw new InvalidBenchmark(\sprintf('No file at "%s".', $file));
        }

        require_once $real;

        $variants = [];

        // The autoloader may have loaded the file already: its classes are found by where they are declared.
        foreach (get_declared_classes() as $name) {
            $class = new ReflectionClass($name);

            if ($class->getFileName() === $real && $class->isInstantiable() && !$class->isAnonymous()) {
                array_push($variants, ...self::variants($class, $real));
            }
        }

        return $variants;
    }

    /**
     * @param ReflectionClass<object> $class
     *
     * @return list<Variant>
     */
    private static function variants(ReflectionClass $class, string $file): array
    {
        $variants = [];

        foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (!str_starts_with($method->name, 'bench')) {
                continue;
            }

            self::refuseAnnotations($class, $method);
            $before = self::attribute($method, $class, BeforeMethods::class)->methods ?? [];
            $after = self::attribute($method, $class, AfterMethods::class)->methods ?? [];

            $workerMode = self::attribute($method, $class, WorkerMode::class);
            $reset = $workerMode->reset ?? '';

            foreach ([...$before, ...$after, ...('' === $reset ? [] : [$reset])] as $hook) {
                if (!$class->hasMethod($hook) || !$class->getMethod($hook)->isPublic()) {
                    throw new InvalidBenchmark(\sprintf('%s has no public method %s(), which %s() names.', $class->name, $hook, $method->name));
                }
            }

            $providers = self::providers($class, $method);
            $sets = [] === $providers ? [''] : array_map(strval(...), array_keys(ParameterSets::of($class, $providers)));

            foreach ($sets as $set) {
                $variants[] = new Variant(
                    $file,
                    $class->name,
                    $method->name,
                    $set,
                    self::attribute($method, $class, Revs::class)->revolutions ?? Variant::DEFAULT_REVOLUTIONS,
                    self::attribute($method, $class, Iterations::class)->iterations ?? Variant::DEFAULT_ITERATIONS,
                    self::attribute($method, $class, Warmup::class)->revolutions ?? Variant::DEFAULT_WARMUP,
                    self::attribute($method, $class, Groups::class)->names ?? [],
                    $before,
                    $after,
                    $workerMode,
                );
            }
        }

        return $variants;
    }

    /**
     * @param ReflectionClass<object> $class
     *
     * @return list<string>
     */
    public static function providers(ReflectionClass $class, ReflectionMethod $method): array
    {
        return self::attribute($method, $class, ParamProviders::class)->methods ?? [];
    }

    /**
     * @template T of object
     *
     * @param ReflectionClass<object> $class
     * @param class-string<T>         $attribute
     *
     * @return T|null
     */
    private static function attribute(ReflectionMethod $method, ReflectionClass $class, string $attribute): ?object
    {
        $found = $method->getAttributes($attribute);

        for ($owner = $class; [] === $found && false !== $owner; $owner = $owner->getParentClass()) {
            $found = $owner->getAttributes($attribute);
        }

        return [] === $found ? null : $found[0]->newInstance();
    }

    /**
     * A PHPBench annotation left in a docblock would be ignored, and the benchmark measured with other settings than the
     * ones it shows.
     *
     * @param ReflectionClass<object> $class
     */
    private static function refuseAnnotations(ReflectionClass $class, ReflectionMethod $method): void
    {
        foreach ([$class, $method] as $documented) {
            if (1 === preg_match(self::ANNOTATIONS, (string) $documented->getDocComment())) {
                throw new InvalidBenchmark(\sprintf('%s::%s() is set by annotations in a docblock: write them as attributes of Phil\Bench\Attribute.', $class->name, $method->name));
            }
        }
    }
}
