<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Contract;

use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\Feedback;

/**
 * Where the feedback on the talks is kept.
 */
interface FeedbackRepository
{
    /**
     * Keeps the feedback, in the place of the one its author gave on the same talk before.
     *
     * @throws NotFound when the talk is gone
     */
    public function give(Feedback $feedback): void;

    /**
     * @param list<string> $talks
     *
     * @return array<string, list<Feedback>> by talk, in an order that says nothing of when each was given
     */
    public function ofTalks(array $talks): array;

    /**
     * The identifiers of the talks that have feedback, by pages.
     *
     * @return list<string>
     */
    public function talks(string $after, int $limit): array;

    /**
     * @param list<string> $authors their keyed hashes
     *
     * @return list<Feedback>
     */
    public function ofAuthors(array $authors): array;

    /**
     * @param list<string> $authors their keyed hashes
     */
    public function forgetAuthors(array $authors): int;
}
