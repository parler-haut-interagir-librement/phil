<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Fixtures;

use Override;
use Phil\RulesBundle\Application\Contract\FactProviderInterface;

/**
 * A fact provider that gives the same facts to every call and records what it was asked.
 */
final class RecordingFacts implements FactProviderInterface
{
    /** @var list<array{string, mixed, ?string}> */
    public array $asked = [];

    /**
     * @param array<string, mixed> $facts
     */
    public function __construct(
        private readonly array $facts = [],
    ) {
    }

    #[Override]
    public function facts(string $scope, mixed $subject, ?string $userIdentifier): array
    {
        $this->asked[] = [$scope, $subject, $userIdentifier];

        return $this->facts;
    }
}
