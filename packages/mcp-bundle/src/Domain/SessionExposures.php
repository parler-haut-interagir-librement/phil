<?php

declare(strict_types=1);

namespace Phil\McpBundle\Domain;

/**
 * What the tools called so far in one MCP session exposed the agent to.
 */
final readonly class SessionExposures
{
    /**
     * @param array<string, Exposure> $exposures by their value
     */
    private function __construct(
        private array $exposures,
    ) {
    }

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * Reads what a session stored; anything else than the values of `Exposure` is left out.
     */
    public static function fromStored(mixed $stored): self
    {
        if (!\is_array($stored)) {
            return self::none();
        }

        $exposures = [];

        foreach ($stored as $value) {
            $exposure = \is_string($value) ? Exposure::tryFrom($value) : null;

            if ($exposure instanceof Exposure) {
                $exposures[$exposure->value] = $exposure;
            }
        }

        return new self($exposures);
    }

    /**
     * @return list<string> the values to store, in the order of `Exposure`
     */
    public function toStored(): array
    {
        return array_values(array_map(
            static fn (Exposure $exposure): string => $exposure->value,
            array_filter(Exposure::cases(), $this->has(...)),
        ));
    }

    /**
     * @param iterable<Exposure> $exposures
     */
    public function with(iterable $exposures): self
    {
        $all = $this->exposures;

        foreach ($exposures as $exposure) {
            $all[$exposure->value] = $exposure;
        }

        return new self($all);
    }

    public function has(Exposure $exposure): bool
    {
        return isset($this->exposures[$exposure->value]);
    }

    /**
     * Whether the session holds private data, outside text and a way out together.
     */
    public function isLethal(): bool
    {
        return array_all(Exposure::cases(), $this->has(...));
    }
}
