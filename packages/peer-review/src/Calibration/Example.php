<?php

declare(strict_types=1);

namespace Phil\PeerReview\Calibration;

use Phil\PeerReview\Exception\InvalidInput;
use Phil\PeerReview\Internal\Identifier;
use Phil\ProposalReview\Score;

/**
 * A pre-graded example: a work the teachers have assessed, whose scores are the reference a reviewer must come close to.
 * The work itself stays in the application, named by its reference.
 */
final readonly class Example
{
    public string $id;

    /** @var non-empty-list<Score> */
    public array $reference;

    /**
     * @param list<Score> $reference the teachers' scores, one per criterion of the rubric
     *
     * @throws InvalidInput
     */
    public function __construct(string $id, array $reference)
    {
        $this->id = Identifier::check($id, 'example');

        if ([] === $reference) {
            throw InvalidInput::because(\sprintf('Example "%s" has its reference scores.', $id));
        }

        $this->reference = $reference;
    }
}
