<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Application;

use Phil\Rules\Fact\Facts;
use Phil\RulesBundle\Application\Contract\FactProviderInterface;
use Phil\RulesBundle\Application\Exception\ConflictingFact;

/**
 * Joins the facts the application's providers give about a subject in one scope, with the facts the caller passes
 * first. A fact two sources give is refused rather than settled by the order of the tags.
 */
final readonly class ScopeFacts
{
    /**
     * @param iterable<FactProviderInterface> $providers
     */
    public function __construct(
        private iterable $providers = [],
    ) {
    }

    /**
     * @param array<string, mixed> $given the caller's own facts, each a value or a closure
     *
     * @throws ConflictingFact when two sources give the same fact
     */
    public function of(string $scope, mixed $subject, ?string $userIdentifier, array $given = []): Facts
    {
        $facts = $given;

        foreach ($this->providers as $provider) {
            foreach ($provider->facts($scope, $subject, $userIdentifier) as $name => $fact) {
                if (\array_key_exists($name, $facts)) {
                    throw ConflictingFact::named($name, $scope);
                }

                $facts[$name] = $fact;
            }
        }

        return Facts::of($facts);
    }
}
