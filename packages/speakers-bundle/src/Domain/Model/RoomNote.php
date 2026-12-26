<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Text;

/**
 * What the speakers of a room need to know and the public does not: the adapter to ask for, the door to use.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
final class RoomNote
{
    public const string TABLE = 'phil_speakers_room_note';

    public const int MAX_NOTE = 2000;

    #[ORM\Id]
    #[ORM\Column(name: 'event_id', length: 64)]
    public readonly string $event;

    #[ORM\Id]
    #[ORM\Column(name: 'room', length: Talk::MAX_ROOM)]
    public readonly string $room;

    #[ORM\Column(name: 'note', type: 'text')]
    private string $note = '';

    /**
     * @throws InputRefused
     */
    public function __construct(string $event, string $room, string $note)
    {
        $this->event = Text::identifier($event);
        $this->room = Text::line($room, Talk::MAX_ROOM);
        $this->rewrite($note);
    }

    /**
     * @throws InputRefused
     */
    public function rewrite(string $note): void
    {
        $this->note = Text::optionalText($note, self::MAX_NOTE) ?? '';
    }

    public function note(): string
    {
        return $this->note;
    }
}
