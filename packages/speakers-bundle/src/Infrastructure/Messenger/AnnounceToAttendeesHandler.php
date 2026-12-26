<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Infrastructure\Messenger;

use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Application\Contract\AttendeeDirectory;
use Phil\SpeakersBundle\Application\Message\AnnounceToAttendees;
use Phil\SpeakersBundle\Application\Message\SendToAttendee;
use Phil\SpeakersBundle\Domain\Contract\MessageRepository;
use Phil\SpeakersBundle\Domain\Contract\TalkRepository;
use Phil\SpeakersBundle\Domain\Model\AttendeeMessage;
use Phil\SpeakersBundle\Domain\Model\Talk;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Reads the attendees of the talk page by page and hands the message on, once per attendee. Handled again after a
 * failure, it hands it to all of them again: the delivery of each is claimed once.
 */
final readonly class AnnounceToAttendeesHandler
{
    private const int PAGE = 200;

    public function __construct(
        private MessageRepository $messages,
        private TalkRepository $talks,
        private AttendeeDirectory $directory,
        private MessageBusInterface $bus,
    ) {
    }

    public function __invoke(AnnounceToAttendees $announcement): void
    {
        $message = $this->messages->get($announcement->message);
        $talk = $message instanceof AttendeeMessage ? $this->talks->get($message->talk) : null;

        if (!$message instanceof AttendeeMessage || !$talk instanceof Talk) {
            return;
        }

        $after = null;

        do {
            $attendees = $this->directory->attendees($talk, self::PAGE, $after);

            foreach ($attendees as $attendee) {
                if (null !== $attendee->email) {
                    $this->bus->dispatch(new SendToAttendee($message->id, $attendee->id));
                }
            }

            $before = $after;
            $last = array_last($attendees);
            $after = $last instanceof Attendee ? $last->id : null;
            // A directory that ignores the cursor would give the same page for ever.
        } while (null !== $after && $after !== $before);
    }
}
