<?php

declare(strict_types=1);

namespace Phil\AccessibilityInfoBundle\Domain\Contract;

use Phil\AccessibilityInfoBundle\Domain\Exception\InvalidAccessNeeds;
use Phil\AccessibilityInfoBundle\Domain\ValueObject\InfoKey;

/**
 * The sealed access needs of the participants of each venue or event: the store never holds them in the clear.
 */
interface AccessNeedsStore
{
    /**
     * Writes the sealed needs of the participant, replacing what they declared before.
     *
     * @throws InvalidAccessNeeds when the storage takes the participant for another, whose needs stay as they are
     */
    public function put(InfoKey $key, string $participant, string $sealed): void;

    public function get(InfoKey $key, string $participant): ?string;

    public function remove(InfoKey $key, string $participant): void;

    /**
     * @return array<array-key, string> the sealed needs by participant, a numeric identifier as an integer key as PHP keeps it
     */
    public function all(InfoKey $key): array;

    /**
     * @return array<array-key, string> the sealed needs of one participant by key, a numeric key as an integer
     */
    public function ofParticipant(string $participant): array;
}
