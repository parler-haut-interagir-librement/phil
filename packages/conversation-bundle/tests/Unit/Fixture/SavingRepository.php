<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Tests\Unit\Fixture;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\ConversationBundle\Domain\Model\Conversation;
use Phil\ConversationBundle\Domain\Model\Message;
use Phil\ConversationBundle\Domain\Model\Participation;
use Phil\ConversationBundle\Domain\Repository\ConversationRepository;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;

/**
 * A repository that gives everything to another, keeps the identifier of each conversation it is asked to start, and
 * lets another request run to its end right before the next write.
 */
final class SavingRepository implements ConversationRepository
{
    /** @var list<string> */
    public array $started = [];

    public function __construct(
        private readonly ConversationRepository $inner,
        private ?Closure $other = null,
    ) {
    }

    #[Override]
    public function find(ConversationId $id): ?Conversation
    {
        return $this->inner->find($id);
    }

    #[Override]
    public function start(Conversation $conversation, array $participations, Message $message): void
    {
        $this->started[] = $conversation->id->value;
        $this->overtaken();
        $this->inner->start($conversation, $participations, $message);
    }

    #[Override]
    public function directBetween(ParticipantId $one, ParticipantId $other): ?Conversation
    {
        return $this->inner->directBetween($one, $other);
    }

    #[Override]
    public function participations(ConversationId $id): array
    {
        return $this->inner->participations($id);
    }

    #[Override]
    public function participation(ConversationId $id, ParticipantId $participant): ?Participation
    {
        return $this->inner->participation($id, $participant);
    }

    #[Override]
    public function append(Message $message): void
    {
        $this->overtaken();
        $this->inner->append($message);
    }

    #[Override]
    public function join(Participation $participation): void
    {
        $this->overtaken();
        $this->inner->join($participation);
    }

    #[Override]
    public function rejoin(ConversationId $id, ParticipantId $participant): void
    {
        $this->overtaken();
        $this->inner->rejoin($id, $participant);
    }

    #[Override]
    public function read(ConversationId $id, ParticipantId $participant, int $upTo): void
    {
        $this->overtaken();
        $this->inner->read($id, $participant, $upTo);
    }

    #[Override]
    public function mute(ConversationId $id, ParticipantId $participant, bool $muted): void
    {
        $this->overtaken();
        $this->inner->mute($id, $participant, $muted);
    }

    #[Override]
    public function leave(ConversationId $id, ParticipantId $participant, DateTimeImmutable $at): void
    {
        $this->overtaken();
        $this->inner->leave($id, $participant, $at);
    }

    #[Override]
    public function messages(ConversationId $id, int $limit, ?int $before = null): array
    {
        return $this->inner->messages($id, $limit, $before);
    }

    #[Override]
    public function inbox(ParticipantId $participant, int $limit, ?int $before = null): array
    {
        return $this->inner->inbox($participant, $limit, $before);
    }

    #[Override]
    public function unreadConversations(ParticipantId $participant): int
    {
        return $this->inner->unreadConversations($participant);
    }

    #[Override]
    public function conversationsOf(ParticipantId $participant): array
    {
        return $this->inner->conversationsOf($participant);
    }

    #[Override]
    public function messagesBy(ParticipantId $participant): array
    {
        return $this->inner->messagesBy($participant);
    }

    #[Override]
    public function forget(ParticipantId $participant): array
    {
        return $this->inner->forget($participant);
    }

    private function overtaken(): void
    {
        $other = $this->other;
        $this->other = null;

        if ($other instanceof Closure) {
            $other();
        }
    }
}
