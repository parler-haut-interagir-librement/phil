<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Phil\SecretsRotation\Exception\InvalidConfiguration;
use Phil\SecretsRotation\Exception\UnknownSecret;
use Traversable;

/**
 * Every secret of the application, each declared once: a list rather than a count, 256 at most.
 *
 * @implements IteratorAggregate<int, SecretDefinition>
 */
final readonly class Inventory implements IteratorAggregate, Countable
{
    public const int MAX_SECRETS = 256;

    /** @var list<SecretDefinition> */
    private array $definitions;

    /** @var array<string, SecretDefinition> keyed by name; a name of digits only becomes an integer key */
    private array $byName;

    public function __construct(SecretDefinition ...$definitions)
    {
        if (\count($definitions) > self::MAX_SECRETS) {
            throw InvalidConfiguration::because(\sprintf('an inventory declares %d secrets at most; got %d', self::MAX_SECRETS, \count($definitions)));
        }

        $byName = [];

        foreach ($definitions as $definition) {
            if (isset($byName[$definition->name])) {
                throw InvalidConfiguration::because(\sprintf('the inventory declares secret "%s" twice', $definition->name));
            }

            $byName[$definition->name] = $definition;
        }

        $this->definitions = array_values($definitions);
        $this->byName = $byName;
    }

    public function has(string $name): bool
    {
        return isset($this->byName[$name]);
    }

    /**
     * @throws UnknownSecret
     */
    public function get(string $name): SecretDefinition
    {
        return $this->byName[$name] ?? throw UnknownSecret::undeclared($name);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(static fn (SecretDefinition $definition): string => $definition->name, $this->definitions);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->definitions);
    }

    public function count(): int
    {
        return \count($this->definitions);
    }
}
