<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Application\Contract;

/**
 * The facts an application gives the rules of a scope about a subject — a course, a product, a page — and the person
 * signed in. The bundle tags every implementation `phil_rules.fact_provider` by autoconfiguration and joins their
 * facts; two providers giving the same fact in one scope are refused.
 *
 * An implementation keeps nothing from one call to the next, so that one instance serves every request of a worker.
 */
interface FactProviderInterface
{
    /**
     * The facts by name, each a value or a closure without parameters computed the first time a condition reads it; an
     * empty array for a scope or a subject the provider does not serve.
     *
     * @param string|null $userIdentifier the identifier Symfony Security knows the person by, null for nobody signed in
     *
     * @return array<string, mixed>
     */
    public function facts(string $scope, mixed $subject, ?string $userIdentifier): array;
}
