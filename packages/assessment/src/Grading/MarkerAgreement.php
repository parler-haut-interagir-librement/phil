<?php

declare(strict_types=1);

namespace Phil\Assessment\Grading;

use Phil\Assessment\Score\Decimal;

/**
 * How two markers who marked the same copies agree: the exact agreement on the copies both marked, the disagreements
 * to read again, and apart from them the copies still awaiting their second mark. As `kappa2` of R's irr does, a copy
 * one marker has not marked yet is left out of the comparison rather than counted as a disagreement; unlike it, the
 * share is the plain exact agreement, which markers read without a correction for chance. Copies are listed in the
 * order of their identifiers.
 */
final readonly class MarkerAgreement
{
    /**
     * @param list<string>       $agreed        the copies both markers gave the same mark
     * @param list<Disagreement> $disagreements
     * @param list<string>       $awaiting      the copies only one marker has marked
     */
    private function __construct(
        public array $agreed,
        public array $disagreements,
        public array $awaiting,
    ) {
    }

    /**
     * @param array<array-key, Decimal> $first  the first marker's marks, by copy
     * @param array<array-key, Decimal> $second the second marker's marks, by copy
     */
    public static function of(array $first, array $second): self
    {
        $copies = array_map(strval(...), array_keys($first + $second));
        sort($copies, \SORT_STRING);
        $agreed = [];
        $disagreements = [];
        $awaiting = [];

        foreach ($copies as $copy) {
            $one = $first[$copy] ?? null;
            $other = $second[$copy] ?? null;

            if (null === $one || null === $other) {
                $awaiting[] = $copy;
            } elseif ($one->equals($other)) {
                $agreed[] = $copy;
            } else {
                $disagreements[] = new Disagreement($copy, $one, $other);
            }
        }

        return new self($agreed, $disagreements, $awaiting);
    }

    /**
     * The copies both markers marked.
     */
    public function comparable(): int
    {
        return \count($this->agreed) + \count($this->disagreements);
    }

    /**
     * The exact agreement in percent, rounded to the millionth: 12 copies of 16 give 75. Null while no copy has both
     * marks.
     */
    public function percent(): ?Decimal
    {
        $comparable = $this->comparable();

        return 0 === $comparable ? null : Decimal::fromInt(100 * \count($this->agreed))->dividedBy($comparable);
    }
}
