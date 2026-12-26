<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Messenger;

use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Application\Contract\AttendeeDirectory;
use Phil\SpeakersBundle\Application\Message\SendToAttendee;
use Phil\SpeakersBundle\Domain\Contract\MessageRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerEventRepository;
use Phil\SpeakersBundle\Domain\Contract\SpeakerRepository;
use Phil\SpeakersBundle\Domain\Contract\TalkRepository;
use Phil\SpeakersBundle\Domain\Model\AttendeeMessage;
use Phil\SpeakersBundle\Domain\Model\Speaker;
use Phil\SpeakersBundle\Domain\Model\SpeakerEvent;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Phil\SpeakersBundle\Infrastructure\Mailer\SpeakerMail;
use Psr\Clock\ClockInterface;
use Symfony\Component\Mailer\MailerInterface;
use Throwable;

/**
 * Mails the message of a speaker to one attendee, once: the delivery is claimed first, and given back when the mail
 * fails, so that Messenger tries again. Who left the talk since, or has no address, is skipped.
 */
final readonly class SendToAttendeeHandler
{
    public function __construct(
        private MessageRepository $messages,
        private TalkRepository $talks,
        private SpeakerRepository $speakers,
        private SpeakerEventRepository $events,
        private AttendeeDirectory $directory,
        private SpeakerMail $mail,
        private ClockInterface $clock,
        private MailerInterface $mailer,
    ) {
    }

    public function __invoke(SendToAttendee $delivery): void
    {
        $message = $this->messages->get($delivery->message);
        $talk = $message instanceof AttendeeMessage ? $this->talks->get($message->talk) : null;

        if (!$message instanceof AttendeeMessage || !$talk instanceof Talk) {
            return;
        }

        $speaker = $this->speakers->get($message->speaker);
        $event = $this->events->get($talk->event);
        $attendee = $this->directory->find($talk, $delivery->attendee);

        if (!$speaker instanceof Speaker || !$event instanceof SpeakerEvent || !$attendee instanceof Attendee || null === $attendee->email) {
            return;
        }

        $email = $this->mail->message($message, $speaker, $talk, $event, $attendee, $attendee->email);

        if (!$this->messages->claim($message->id, $attendee->id, $this->clock->now())) {
            return;
        }

        try {
            $this->mailer->send($email);
        } catch (Throwable $throwable) {
            $this->messages->release($message->id, $attendee->id);

            throw $throwable;
        }
    }
}
