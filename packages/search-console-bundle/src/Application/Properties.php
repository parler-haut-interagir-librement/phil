<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Application;

use Phil\SearchConsole\SearchConsoleClient;
use Phil\SearchConsoleBundle\Domain\Exception\UnknownProperty;
use Phil\SearchConsoleBundle\Domain\ValueObject\PropertySettings;
use Psr\Container\ContainerInterface;

/**
 * The properties of the configuration, by name, each with the client that reads it with its own credentials. A client
 * is built the first time it is asked for: a property whose key is missing troubles no other.
 */
final readonly class Properties
{
    /** @var array<string, PropertySettings> */
    private array $settings;

    /**
     * @param list<PropertySettings> $settings
     * @param ContainerInterface     $clients  the SearchConsoleClient of each property, by its name
     */
    public function __construct(
        array $settings,
        private ContainerInterface $clients,
    ) {
        $byName = [];

        foreach ($settings as $one) {
            $byName[$one->name] = $one;
        }

        $this->settings = $byName;
    }

    /**
     * The names of the properties, in the order of the configuration.
     *
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->settings);
    }

    /**
     * @throws UnknownProperty
     */
    public function settings(string $name): PropertySettings
    {
        return $this->settings[$name] ?? throw UnknownProperty::named($name);
    }

    /**
     * @throws UnknownProperty
     */
    public function client(string $name): SearchConsoleClient
    {
        $this->settings($name);
        $client = $this->clients->get($name);
        \assert($client instanceof SearchConsoleClient);

        return $client;
    }
}
