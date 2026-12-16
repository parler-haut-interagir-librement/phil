<?php

declare(strict_types=1);

namespace Phil\AgeGate;

use Phil\AgeGate\Exception\InvalidAgeSignal;
use Psr\Clock\ClockInterface;

/**
 * The visitor's age signal for the visit. The first answer stands: going back to answer again changes nothing, so a
 * refusal is not undone in the same session. Only a stronger method, from a platform or a proof, replaces it.
 */
final readonly class AgeDeclarations
{
    public function __construct(
        private AgeBrackets $brackets,
        private AgeSignalStore $store,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Records the bracket the visitor chose, unless a signal already stands, and gives the signal that stands.
     *
     * @throws InvalidAgeSignal when the answer is not one of the brackets offered
     */
    public function declare(string $choice): AgeSignal
    {
        return $this->accept(new AgeSignal($this->brackets->choose($choice), AssuranceMethod::SelfDeclaration, $this->clock->now()));
    }

    /**
     * Records a signal obtained elsewhere if it is stronger than the one that stands, and gives the signal that stands.
     */
    public function accept(AgeSignal $signal): AgeSignal
    {
        $standing = $this->store->load();

        if ($standing instanceof AgeSignal && !$signal->method->isStrongerThan($standing->method)) {
            return $standing;
        }

        $this->store->save($signal);

        return $signal;
    }

    public function current(): ?AgeSignal
    {
        return $this->store->load();
    }
}
