<?php

declare(strict_types=1);

namespace Phil\AgeGateBundle\Application;

use Phil\AgeGate\AgeBrackets;
use Phil\AgeGate\AgeDecision;
use Phil\AgeGate\AgeDeclarations;
use Phil\AgeGate\AgeGate;
use Phil\AgeGate\AgeSignal;
use Phil\AgeGate\Exception\InvalidAgeBracket;
use Phil\AgeGate\Exception\InvalidAgeSignal;
use Phil\AgeGateBundle\Application\Contract\AgeRestrictedInterface;

/**
 * The site's brackets and the visitor's signal for the visit, which the voter, the Twig functions and the form's answer
 * share.
 */
final readonly class AgeCheck
{
    public function __construct(
        private AgeBrackets $brackets,
        private AgeDeclarations $declarations,
    ) {
    }

    /**
     * @throws InvalidAgeBracket when the minimum age is not one of the site's thresholds: a mistake of the application
     */
    public function decide(int|AgeRestrictedInterface $content): AgeDecision
    {
        $minimumAge = $content instanceof AgeRestrictedInterface ? $content->minimumAge() : $content;

        return new AgeGate($minimumAge, $this->brackets)->decide($this->declarations->current());
    }

    /**
     * @throws InvalidAgeSignal when the answer is not one of the brackets offered
     */
    public function declare(string $choice): AgeSignal
    {
        return $this->declarations->declare($choice);
    }

    public function hasSignal(): bool
    {
        return $this->declarations->current() instanceof AgeSignal;
    }

    public function brackets(): AgeBrackets
    {
        return $this->brackets;
    }
}
