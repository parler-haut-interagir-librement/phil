<?php

declare(strict_types=1);

namespace Phil\Ranking;

use DateTimeImmutable;
use Phil\Ranking\Exception\InvalidInput;

/**
 * What the library knows of an entry to rank: a thread, an idea, a question, a roadmap item. Only public signals count:
 * the votes, the publication, the latest activity and the size of the community. Nothing hidden — time spent, hovering,
 * the author's reputation — enters a key.
 */
final readonly class Entry
{
    public const int MAX_ID_BYTES = 255;

    /** The largest vote or member count, far above any real one, so that no sum overflows. */
    public const int MAX_COUNT = 1_000_000_000_000;

    /**
     * @param string                 $id               the application's identifier of the entry, 1 to 255 bytes
     * @param int                    $upvotes          the votes for, 0 or more
     * @param int                    $downvotes        the votes against, 0 or more
     * @param DateTimeImmutable      $publishedAt      when the entry was published
     * @param DateTimeImmutable|null $lastActivityAt   the latest comment or answer, null when there is none
     * @param int                    $communityMembers the active members of the entry's community, for the scaled sort; 0 when
     *                                                 unknown
     *
     * @throws InvalidInput
     */
    public function __construct(
        public string $id,
        public int $upvotes,
        public int $downvotes,
        public DateTimeImmutable $publishedAt,
        public ?DateTimeImmutable $lastActivityAt = null,
        public int $communityMembers = 0,
    ) {
        if ('' === $id || \strlen($id) > self::MAX_ID_BYTES) {
            throw InvalidInput::because(\sprintf('An entry identifier is 1 to %d bytes.', self::MAX_ID_BYTES));
        }

        foreach (['upvotes' => $upvotes, 'downvotes' => $downvotes, 'community members' => $communityMembers] as $name => $count) {
            if ($count < 0 || $count > self::MAX_COUNT) {
                throw InvalidInput::because(\sprintf('The %s of an entry are 0 to %d.', $name, self::MAX_COUNT));
            }
        }
    }

    /**
     * The votes for minus the votes against.
     */
    public function score(): int
    {
        return $this->upvotes - $this->downvotes;
    }

    /**
     * Every vote, for or against.
     */
    public function votes(): int
    {
        return $this->upvotes + $this->downvotes;
    }
}
