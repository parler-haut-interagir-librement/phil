<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Application;

use Phil\ConversationBundle\Application\Conversations;
use Phil\ConversationBundle\Domain\Exception\InvalidConversation;
use Phil\ConversationBundle\Domain\Exception\NotAParticipant;
use Phil\ConversationBundle\Domain\Exception\WritingRefused;
use Phil\ConversationBundle\Domain\Model\Message;
use Phil\ConversationBundle\Domain\Model\Participation;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Application\Contract\CannedReplies;
use Phil\HelpdeskBundle\Application\Contract\QueueAccess;
use Phil\HelpdeskBundle\Application\Event\TicketAssigned;
use Phil\HelpdeskBundle\Application\Event\TicketOpened;
use Phil\HelpdeskBundle\Domain\Exception\CannedReplyChanged;
use Phil\HelpdeskBundle\Domain\Exception\CannedReplyNotFound;
use Phil\HelpdeskBundle\Domain\Exception\InvalidQueue;
use Phil\HelpdeskBundle\Domain\Exception\TicketNotFound;
use Phil\HelpdeskBundle\Domain\Exception\TransitionRefused;
use Phil\HelpdeskBundle\Domain\Model\Ticket;
use Phil\HelpdeskBundle\Domain\Repository\MailThreadRepository;
use Phil\HelpdeskBundle\Domain\Repository\TicketRepository;
use Phil\HelpdeskBundle\Domain\Ticket\Status;
use Phil\HelpdeskBundle\Domain\ValueObject\MessageId;
use Phil\HelpdeskBundle\Domain\ValueObject\QueueName;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Workflow\Exception\LogicException as WorkflowException;
use Symfony\Component\Workflow\StateMachine;
use Symfony\Component\Workflow\WorkflowEvents;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface as SymfonyDispatcher;
use Throwable;

/**
 * The entry point of the help desk. A request is a conversation of phil/conversation-bundle, opened by its requester
 * alone, with a queue, a status and an assignee: the requester answers in it; an agent of its queue reads it, answers —
 * joining the conversation —, takes it, assigns it, moves it to another queue and changes its status. The agents brought
 * in this way leave the conversation when the request leaves their queue or their hands. Who works a queue
 * is the `QueueAccess` of the person signed in. The status moves through the workflow `phil_helpdesk_ticket`: an agent's
 * answer makes the request wait for the requester, the requester's answer brings it back to the agents.
 *
 * A conversation started elsewhere — a live chat left while nobody answered — becomes a request without being copied.
 * The emails of a request are noted by Message-ID, so that a reply finds its request by `In-Reply-To` or `References`.
 */
