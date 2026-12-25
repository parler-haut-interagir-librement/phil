<?php

declare(strict_types=1);

namespace Phil\LiveChat;

use DateInterval;
use DateTimeImmutable;
use Phil\ConversationBundle\Application\ConversationLimits;
use Phil\ConversationBundle\Application\Conversations;
use Phil\ConversationBundle\Domain\Exception\InvalidConversation;
use Phil\ConversationBundle\Domain\Exception\InvalidParticipant;
use Phil\ConversationBundle\Domain\Exception\WritingRefused;
use Phil\ConversationBundle\Domain\Model\Message;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\LiveChat\Contract\AvailabilityInterface;
use Phil\LiveChat\Contract\LiveChatStoreInterface;
use Phil\LiveChat\Contract\OfflineHandoffInterface;
use Phil\LiveChat\Contract\TranscriptMailerInterface;
use Phil\LiveChat\Event\ChatClosed;
use Phil\LiveChat\Event\ChatRequested;
use Phil\LiveChat\Event\ChatTaken;
use Phil\LiveChat\Event\ChatTransferred;
use Phil\LiveChat\Event\TranscriptSent;
use Phil\LiveChat\Exception\AgentAtCapacity;
use Phil\LiveChat\Exception\ChatAlreadyTaken;
use Phil\LiveChat\Exception\ChatChanged;
use Phil\LiveChat\Exception\ChatNotFound;
use Phil\LiveChat\Exception\ChatNotOpen;
use Phil\LiveChat\Exception\InvalidAgent;
use Phil\LiveChat\Exception\InvalidVisitor;
use Phil\LiveChat\Exception\NotAssigned;
use Phil\LiveChat\Exception\QueueFull;
use Phil\LiveChat\Exception\TranscriptLimitReached;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use SensitiveParameter;
use Symfony\Component\Uid\Ulid;

/**
 * Live chat between the visitors of a site and its staff, on the conversations of phil/conversation-bundle.
 *
 * A visitor opens a chat without an account: the library names them by a participant of their own, `visitor-` and a
 * ULID, and gives them a token, kept only as a hash, that lets them back in. The chat waits in the queue until an agent
 * takes it, joining its conversation; that agent alone writes in it, hands it to another or closes it. Outside the hours
 * the availability gives, a chat goes to the offline hand-off — the help desk of the application — and stays in the
 * queue. The visitor may ask for the transcript by email, a few times per chat; the address is not kept.
 *
 * Who is an agent is the application's to decide: the staff methods take the agent's identifier and check nothing else.
 * The service holds no state between calls: one instance serves every request of a worker.
 */
