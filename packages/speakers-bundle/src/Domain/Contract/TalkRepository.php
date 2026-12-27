<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Contract;

use Closure;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\RoomNote;
use Phil\SpeakersBundle\Domain\Model\Slides;
use Phil\SpeakersBundle\Domain\Model\Talk;

/**
 * Where the talks, their speakers, their slides and the notes of the rooms are kept.
 */
interface TalkRepository
{
    /**
     * Adds the talk under the lock of its event.
     *
     * @param list<string> $speakers their identifiers, in the order of the programme
     *
     * @throws NotFound when the event is gone
     */
    public function add(Talk $talk, array $speakers): void;

    public function get(string $id): ?Talk;

    /**
     * @param list<string> $ids
     *
     * @return list<Talk> in no order
     */
    public function many(array $ids): array;

    /**
     * @return list<Talk> by time, those without one last
     */
    public function ofEvent(string $event): array;

    /**
     * @return list<Talk> the most recent first, those without a time last
     */
    public function ofSpeaker(string $speaker): array;

    /**
     * The identifiers of the speakers of each talk, in the order of the programme.
     *
     * @param list<string> $talks
     *
     * @return array<string, list<string>> by talk, one without a speaker left out
     */
    public function speakers(array $talks): array;

    /**
     * Reads the talk under a write lock, changes it and saves it, in one transaction.
     *
     * @param Closure(Talk): void $change
     *
     * @throws NotFound
     * @throws InputRefused when the change is refused
     */
    public function change(string $id, Closure $change): Talk;

    /**
     * Replaces the speakers of a talk.
     *
     * @param list<string> $speakers their identifiers, in the order of the programme
     *
     * @throws NotFound
     */
    public function assign(string $talk, array $speakers): void;

    /**
     * Takes a speaker off every talk, or off those of one event.
     */
    public function withdraw(string $speaker, ?string $event = null): void;

    /**
     * Removes a talk, its speakers, its slides, its feedback and its messages; the files of the slides are the
     * caller's.
     *
     * @return list<Slides>|null the slides removed, `null` when there is no such talk
     */
    public function remove(string $id): ?array;

    /**
     * Adds slides unless the talk has that many already, counted under the lock of the talk.
     *
     * @throws NotFound
     */
    public function addSlides(Slides $slides, int $max): bool;

    public function slides(string $id): ?Slides;

    /**
     * @param list<string> $talks
     *
     * @return array<string, list<Slides>> by talk, in the order they were added
     */
    public function slidesOf(array $talks): array;

    public function removeSlides(string $id): bool;

    public function saveRoomNote(RoomNote $note): void;

    public function removeRoomNote(string $event, string $room): void;

    /**
     * @return array<array-key, RoomNote> by room
     */
    public function roomNotes(string $event): array;
}
