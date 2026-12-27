<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Model;

use Doctrine\ORM\Mapping as ORM;

/**
 * One of the speakers of a talk, in the order the programme names them.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_speakers_talk_speaker_speaker', columns: ['speaker_id'])]
final class TalkSpeaker
{
    public const string TABLE = 'phil_speakers_talk_speaker';

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'talk_id', length: 36, options: ['fixed' => true])]
        public readonly string $talk,
        #[ORM\Id]
        #[ORM\Column(name: 'speaker_id', length: 36, options: ['fixed' => true])]
        public readonly string $speaker,
        #[ORM\Column(name: 'place', type: 'smallint')]
        public readonly int $place,
    ) {
    }
}
