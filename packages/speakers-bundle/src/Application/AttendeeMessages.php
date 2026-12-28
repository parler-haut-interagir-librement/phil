<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application;

use DateTimeImmutable;
use Phil\SpeakersBundle\Application\Contract\AttendeeDirectory;
use Phil\SpeakersBundle\Application\Message\AnnounceToAttendees;
use Phil\SpeakersBundle\Domain\Contract\MessageRepository;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Event\AttendeesMessaged;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Exception\NotFound;
use Phil\SpeakersBundle\Domain\Model\AttendeeMessage;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\Exception\TransportException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

/**
 * The messages a speaker writes to the attendees of their talk, so many per talk at most. They go through Messenger,
 * one mail per attendee; the speaker never sees an address.
 */
final readonly class AttendeeMessages
{
    public function __construct(
        private MessageRepository $messages,
        private ClockInterface $clock,
        private ?AttendeeDirectory $directory = null,
        private ?MessageBusInterface $bus = null,
        private ?EventDispatcherInterface $dispatcher = null,
        public int $perTalk = 5,
    ) {
    }

    /**
     * Whether speakers may write to their attendees: the application has a directory of them, and Messenger.
     */
    public function areOn(): bool
    {
        return $this->perTalk > 0 && $this->directory instanceof AttendeeDirectory && $this->bus instanceof MessageBusInterface;
    }

    /**
     * Whether the speaker is one of the talk's is the caller's to check, as `SpeakerSpace` does.
     *
     * @throws NotFound           when there is no such talk
     * @throws InputRefused       when a text is out of bounds, or the talk had all its messages
     * @throws ExceptionInterface when Messenger does not take the message, or handles it at once and a mail fails
     */
    public function send(string $talk, string $speaker, string $subject, string $body): AttendeeMessage
    {
        if (!$this->areOn() || !$this->bus instanceof MessageBusInterface) {
            throw InputRefused::because(Refusal::MessagesOff);
        }

        $message = new AttendeeMessage(Uuid::v7()->toRfc4122(), $talk, $speaker, $subject, $body, $this->clock->now());

        if (!$this->messages->add($message, $this->perTalk)) {
            throw InputRefused::because(Refusal::TooManyMessages, ['%max%' => $this->perTalk]);
        }

        try {
            $this->bus->dispatch(new AnnounceToAttendees($message->id));
        } catch (TransportException $transportException) {
            // The queue did not take it, so nobody got it. After any other failure, a handler of this same process may
            // have served some attendees: the message counts, or the speaker could write to them without end.
            $this->messages->remove($message->id);

            throw $transportException;
        }

        $this->dispatcher?->dispatch(new AttendeesMessaged($message->talk, $message->id));

        return $message;
    }

    /**
     * Removes the messages sent before a moment, and the record of whom each went to.
     */
    public function purge(DateTimeImmutable $before): int
    {
        return $this->messages->purge($before);
    }
}