final readonly class Helpdesk
{
    public const int PAGE_SIZE = 50;

    /**
     * How many identifiers of `References` are looked up, the latest first: a long thread names its request in its
     * latest mails, and the lookup stays one bounded query.
     */
    public const int MAX_REFERENCES = 100;

    private WorkflowInterface $workflow;

    public function __construct(
        private TicketRepository $tickets,
        private Conversations $conversations,
        private Queues $queues,
        private QueueAccess $access,
        private ClockInterface $clock,
        private CannedReplies $cannedReplies = new NoCannedReplies(),
        private ?EventDispatcherInterface $events = null,
        bool $announce = false,
        private ?MailThreadRepository $mails = null,
    ) {
        $this->workflow = new StateMachine(
            TicketWorkflow::definition(),
            TicketWorkflow::markingStore(),
            $events instanceof SymfonyDispatcher ? $events : null,
            TicketWorkflow::NAME,
            $announce ? null : ['!'.WorkflowEvents::ANNOUNCE],
        );
    }

    /**
     * Opens a request in a queue, its conversation started by the requester alone.
     *
     * @throws InvalidQueue        when the queue is not declared
     * @throws InvalidConversation when the subject or the body is refused
     */
    public function open(ParticipantId $requester, QueueName $queue, string $subject, string $body): Ticket
    {
        return $this->start(ConversationId::generate(), $requester, $queue, $subject, $body);
    }

    /**
     * Opens a request an email asks for, and notes the mail: both or neither, so that a mail handed again after a
     * failure opens its request, and a mail handed twice opens one. An identifier no server could have written, or no
     * store of the mails, opens a request each time.
     *
     * @return Ticket the request opened, or the one the mail was noted for already
     *
     * @throws InvalidQueue        when the queue is not declared
     * @throws InvalidConversation when the subject or the body is refused
     * @throws TicketNotFound      when the mail is noted for someone else's request
     */
    public function openByMail(ParticipantId $requester, QueueName $queue, string $subject, string $body, ?string $messageId): Ticket
    {
        $id = ConversationId::generate();

        return $this->ofRequester($this->once($messageId, $id, function () use ($id, $requester, $queue, $subject, $body): void {
            $this->start($id, $requester, $queue, $subject, $body);
        }), $requester);
    }

    /**
     * Takes a conversation that already exists as a request, without copying its messages: the requester must be one of
     * its active participants. A conversation that is a request already stays as it is, in its queue.
     *
     * @throws InvalidQueue    when the queue is not declared
     * @throws NotAParticipant when the conversation does not exist, or the requester does not take part in it
     */
    public function adopt(ConversationId $id, ParticipantId $requester, QueueName $queue): Ticket
    {
        $this->queues->get($queue);
        $this->conversations->open($id, $requester);
        $ticket = $this->tickets->find($id);

        if ($ticket instanceof Ticket) {
            return $ticket;
        }

        return $this->add($id, $requester, $queue);
    }

    /**
     * Notes that an email belongs to the request: one the application sent about it, or one it received in it. An
     * identifier no server could have written is passed over; a mail noted already keeps its first request.
     *
     * @throws TicketNotFound when the request does not exist
     */
    public function noteMail(ConversationId $id, string $messageId): void
    {
        if (!$this->tickets->find($id) instanceof Ticket) {
            throw TicketNotFound::of($id->value);
        }

        $mail = MessageId::fromHeader($messageId);

        if ($mail instanceof MessageId) {
            $this->mails?->note($mail, $id, $this->clock->now());
        }
    }

    /**
     * The request an email replies to: the one its `In-Reply-To` names, or else the latest of its `References` that
     * names one; null without the store of the mails.
     *
     * @param list<string> $references the identifiers of `References`, oldest first
     */
    public function ofMail(?string $inReplyTo, array $references = []): ?Ticket
    {
        $mails = [];

        foreach ([$inReplyTo ?? '', ...array_reverse(\array_slice($references, -self::MAX_REFERENCES))] as $header) {
            $mail = MessageId::fromHeader($header);

            if ($mail instanceof MessageId) {
                $mails[] = $mail;
            }
        }

        $conversation = [] === $mails ? null : $this->mails?->find($mails);

        return $conversation instanceof ConversationId ? $this->tickets->find($conversation) : null;
    }

    /**
     * The requester answers by email: the request the mail replies to receives its body as the requester's answer, and
     * the mail is noted. A mail handed twice is answered once.
     *
     * @param list<string> $references the identifiers of `References`, oldest first
     *
     * @return Ticket|null the request answered, or null when the mail replies to none: the application may open one
     *
     * @throws TicketNotFound      when the request is not the requester's
     * @throws InvalidConversation when the body is refused
     * @throws TransitionRefused   when the request is closed
     */
    public function answerByMail(ParticipantId $requester, string $body, ?string $messageId, ?string $inReplyTo, array $references = []): ?Ticket
    {
        $handled = null === $messageId ? null : $this->ofMail($messageId);

        if ($handled instanceof Ticket) {
            return $this->ofRequester($handled->conversation, $requester);
        }

        $ticket = $this->ofMail($inReplyTo, $references);

        if (!$ticket instanceof Ticket) {
            return null;
        }

        return $this->answerMail($ticket->conversation, $requester, $body, $messageId);
    }

    /**
     * The requester answers by email a request the application found by itself: the answer is kept and the mail noted,
     * both or neither, so that a mail handed again after a failure is answered, and a mail handed twice is answered
     * once. An identifier no server could have written, or no store of the mails, answers each time.
     *
     * @return Ticket the request answered, or the one the mail was noted for already
     *
     * @throws TicketNotFound      when the request, or the one the mail was noted for, is not the requester's
     * @throws InvalidConversation when the body is refused
     * @throws TransitionRefused   when the request is closed
     */
    public function answerMail(ConversationId $id, ParticipantId $requester, string $body, ?string $messageId): Ticket
    {
        return $this->ofRequester($this->once($messageId, $id, function () use ($id, $requester, $body): void {
            $this->answer($id, $requester, $body);
        }), $requester);
    }

    /**
     * A request of the requester.
     *
     * @throws TicketNotFound when it does not exist or is not theirs
     */
    public function ofRequester(ConversationId $id, ParticipantId $requester): Ticket
    {
        $ticket = $this->tickets->find($id);

        if (!$ticket instanceof Ticket || !$ticket->isRequestedBy($requester)) {
            throw TicketNotFound::of($id->value);
        }

        return $ticket;
    }

    /**
     * A page of the requester's requests, latest change first.
     *
     * @return list<Ticket>
     */
    public function requests(ParticipantId $requester, int $page = 1): array
    {
        return $this->tickets->ofRequester($requester, self::PAGE_SIZE, $this->offset($page));
    }

    /**
     * The requester answers: the request comes back to the agents when it waited for them or was resolved. A requester
     * who left the conversation comes back into it.
     *
     * @throws TicketNotFound      when the request is not theirs
     * @throws InvalidConversation when the body is refused
     * @throws TransitionRefused   when the request is closed
     */
    public function answer(ConversationId $id, ParticipantId $requester, string $body): Message
    {
        $ticket = $this->ofRequester($id, $requester);
        $this->refuseClosed($ticket, TicketWorkflow::ANSWER);

        if (array_any($this->conversations->participants($id), static fn (Participation $participation): bool => !$participation->isActive() && $participation->participant->equals($requester))) {
            $this->conversations->join($id, $requester);
        }

        $message = $this->write($ticket, $requester, $body, TicketWorkflow::ANSWER);
        $this->tickets->change($id, fn (Ticket $ticket) => $this->advance($ticket, TicketWorkflow::ANSWER));

        return $message;
    }

    /**
     * The requester closes their request.
     *
     * @throws TicketNotFound    when the request is not theirs
     * @throws TransitionRefused when it is closed already
     */
    public function withdraw(ConversationId $id, ParticipantId $requester): void
    {
        $this->tickets->change($id, function (Ticket $ticket) use ($requester): void {
            if (!$ticket->isRequestedBy($requester)) {
                throw TicketNotFound::of($ticket->conversation->value);
            }

            $this->transit($ticket, TicketWorkflow::CLOSE);
        }) ?? throw TicketNotFound::of($id->value);
    }

    /**
     * Follows a message kept in a conversation, wherever it was written: the requester's brings the request back to the
     * agents as `answer()` does, anyone else's notes that the request changed. A conversation that is no request, or
     * whose request is closed, is left as it is.
     */
    public function follow(ConversationId $id, ParticipantId $author): void
    {
        // Read without a lock first: MySQL would lock the gap of a conversation that is no request.
        if (!$this->tickets->find($id) instanceof Ticket) {
            return;
        }

        $this->tickets->change($id, function (Ticket $ticket) use ($author): void {
            if ($ticket->status()->isClosed()) {
                return;
            }

            if ($ticket->isRequestedBy($author)) {
                $this->advance($ticket, TicketWorkflow::ANSWER);
            } else {
                $ticket->touch($this->clock->now());
            }
        });
    }

    /**
     * A request of a queue the agent works.
     *
     * @throws TicketNotFound when it does not exist or its queue is not theirs
     */
    public function forAgent(ConversationId $id): Ticket
    {
        $ticket = $this->tickets->find($id);

        if (!$ticket instanceof Ticket || !$this->works($ticket->queue())) {
            throw TicketNotFound::of($id->value);
        }

        return $ticket;
    }

    /**
     * A page of the requests of the queues the agent works, or of one of them, by status or assignee, latest change
     * first.
     *
     * @return list<Ticket>
     */
    public function desk(?QueueName $queue = null, ?Status $status = null, ?ParticipantId $assignee = null, int $page = 1): array
    {
        $queues = $queue instanceof QueueName ? array_filter([$queue], $this->works(...)) : $this->workedQueues();

        return [] === $queues ? [] : $this->tickets->inQueues($queues, $status, $assignee, self::PAGE_SIZE, $this->offset($page));
    }

    /**
     * The queues the agent works, in their order.
     *
     * @return list<Queue>
     */
    public function queues(): array
    {
        return array_values(array_filter($this->queues->all(), $this->access->mayWork(...)));
    }

    /**
     * An agent answers: they join the conversation, the request is assigned to them when it was to nobody, and it waits
     * for the requester. When the request was moved out of their queues meanwhile, their answer stays and they leave.
     *
     * @throws TicketNotFound      when the request's queue is not the agent's
     * @throws InvalidConversation when the body is refused
     * @throws TransitionRefused   when the request is closed
     */
    public function reply(ConversationId $id, ParticipantId $agent, string $body): Message
    {
        $ticket = $this->forAgent($id);
        $this->refuseClosed($ticket, TicketWorkflow::WAIT);
        $this->bring($ticket, $agent);
        $message = $this->write($ticket, $agent, $body, TicketWorkflow::WAIT);
        $queue = $ticket->queue()->value;
        $taken = false;
        $changed = $this->tickets->change($id, function (Ticket $ticket) use ($agent, $queue, &$taken): void {
            if (!$ticket->assignee() instanceof ParticipantId && $ticket->queue()->value === $queue) {
                $ticket->assign($agent);
                $taken = true;
            }

            $this->advance($ticket, TicketWorkflow::WAIT);
        });

        if ($taken) {
            $this->events?->dispatch(new TicketAssigned($id->value, $agent->value, $agent->value));
        }

        if ($changed instanceof Ticket && !$this->works($changed->queue())) {
            $this->takeOutBrought($id, $agent);
        }

        return $message;
    }

    /**
     * A canned reply as it is written for the request now, sent to nobody.
     *
     * @throws CannedReplyNotFound when the reply is not offered in the queue of the request
     */
    public function previewReply(ConversationId $id, string $cannedReply, ?string $locale = null): CannedReplyPreview
    {
        return new CannedReplyPreview($cannedReply, $this->cannedReplies->render($cannedReply, $this->forAgent($id), $locale));
    }

    /**
     * An agent answers with a canned reply, written for the request.
     *
     * @param string|null $read the fingerprint of the preview the agent read; null sends the text as it is now
     *
     * @throws CannedReplyNotFound when the reply is not offered in the queue of the request
     * @throws CannedReplyChanged  when its text is no longer the one the agent read
     */
    public function replyWith(ConversationId $id, ParticipantId $agent, string $cannedReply, ?string $locale = null, ?string $read = null): Message
    {
        $preview = $this->previewReply($id, $cannedReply, $locale);

        if (null !== $read && !hash_equals($preview->fingerprint(), $read)) {
            throw CannedReplyChanged::of($cannedReply);
        }

        return $this->reply($id, $agent, $preview->text);
    }

    /**
     * The canned replies offered for a request.
     *
     * @return list<CannedReply>
     */
    public function cannedReplies(Ticket $ticket): array
    {
        return $this->cannedReplies->for($ticket);
    }

    /**
     * Assigns the request to an agent, who joins its conversation, or to nobody; a new request is taken. The agent it
     * was assigned to leaves the conversation when the help desk brought them into it.
     *
     * @throws TicketNotFound when the request's queue is not the agent's
     */
    public function assign(ConversationId $id, ?ParticipantId $assignee, ParticipantId $by): void
    {
        $ticket = $this->forAgent($id);
        $brought = $assignee instanceof ParticipantId && $this->bring($ticket, $assignee);
        $previous = null;

        try {
            $this->changeAsAgent($id, function (Ticket $ticket) use ($assignee, &$previous): void {
                $previous = $ticket->assignee();
                $ticket->assign($assignee);

                if ($assignee instanceof ParticipantId) {
                    $this->advance($ticket, TicketWorkflow::TAKE);
                } else {
                    $ticket->touch($this->clock->now());
                }
            });
        } catch (Throwable $throwable) {
            if ($brought) {
                $this->takeOut($id, $assignee);
            }

            throw $throwable;
        }

        if ($previous instanceof ParticipantId && $previous->value !== $assignee?->value) {
            $this->takeOutBrought($id, $previous);
        }

        $this->events?->dispatch(new TicketAssigned($id->value, $assignee?->value, $by->value));
    }

    /**
     * Moves the request to another queue the agent works: it is assigned to nobody there, and the agents the help desk
     * brought into the conversation leave it. In its queue already, the request stays as it is.
     *
     * @param ?ParticipantId $by who moves it, named by the `TicketAssigned` that says it lost its assignee; without
     *                           one, no such event leaves
     *
     * @throws TicketNotFound when the request's queue, or the other, is not the agent's
     * @throws InvalidQueue   when the other queue is not declared
     */
    public function move(ConversationId $id, QueueName $queue, ?ParticipantId $by = null): void
    {
        $previous = null;
        $this->changeAsAgent($id, function (Ticket $ticket) use ($id, $queue, &$previous): void {
            if (!$this->works($queue)) {
                throw TicketNotFound::of($id->value);
            }

            if ($ticket->queue()->value === $queue->value) {
                return;
            }

            foreach ($this->tickets->agents($id) as $agent) {
                $this->takeOut($id, $agent);
            }

            $previous = $ticket->assignee();
            $ticket->assign(null);
            $ticket->move($queue);
            $ticket->touch($this->clock->now());
        });

        if ($by instanceof ParticipantId && $previous instanceof ParticipantId) {
            $this->events?->dispatch(new TicketAssigned($id->value, null, $by->value));
        }
    }

    /**
     * Takes an agent out of the requests of the queues they no longer work, or of every queue: they leave the
     * conversations the help desk brought them into or whose request is assigned to them, and are its assignee no
     * longer. The application calls it when it withdraws a role; no `QueueAccess` is asked.
     *
     * @param list<QueueName>|null $queues
     *
     * @return int how many requests they were taken out of
     */
    public function releaseAgent(ParticipantId $agent, ?array $queues = null): int
    {
        $names = null === $queues ? null : array_map(static fn (QueueName $queue): string => $queue->value, $queues);
        $requests = $this->tickets->conversationsOfAgent($agent);

        foreach ($this->tickets->concerning($agent) as $ticket) {
            if ($ticket->assignee()?->value === $agent->value) {
                $requests[] = $ticket->conversation;
            }
        }

        $released = 0;

        foreach (array_unique($requests, \SORT_REGULAR) as $id) {
            $this->tickets->change($id, function (Ticket $ticket) use ($id, $agent, $names, &$released): void {
                if (null !== $names && !\in_array($ticket->queue()->value, $names, true)) {
                    return;
                }

                if ($ticket->assignee()?->value === $agent->value) {
                    $ticket->assign(null);
                    $ticket->touch($this->clock->now());
                }

                if (!$ticket->isRequestedBy($agent)) {
                    $this->takeOut($id, $agent);
                }

                ++$released;
            });
        }

        return $released;
    }

    /**
     * Applies a transition an agent applies by hand: take, resolve, reopen or close.
     *
     * @throws TicketNotFound    when the request's queue is not the agent's
     * @throws TransitionRefused when the transition is not one of them, or not enabled
     */
    public function apply(ConversationId $id, string $transition): void
    {
        $this->changeAsAgent($id, function (Ticket $ticket) use ($transition): void {
            if (!\in_array($transition, TicketWorkflow::MANUAL, true)) {
                throw TransitionRefused::of($transition, $ticket->status()->value);
            }

            $this->transit($ticket, $transition);
        });
    }

    /**
     * The transitions an agent may apply by hand to the request now.
     *
     * @return list<string>
     */
    public function transitions(Ticket $ticket): array
    {
        return array_values(array_filter(TicketWorkflow::MANUAL, fn (string $transition): bool => $this->workflow->can($ticket, $transition)));
    }

    /**
     * @throws InvalidQueue
     * @throws InvalidConversation
     */
    private function start(ConversationId $id, ParticipantId $requester, QueueName $queue, string $subject, string $body): Ticket
    {
        $this->queues->get($queue);
        $this->conversations->startOpen($requester, $subject, $body, $id);

        return $this->add($id, $requester, $queue);
    }

    private function add(ConversationId $id, ParticipantId $requester, QueueName $queue): Ticket
    {
        $ticket = new Ticket($id, $queue, $requester, $this->clock->now());
        $this->tickets->add($ticket);
        $this->events?->dispatch(new TicketOpened($id->value, $queue->value, $requester->value));

        return $ticket;
    }

    /**
     * Does the work an email asks for, once by identifier.
     *
     * @param callable(): void $work
     *
     * @return ConversationId the conversation of the work, or the one the mail was noted for already
     */
    private function once(?string $messageId, ConversationId $id, callable $work): ConversationId
    {
        $mail = MessageId::fromHeader($messageId ?? '');

        if (!$mail instanceof MessageId || !$this->mails instanceof MailThreadRepository) {
            $work();

            return $id;
        }

        return $this->mails->claim($mail, $id, $this->clock->now(), $work) ? $id : ($this->mails->find([$mail]) ?? $id);
    }

    /**
     * @throws TransitionRefused when a guard of the conversations refuses the message: the request was closed meanwhile
     */
    private function write(Ticket $ticket, ParticipantId $author, string $body, string $transition): Message
    {
        try {
            return $this->conversations->reply($ticket->conversation, $author, $body);
        } catch (WritingRefused $writingRefused) {
            $ticket = $this->tickets->find($ticket->conversation) ?? $ticket;

            throw TransitionRefused::of($transition, $ticket->status()->value, $writingRefused);
        }
    }

    /**
     * Brings an agent into the conversation, noted as such unless they are the requester or take part in it already.
     *
     * @return bool whether they were brought in
     *
     * @throws InvalidConversation when the conversation is full
     */
    private function bring(Ticket $ticket, ParticipantId $agent): bool
    {
        $id = $ticket->conversation;

        if (true === $this->participation($id, $agent)?->isActive()) {
            return false;
        }

        if ($ticket->isRequestedBy($agent)) {
            $this->conversations->join($id, $agent);

            return false;
        }

        // Noted first: an agent who joined without a note would never be taken out.
        $this->tickets->enter($id, $agent);

        try {
            $this->conversations->join($id, $agent);
        } catch (Throwable $throwable) {
            $this->tickets->exit($id, $agent);

            throw $throwable;
        }

        return true;
    }

    private function takeOut(ConversationId $id, ParticipantId $agent): void
    {
        try {
            $this->conversations->leave($id, $agent);
        } catch (NotAParticipant) {
            // They left by themselves.
        }

        $this->tickets->exit($id, $agent);
    }

    /**
     * Takes the agent out unless they took part in the conversation before the help desk: a chat adopted as a request.
     */
    private function takeOutBrought(ConversationId $id, ParticipantId $agent): void
    {
        if (array_any($this->tickets->agents($id), static fn (ParticipantId $brought): bool => $brought->equals($agent))) {
            $this->takeOut($id, $agent);
        }
    }

    private function participation(ConversationId $id, ParticipantId $who): ?Participation
    {
        return array_find($this->conversations->participants($id), static fn (Participation $participation): bool => $participation->participant->equals($who));
    }

    /**
     * Changes the request as it is kept now, when its queue still is the agent's.
     *
     * @param callable(Ticket): void $change
     *
     * @throws TicketNotFound
     * @throws TransitionRefused when the change refuses
     */
    private function changeAsAgent(ConversationId $id, callable $change): void
    {
        $this->tickets->change($id, function (Ticket $ticket) use ($change): void {
            if (!$this->works($ticket->queue())) {
                throw TicketNotFound::of($ticket->conversation->value);
            }

            $change($ticket);
        }) ?? throw TicketNotFound::of($id->value);
    }

    /**
     * Applies the transition when it is enabled, and notes that the request changed either way.
     */
    private function advance(Ticket $ticket, string $transition): void
    {
        if ($this->workflow->can($ticket, $transition)) {
            $this->workflow->apply($ticket, $transition);
        }

        $ticket->touch($this->clock->now());
    }

    /**
     * @throws TransitionRefused
     */
    private function transit(Ticket $ticket, string $transition): void
    {
        try {
            $this->workflow->apply($ticket, $transition);
        } catch (WorkflowException $workflowException) {
            throw TransitionRefused::of($transition, $ticket->status()->value, $workflowException);
        }

        $ticket->touch($this->clock->now());
    }

    private function refuseClosed(Ticket $ticket, string $transition): void
    {
        if ($ticket->status()->isClosed()) {
            throw TransitionRefused::of($transition, $ticket->status()->value);
        }
    }

    private function works(QueueName $queue): bool
    {
        try {
            return $this->access->mayWork($this->queues->get($queue));
        } catch (InvalidQueue) {
            return false;
        }
    }

    /**
     * @return list<QueueName>
     */
    private function workedQueues(): array
    {
        return array_map(static fn (Queue $queue): QueueName => $queue->name, $this->queues());
    }

    /**
     * @return int<0, max>
     */
    private function offset(int $page): int
    {
        return (max(1, $page) - 1) * self::PAGE_SIZE;
    }
}
