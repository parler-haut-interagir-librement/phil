<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Text;

/**
 * A message a speaker wrote to the attendees of their talk.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_speakers_message_talk', columns: ['talk_id'])]
#[ORM\Index(name: 'phil_speakers_message_speaker', columns: ['speaker_id'])]
#[ORM\Index(name: 'phil_speakers_message_sent', columns: ['sent_at'])]
final class AttendeeMessage
{
    public const string TABLE = 'phil_speakers_message';

    public const int MAX_SUBJECT = 150;

    public const int MAX_BODY = 5000;

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
    public readonly string $id;

    #[ORM\Column(name: 'talk_id', length: 36, options: ['fixed' => true])]
    public readonly string $talk;

    #[ORM\Column(name: 'speaker_id', length: 36, options: ['fixed' => true])]
    public readonly string $speaker;

    #[ORM\Column(name: 'subject', length: self::MAX_SUBJECT)]
    public readonly string $subject;

    #[ORM\Column(name: 'body', type: 'text')]
    public readonly string $body;

    #[ORM\Column(name: 'sent_at', type: 'datetime_utc_immutable')]
    public readonly DateTimeImmutable $sentAt;

    /**
     * @throws InputRefused when the subject or the body is empty or past its bound
     */
    public function __construct(string $id, string $talk, string $speaker, string $subject, string $body, DateTimeImmutable $now)
    {
        $this->id = Text::uuid($id);
        $this->talk = Text::uuid($talk);
        $this->speaker = Text::uuid($speaker);
        $this->subject = Text::line($subject, self::MAX_SUBJECT);
        $this->body = Text::optionalText($body, self::MAX_BODY) ?? throw InputRefused::because(Refusal::Text, ['%max%' => self::MAX_BODY]);
        $this->sentAt = Text::utc($now);
    }
}
