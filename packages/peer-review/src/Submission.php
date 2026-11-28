<?php

declare(strict_types=1);

namespace Phil\PeerReview;

use DateTimeImmutable;
use DateTimeInterface;
use Phil\PeerReview\Exception\InvalidInput;
use Phil\PeerReview\Internal\Identifier;
use Phil\PeerReview\Internal\Utc;

/**
 * A work handed in by one author — a person or a team, named by a stable identifier. The work itself stays in the
 * application, named by its reference; handing it in again replaces it.
 */
final readonly class Submission
{
    public const int MAX_REFERENCE_LENGTH = 2_048;

    public string $activity;

    public string $id;

    public string $author;

    public DateTimeImmutable $submittedAt;

    /**
     * @param string|null $reference where the application keeps the work: a file, a page, an address
     *
     * @throws InvalidInput
     */
    public function __construct(
        string $activity,
        string $id,
        string $author,
        public ?string $reference,
        DateTimeInterface $submittedAt,
    ) {
        $this->activity = Identifier::check($activity, 'activity');
        $this->id = Identifier::check($id, 'submission');
        $this->author = Identifier::check($author, 'author');

        if (null !== $reference && ('' === $reference || \strlen($reference) > self::MAX_REFERENCE_LENGTH || 1 === preg_match('/[\x00-\x1F\x7F]/', $reference))) {
            throw InvalidInput::because(\sprintf('The reference of a work is 1 to %d bytes without control characters.', self::MAX_REFERENCE_LENGTH));
        }

        $this->submittedAt = Utc::of($submittedAt);
    }
}
