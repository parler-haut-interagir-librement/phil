<?php

declare(strict_types=1);

namespace Phil\GuardianConsentBundle\Application;

use Phil\GuardianConsent\ConsentRequest;
use Phil\GuardianConsent\Exception\InvalidConfiguration;
use Phil\GuardianConsent\Exception\InvalidConsent;
use Phil\GuardianConsent\Feature;

/**
 * The features the site offers to consent to, each with the label its pages show, in the order the configuration
 * gives them. The member chooses among them; a guardian's answer reads only the features of its request, which an
 * older catalog may have offered.
 */
final readonly class FeatureCatalog
{
    /** @var non-empty-array<string, string> */
    public array $labels;

    /**
     * @param array<array-key, string> $labels the label of each feature, by its name
     *
     * @throws InvalidConfiguration when no feature is offered, more than 64 are, or a name is not a feature's
     */
    public function __construct(array $labels)
    {
        if ([] === $labels || \count($labels) > ConsentRequest::MAX_FEATURES) {
            throw InvalidConfiguration::because(\sprintf('The site offers 1 to %d features to consent to.', ConsentRequest::MAX_FEATURES));
        }

        $checked = [];

        foreach ($labels as $name => $label) {
            try {
                $checked[new Feature((string) $name)->name] = $label;
            } catch (InvalidConsent $invalidConsent) {
                throw InvalidConfiguration::because($invalidConsent->getMessage());
            }
        }

        $this->labels = $checked;
    }

    /**
     * @return non-empty-list<Feature>
     */
    public function all(): array
    {
        return array_map(static fn (string $name): Feature => new Feature($name), array_keys($this->labels));
    }

    /**
     * The features of the catalog the names choose, in the catalog's order.
     *
     * @param list<string> $names
     *
     * @return list<Feature>
     *
     * @throws InvalidConsent when a name is not a feature the site offers
     */
    public function pick(array $names): array
    {
        foreach ($names as $name) {
            if (!isset($this->labels[$name])) {
                throw InvalidConsent::because('A feature chosen is not one the site offers.');
            }
        }

        return array_values(array_filter($this->all(), static fn (Feature $feature): bool => \in_array($feature->name, $names, true)));
    }
}
