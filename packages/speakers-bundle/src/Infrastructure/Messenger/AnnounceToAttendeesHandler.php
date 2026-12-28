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
use Throwable;

/**
 * Reads the attendees of the talk page by page and hands the message on, once per attendee. One that fails does not
 * hold the others back; the failure is thrown at the end, so that Messenger tries again. Handled again, it hands the
 * message to all of them again: the delivery of each is claimed once.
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
        $failure = null;

        do {
            $attendees = $this->directory->attendees($talk, self::PAGE, $after);

            foreach ($attendees as $attendee) {
                if (null !== $attendee->email) {
                    try {
                        $this->bus->dispatch(new SendToAttendee($message->id, $attendee->id));
                    } catch (Throwable $throwable) {
                        $failure ??= $throwable;
                    }
                }
            }

            $before = $after;
            $last = array_last($attendees);
            $after = $last instanceof Attendee ? $last->id : null;
            // A directory that ignores the cursor would give the same page for ever.
        } while (null !== $after && $after !== $before);

        if ($failure instanceof Throwable) {
            throw $failure;
        }
    }
}
