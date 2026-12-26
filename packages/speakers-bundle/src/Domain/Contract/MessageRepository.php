<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Contract;

use DateTimeImmutable;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\AttendeeMessage;

/**
 * Where the messages to the attendees are kept, and to whom each was sent.
 */
interface MessageRepository
{
    /**
     * Adds the message unless the talk has that many already, counted under the lock of the talk.
     *
     * @throws NotFound when the talk is gone
     */
    public function add(AttendeeMessage $message, int $max): bool;

    public function get(string $id): ?AttendeeMessage;

    /**
     * @param list<string> $talks
     *
     * @return array<string, int> the number of messages by talk, one without any left out
     */
    public function counts(array $talks): array;

    /**
     * @return list<AttendeeMessage> the oldest first
     */
    public function ofSpeaker(string $speaker): array;

    public function remove(string $id): bool;

    /**
     * Records that the message goes to an attendee; `false` when it already did.
     */
    public function claim(string $message, string $attendee, DateTimeImmutable $now): bool;

    /**
     * Gives the claim back, when the mail failed.
     */
    public function release(string $message, string $attendee): void;

    /**
     * Removes the messages sent before a moment, with the record of whom each was sent to.
     */
    public function purge(DateTimeImmutable $before): int;

    public function forgetSpeaker(string $speaker): int;

    public function forgetAttendee(string $attendee): int;
}
