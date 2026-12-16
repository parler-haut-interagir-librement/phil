<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements;

use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Internal\Name;

/**
 * Which features a source's levels grant: chosen levels, any paid membership, or both. Levels are mapped rather than
 * amounts, since a minimum amount in one currency fails a campaign that charges in another.
 */
final readonly class FeatureMap
{
    /**
     * @param array<array-key, list<string>> $byLevel keyed by level id, which PHP keeps as an integer when it is a number
     * @param list<string>                   $anyPaid
     */
    private function __construct(
        public string $source,
        public array $byLevel,
        public array $anyPaid,
    ) {
    }

    /**
     * @param array<array-key, list<string>> $byLevel the features of each level, by the level's id on the platform
     * @param list<string>                   $anyPaid the features of every member who paid, whatever the level
     *
     * @throws InvalidEntitlement when a name breaks its rule
     */
    public static function of(string $source, array $byLevel = [], array $anyPaid = []): self
    {
        $levels = [];

        foreach ($byLevel as $level => $features) {
            // PHP turns the key "123" into an integer: Patreon's tier ids are numbers.
            $levels[Name::id((string) $level, 'level')] = self::features($features);
        }

        return new self(Name::key($source, 'source'), $levels, self::features($anyPaid));
    }

    /**
     * The features the membership grants while it holds, sorted, each once; none for a member who never paid or
     * whose payment was revoked.
     *
     * @return list<string>
     *
     * @throws InvalidEntitlement when the membership comes from another source
     */
    public function featuresOf(Membership $membership): array
    {
        if ($membership->source !== $this->source) {
            throw InvalidEntitlement::because(\sprintf('the membership comes from "%s", the map is for "%s"', $membership->source, $this->source));
        }

        if (!$membership->status->hasPaid()) {
            return [];
        }

        $features = $this->anyPaid;

        foreach ($membership->levels as $level) {
            $features = [...$features, ...$this->byLevel[$level] ?? []];
        }

        return self::features($features);
    }

    /**
     * @param list<string> $features
     *
     * @return list<string>
     */
    private static function features(array $features): array
    {
        foreach ($features as $feature) {
            Name::key($feature, 'feature');
        }

        $features = array_unique($features);
        sort($features);

        return $features;
    }
}
