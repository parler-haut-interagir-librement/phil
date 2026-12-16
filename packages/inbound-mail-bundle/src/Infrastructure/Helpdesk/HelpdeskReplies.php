<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Infrastructure\Helpdesk;

use DateInterval;
use Override;
use Phil\ConversationBundle\Application\Conversations;
use Phil\ConversationBundle\Domain\Exception\InvalidConversation;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Application\Helpdesk;
use Phil\HelpdeskBundle\Domain\Exception\TicketNotFound;
use Phil\HelpdeskBundle\Domain\Exception\TransitionRefused;
use Phil\HelpdeskBundle\Domain\Model\Ticket;
use Phil\HelpdeskBundle\Domain\ValueObject\QueueName;
use Phil\InboundMailBundle\Application\Contract\InboundMailHandlerInterface;
use Phil\InboundMailBundle\Application\Delivery;
use Phil\InboundMailBundle\Domain\Address;
use Phil\InboundMailBundle\Domain\InboundMessage;
use Phil\InboundMailBundle\Domain\ThreadSubject;
use Phil\MimeReader\Mailbox;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Files the mail of a help desk's address into phil/helpdesk-bundle: a reply finds its request by its signed reply
 * address, then by `In-Reply-To` and `References`, then — its headers lost — probably by its subject, among the
 * requester's requests changed within the window, which `RequestFoundBySubject` announces; any other mail opens a
 * request in the queue. A reply to a closed request, or to someone else's, opens a request too.
 *
 * A held message, a message of an author the directory does not know and a message without text are left to the
 * moderation; a message handed twice is filed once, by its `Message-ID`.
 */
final readonly class HelpdeskReplies implements InboundMailHandlerInterface
{
    /**
     * @param DateInterval|null $subjectWindow how recently a request changed to take a reply by its subject; null to
     *                                         never file by subject
     */
    public function __construct(
        private Helpdesk $helpdesk,
        private Conversations $conversations,
        private RequesterDirectoryInterface $requesters,
        private QueueName $queue,
        private ClockInterface $clock,
        private ?DateInterval $subjectWindow = new DateInterval('P90D'),
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    #[Override]
    public function handle(Delivery $delivery): void
    {
        $message = $delivery->message;
        $address = $message->from instanceof Mailbox ? Address::normalize($message->from->address) : null;
        $requester = null === $address ? null : $this->requesters->requester($address);
        // ReplyExtractor gives the whole text, trimmed, when it cuts nothing or would leave nothing.
        $body = $message->reply;

        if ($delivery->held || !$requester instanceof ParticipantId || '' === $body) {
            return;
        }

        if (null !== $message->messageId && $this->helpdesk->ofMail($message->messageId) instanceof Ticket) {
            return;
        }

        try {
            if ($this->answered($message, $requester, $body)) {
                return;
            }
        } catch (TicketNotFound|TransitionRefused) {
            // Someone else's request, or a closed one: the mail opens its own.
        }

        $ticket = $this->helpdesk->open($requester, $this->queue, $message->subject, $body);
        $this->note($ticket->conversation, $message);
    }

    /**
     * @throws TicketNotFound    when the request found is not the requester's
     * @throws TransitionRefused when it is closed
     */
    private function answered(InboundMessage $message, ParticipantId $requester, string $body): bool
    {
        $thread = $this->thread($message);

        if ($thread instanceof ConversationId) {
            $this->helpdesk->answer($thread, $requester, $body);
            $this->note($thread, $message);

            return true;
        }

        if ($this->helpdesk->answerByMail($requester, $body, $message->messageId, $message->inReplyTo, $message->references) instanceof Ticket) {
            return true;
        }

        $probable = $this->bySubject($message, $requester);

        if (!$probable instanceof Ticket) {
            return false;
        }

        $this->helpdesk->answer($probable->conversation, $requester, $body);
        $this->note($probable->conversation, $message);
        $this->dispatcher?->dispatch(new RequestFoundBySubject($message->key, $probable->conversation->value));

        return true;
    }

    private function thread(InboundMessage $message): ?ConversationId
    {
        try {
            return null === $message->thread ? null : ConversationId::fromString($message->thread);
        } catch (InvalidConversation) {
            return null;
        }
    }

    /**
     * The latest request of the requester, changed within the window and not closed, whose subject is the mail's.
     */
    private function bySubject(InboundMessage $message, ParticipantId $requester): ?Ticket
    {
        if (!$this->subjectWindow instanceof DateInterval || '' === $message->threadSubject()) {
            return null;
        }

        $since = $this->clock->now()->sub($this->subjectWindow);

        foreach ($this->helpdesk->requests($requester) as $ticket) {
            if ($ticket->updatedAt() < $since) {
                return null;
            }

            if (!$ticket->status()->isClosed() && ThreadSubject::same($message->subject, $this->conversations->conversation($ticket->conversation)?->subject() ?? '')) {
                return $ticket;
            }
        }

        return null;
    }

    private function note(ConversationId $conversation, InboundMessage $message): void
    {
        if (null !== $message->messageId) {
            $this->helpdesk->noteMail($conversation, $message->messageId);
        }
    }
}
