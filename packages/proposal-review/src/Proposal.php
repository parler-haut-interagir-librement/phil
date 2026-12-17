<?php

declare(strict_types=1);

namespace Phil\ProposalReview;

use Phil\ProposalReview\Exception\InvalidInput;
use Phil\ProposalReview\Internal\Identifier;

/**
 * What the jury evaluates, named by the application's identifier — a talk, an application, an entry —, with its
 * authors' identifiers, which the board uses for conflicts of interest and hides from reviewers in a blind campaign.
 * Its content stays in the application, which names each version the jury must score again by a new revision.
 */
final readonly class Proposal
{
    public const int MAX_AUTHORS = 50;

    public const int MAX_REVISION = 1000;

    public string $campaign;

    public string $id;

    /** @var list<string> */
    public array $authors;

    /**
     * @param list<string> $authors
     * @param int          $revision the version reviews are given for, from 1; an author's correction adds one
     *
     * @throws InvalidInput
     */
    public function __construct(string $campaign, string $id, array $authors, public int $revision = 1)
    {
        $this->campaign = Identifier::check($campaign, 'campaign');
        $this->id = Identifier::check($id, 'proposal');

        if (\count($authors) > self::MAX_AUTHORS) {
            throw InvalidInput::because(\sprintf('A proposal has at most %d authors.', self::MAX_AUTHORS));
        }

        $this->authors = Identifier::unique($authors, 'author');

        if ($revision < 1 || $revision > self::MAX_REVISION) {
            throw InvalidInput::because(\sprintf('A proposal revision is 1 to %d.', self::MAX_REVISION));
        }
    }

    public function isAuthoredBy(string $person): bool
    {
        return \in_array($person, $this->authors, true);
    }

    /**
     * The next version, with the same authors.
     *
     * @throws InvalidInput past the last revision
     */
    public function revised(): self
    {
        return new self($this->campaign, $this->id, $this->authors, $this->revision + 1);
    }
}