final readonly class LiveChat
{
    public const string VISITOR_PREFIX = 'visitor-';

    /** How many times a change is tried again over a chat that changed in the meantime. */
    private const int ATTEMPTS = 3;

    /** How many chats one call of `closeIdle()` or `purge()` handles at most. */
    private const int BATCH = 500;

    public function __construct(
        private Conversations $conversations,
        private LiveChatStoreInterface $store,
        private ClockInterface $clock,
        private AvailabilityInterface $availability = new AlwaysAvailable(),
        private OfflineHandoffInterface $offline = new KeepInQueue(),
        private ?TranscriptMailerInterface $mailer = null,
        private ?EventDispatcherInterface $events = null,
        private LiveChatLimits $limits = new LiveChatLimits(),
    ) {
    }

    /**
     * Whether an agent may answer now: the widget shows the offline form otherwise.
     */
    public function isAvailable(): bool
    {
        return $this->availability->isAvailableAt($this->clock->now());
    }

    /**
     * Opens a chat for a visitor with their first message, their name optional.
     *
     * @throws QueueFull           when the queue already holds as many chats as the limits allow
     * @throws InvalidVisitor      when the name is too long
     * @throws InvalidConversation when the conversation bundle refuses the subject or the message
     */
    public function start(string $body, ?string $visitorName = null, ?string $subject = null): VisitorPass
    {
        $visitorName = VisitorName::normalize($visitorName);

        if ($this->store->queueLength() >= $this->limits->queueSize) {
            throw QueueFull::of($this->limits->queueSize);
        }

        $visitor = ParticipantId::fromString(self::VISITOR_PREFIX.new Ulid()->toBase32());
        $token = sodium_bin2hex(random_bytes(32));
        $now = $this->clock->now();
        $offline = !$this->availability->isAvailableAt($now);
        $conversation = $this->conversations->startOpen($visitor, $subject, $body);
        $chat = new Chat(
            $conversation->id,
            $visitor,
            Chat::hash($token),
            $visitorName,
            $offline ? ChatStatus::Offline : ChatStatus::Waiting,
            null,
            $now,
            $now,
        );
        $this->store->insert($chat);
        $this->events?->dispatch(new ChatRequested($chat->id->value, $visitor->value, $offline));

        if ($offline) {
            $this->offline->handOff($chat);
        }

        return new VisitorPass($chat->id->value, $visitor->value, $token);
    }

    /**
     * The chat the visitor's token opens.
     *
     * @throws ChatNotFound when no chat has this identifier, or the token does not open it
     */
    public function visitorChat(string $chat, #[SensitiveParameter] string $token): Chat
    {
        $found = $this->find($chat);

        if (!$found->opensWith($token)) {
            throw ChatNotFound::create();
        }

        return $found;
    }

    /**
     * Writes the visitor's message in their open chat.
     *
     * @throws ChatNotFound        when the token does not open the chat
     * @throws ChatNotOpen         when the chat is closed, or the request it became
     * @throws InvalidConversation when the conversation bundle refuses the message
     */
    public function visitorSay(string $chat, #[SensitiveParameter] string $token, string $body): Message
    {
        $found = $this->visitorChat($chat, $token);

        if (!$found->isOpen()) {
            throw ChatNotOpen::closed($found->id->value);
        }

        $message = $this->write($found, $found->visitor, $body);
        $this->touch($found->id);

        return $message;
    }

    /**
     * A page of the messages of the visitor's chat, open or closed: the latest ones, or those before a sequence.
     *
     * @return list<Message>
     *
     * @throws ChatNotFound when the token does not open the chat
     */
    public function visitorThread(string $chat, #[SensitiveParameter] string $token, ?int $limit = null, ?int $before = null): array
    {
        $found = $this->visitorChat($chat, $token);

        return $this->conversations->thread($found->id, $found->visitor, $limit, $before);
    }

    /**
     * Closes the visitor's chat; closing it again does nothing.
     *
     * @throws ChatNotFound when the token does not open the chat
     */
    public function visitorClose(string $chat, #[SensitiveParameter] string $token): void
    {
        $found = $this->visitorChat($chat, $token);

        if ($found->isOpen()) {
            $this->closeOpen($found->id, 'visitor');
        }
    }

    /**
     * The transcript of the visitor's chat: its latest messages, up to the limit, in the order they were sent.
     *
     * @throws ChatNotFound when the token does not open the chat
     */
    public function transcript(string $chat, #[SensitiveParameter] string $token): Transcript
    {
        return $this->transcriptOf($this->visitorChat($chat, $token));
    }

    /**
     * Sends the transcript of the visitor's chat to the address they give, which is not kept.
     *
     * @throws ChatNotFound           when the token does not open the chat
     * @throws InvalidVisitor         when the address is not a valid one, or no mailer is set
     * @throws TranscriptLimitReached when the transcript was sent as many times as the limits allow
     * @throws ChatChanged            when the chat changed under every attempt to count the sending
     */
    public function sendTranscript(string $chat, #[SensitiveParameter] string $token, #[SensitiveParameter] string $address): void
    {
        $found = $this->visitorChat($chat, $token);

        if (!$this->mailer instanceof TranscriptMailerInterface || \strlen($address) > 254 || false === filter_var($address, \FILTER_VALIDATE_EMAIL)) {
            throw InvalidVisitor::address();
        }

        $sent = $this->change($found->id, function (Chat $chat): Chat {
            if ($chat->transcriptsSent >= $this->limits->transcripts) {
                throw TranscriptLimitReached::of($chat->id->value, $this->limits->transcripts);
            }

            return $chat->transcriptSent();
        });

        $this->mailer->send($address, $this->transcriptOf($sent));
        $this->events?->dispatch(new TranscriptSent($sent->id->value));
    }

    /**
     * The chats waiting for an agent, online or offline, the oldest first.
     *
     * @return list<Chat>
     */
    public function queue(?int $limit = null): array
    {
        return $this->store->queue(max(1, min($limit ?? $this->limits->queueSize, $this->limits->queueSize)));
    }

    /**
     * A chat, for the staff: the application checks that the person asking is an agent.
     *
     * @throws ChatNotFound when no chat has this identifier
     */
    public function chat(string $chat): Chat
    {
        return $this->find($chat);
    }

    /**
     * The open chats the agent answers, the oldest first.
     *
     * @return list<Chat>
     *
     * @throws InvalidAgent       when the identifier is a visitor's
     * @throws InvalidParticipant when the identifier is malformed
     */
    public function activeOf(string $agent): array
    {
        return $this->store->activeOf($this->agent($agent));
    }

    /**
     * The agent takes a chat from the queue and joins its conversation; taking a chat one holds already does nothing.
     *
     * @throws ChatNotFound       when no chat has this identifier
     * @throws ChatNotOpen        when the chat is closed
     * @throws ChatAlreadyTaken   when another agent took it first
     * @throws AgentAtCapacity    when the agent already answers as many chats as the limits allow
     * @throws InvalidAgent       when the identifier is a visitor's
     * @throws InvalidParticipant when the identifier is malformed
     * @throws ChatChanged        when the chat changed under every attempt to take it
     */
    public function take(string $chat, string $agent): Chat
    {
        $agent = $this->agent($agent);
        $found = $this->find($chat);

        if ($found->isAssignedTo($agent) && $found->isOpen()) {
            return $found;
        }

        $this->checkCapacity($agent);
        $taken = $this->change($found->id, function (Chat $chat) use ($agent): Chat {
            if (!$chat->isOpen()) {
                throw ChatNotOpen::closed($chat->id->value);
            }

            if (!$chat->status->isQueued()) {
                throw ChatAlreadyTaken::of($chat->id->value);
            }

            return $chat->takenBy($agent, $this->clock->now());
        });

        $this->conversations->join($taken->id, $agent);
        $this->events?->dispatch(new ChatTaken($taken->id->value, $agent->value));

        return $taken;
    }

    /**
     * Writes the agent's message in a chat they hold.
     *
     * @throws ChatNotFound        when no chat has this identifier
     * @throws ChatNotOpen         when the chat is closed, or the request it became, or waits for an agent
     * @throws NotAssigned         when another agent holds it
     * @throws InvalidConversation when the conversation bundle refuses the message
     */
    public function agentSay(string $chat, string $agent, string $body): Message
    {
        $agent = $this->agent($agent);
        $found = $this->held($chat, $agent);
        $message = $this->write($found, $agent, $body);
        $this->touch($found->id);

        return $message;
    }

    /**
     * Hands a chat the agent holds to another agent, who joins its conversation as the first leaves it.
     *
     * @throws ChatNotFound    when no chat has this identifier
     * @throws ChatNotOpen     when the chat is closed, or waits for an agent
     * @throws NotAssigned     when another agent holds it
     * @throws InvalidAgent    when an identifier is a visitor's, or both name the same agent
     * @throws AgentAtCapacity when the other agent already answers as many chats as the limits allow
     * @throws ChatChanged     when the chat changed under every attempt to hand it over
     */
    public function transfer(string $chat, string $from, string $to): Chat
    {
        $from = $this->agent($from);
        $to = $this->agent($to);

        if ($from->equals($to)) {
            throw InvalidAgent::sameAgent();
        }

        $found = $this->held($chat, $from);
        $this->checkCapacity($to);
        $transferred = $this->change($found->id, function (Chat $chat) use ($from, $to): Chat {
            $this->checkHeld($chat, $from);

            return $chat->takenBy($to, $this->clock->now());
        });

        $this->conversations->join($transferred->id, $to);
        $this->conversations->leave($transferred->id, $from);
        $this->events?->dispatch(new ChatTransferred($transferred->id->value, $from->value, $to->value));

        return $transferred;
    }

    /**
     * Closes a chat the agent holds; the agent leaves its conversation, the visitor keeps reading it.
     *
     * @throws ChatNotFound when no chat has this identifier
     * @throws ChatNotOpen  when the chat is closed, or waits for an agent
     * @throws NotAssigned  when another agent holds it
     * @throws ChatChanged  when the chat changed under every attempt to close it
     */
    public function close(string $chat, string $agent): Chat
    {
        $found = $this->held($chat, $this->agent($agent));

        return $this->closeOpen($found->id, 'agent');
    }

    /**
     * Closes the open chats nobody wrote in for longer than the limits allow, up to five hundred a call: a scheduled
     * task calls it every few minutes.
     *
     * @return list<Chat> the chats closed
     *
     * @phpstan-impure
     */
    public function closeIdle(): array
    {
        $cutoff = $this->clock->now()->sub(new DateInterval(\sprintf('PT%dS', $this->limits->idleSeconds)));
        $closed = [];

        foreach ($this->store->idleSince($cutoff, self::BATCH) as $chat) {
            try {
                $closed[] = $this->closeOpen($chat->id, 'idle', $cutoff);
            } catch (ChatNotOpen|ChatChanged) {
                // Closed, or written in, by another request in the meantime.
            }
        }

        return $closed;
    }

    /**
     * Removes the chats closed for longer than the limits keep them, up to five hundred a call, and gives them back:
     * the application then erases each visitor from the conversations, through phil/privacy-bundle or its own job.
     *
     * @return list<Chat> the chats removed
     *
     * @phpstan-impure
     */
    public function purge(): array
    {
        $cutoff = $this->clock->now()->modify(\sprintf('-%d days', $this->limits->retentionDays));

        return $this->store->purgeClosedBefore($cutoff, self::BATCH);
    }

    private function find(string $chat): Chat
    {
        try {
            $id = ConversationId::fromString($chat);
        } catch (InvalidConversation) {
            throw ChatNotFound::create();
        }

        return $this->store->find($id) ?? throw ChatNotFound::create();
    }

    /**
     * @throws InvalidAgent       when the identifier is a visitor's
     * @throws InvalidParticipant when the identifier is malformed
     */
    private function agent(string $agent): ParticipantId
    {
        if (str_starts_with($agent, self::VISITOR_PREFIX)) {
            throw InvalidAgent::namedLikeAVisitor(self::VISITOR_PREFIX);
        }

        return ParticipantId::fromString($agent);
    }

    private function held(string $chat, ParticipantId $agent): Chat
    {
        $found = $this->find($chat);
        $this->checkHeld($found, $agent);

        return $found;
    }

    private function checkHeld(Chat $chat, ParticipantId $agent): void
    {
        if (!$chat->isOpen()) {
            throw ChatNotOpen::closed($chat->id->value);
        }

        if (ChatStatus::Active !== $chat->status) {
            throw ChatNotOpen::notTaken($chat->id->value);
        }

        if (!$chat->isAssignedTo($agent)) {
            throw NotAssigned::of($chat->id->value);
        }
    }

    private function checkCapacity(ParticipantId $agent): void
    {
        if (\count($this->store->activeOf($agent)) >= $this->limits->agentChats) {
            throw AgentAtCapacity::of($this->limits->agentChats);
        }
    }

    /**
     * @throws ChatNotOpen when a guard of the conversations refuses the message: phil/helpdesk-bundle closes that of a
     *                     closed request
     */
    private function write(Chat $chat, ParticipantId $author, string $body): Message
    {
        try {
            return $this->conversations->reply($chat->id, $author, $body);
        } catch (WritingRefused) {
            throw ChatNotOpen::closed($chat->id->value);
        }
    }

    private function touch(ConversationId $id): void
    {
        $this->change($id, fn (Chat $chat): Chat => $chat->touched($this->clock->now()));
    }

    /**
     * @param ?DateTimeImmutable $idleBefore when closing for want of activity: only if nothing was written since
     */
    private function closeOpen(ConversationId $id, string $by, ?DateTimeImmutable $idleBefore = null): Chat
    {
        $closed = $this->change($id, function (Chat $chat) use ($idleBefore): Chat {
            if (!$chat->isOpen()) {
                throw ChatNotOpen::closed($chat->id->value);
            }

            if ($idleBefore instanceof DateTimeImmutable && $chat->lastActivityAt >= $idleBefore) {
                throw ChatChanged::of($chat->id->value);
            }

            return $chat->closed($this->clock->now());
        });

        if ($closed->agent instanceof ParticipantId) {
            $this->conversations->leave($closed->id, $closed->agent);
        }

        $this->events?->dispatch(new ChatClosed($closed->id->value, $by));

        return $closed;
    }

    /**
     * Applies a change to the kept chat, read again and tried again when another request changed it in the meantime.
     *
     * @param callable(Chat): Chat $change
     *
     * @throws ChatChanged when the chat changed under every attempt
     */
    private function change(ConversationId $id, callable $change): Chat
    {
        for ($attempt = 0; $attempt < self::ATTEMPTS; ++$attempt) {
            $kept = $this->store->find($id) ?? throw ChatNotFound::create();
            $changed = $change($kept);

            if ($this->store->update($changed, $kept->version)) {
                return $changed;
            }
        }

        throw ChatChanged::of($id->value);
    }

    private function transcriptOf(Chat $chat): Transcript
    {
        $messages = [];
        $before = null;

        // Page after page, the latest first, until the conversation is read or holds more than the transcript keeps.
        do {
            $page = $this->conversations->messages($chat->id, ConversationLimits::PAGE_SIZE, $before);
            $messages = [...$page, ...$messages];
            $before = [] === $page ? null : $page[0]->sequence();
        } while ([] !== $page && \count($messages) <= $this->limits->transcriptMessages);

        $truncated = \count($messages) > $this->limits->transcriptMessages;
        $messages = \array_slice($messages, -$this->limits->transcriptMessages);

        $lines = array_map(
            static fn (Message $message): TranscriptLine => new TranscriptLine(
                match (true) {
                    !$message->author instanceof ParticipantId => Speaker::Erased,
                    $message->author->equals($chat->visitor) => Speaker::Visitor,
                    default => Speaker::Staff,
                },
                $message->sentAt,
                $message->body,
            ),
            $messages,
        );

        return new Transcript($chat->id->value, $chat->startedAt, $lines, $truncated);
    }
}
