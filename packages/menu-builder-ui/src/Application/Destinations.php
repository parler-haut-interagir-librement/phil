<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Application;

use Phil\MenuBuilderUi\Application\Contract\DestinationProvider;
use Phil\MenuBuilderUi\Domain\ValueObject\Destination;

/**
 * The destinations of every provider. When two give the same identifier, the first provider's is kept.
 */
final readonly class Destinations
{
    /**
     * @param iterable<DestinationProvider> $providers
     */
    public function __construct(
        private iterable $providers = [],
    ) {
    }

    public function offer(string $search, string $locale, int $limit): DestinationChoices
    {
        $found = [];

        foreach ($this->providers as $provider) {
            foreach ($provider->offer($search, $locale, $limit + 1) as $destination) {
                if (isset($found[$destination->id])) {
                    continue;
                }

                if (\count($found) === $limit) {
                    return new DestinationChoices(array_values($found), true);
                }

                $found[$destination->id] = $destination;
            }
        }

        return new DestinationChoices(array_values($found));
    }

    /**
     * @param list<string> $ids
     *
     * @return array<string, Destination> by identifier, those that exist
     */
    public function find(array $ids, ?string $locale): array
    {
        if ([] === $ids) {
            return [];
        }

        $found = [];

        foreach ($this->providers as $provider) {
            foreach ($provider->find($ids, $locale) as $destination) {
                if (\in_array($destination->id, $ids, true)) {
                    $found[$destination->id] ??= $destination;
                }
            }
        }

        return $found;
    }
}
