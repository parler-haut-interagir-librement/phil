<?php

declare(strict_types=1);

namespace Phil\LiveChat;

use DateTimeImmutable;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use SensitiveParameter;

/**
 * A chat with a visitor: the conversation it runs in, whose identifier is the chat's, the visitor who opened it, the
 * hash of the token that lets the visitor back in, the name the visitor gave if any, its status, its agent, and its
 * moments. The messages live in the conversation, sealed at rest.
 *
 * Every change gives a new chat whose version is one more: a store keeps a change only over the version it was made from,
 * so that two agents never take the same chat.
 */
final readonly class Chat
{
    public function __construct(
        public ConversationId $id,
        public ParticipantId $visitor,
        public string $tokenHash,
        public ?string $visitorName,
        public ChatStatus $status,
        public ?ParticipantId $agent,
        public DateTimeImmutable $startedAt,
        public DateTimeImmutable $lastActivityAt,
        public ?DateTimeImmutable $closedAt = null,
        public int $transcriptsSent = 0,
        public int $version = 1,
    ) {
    }

    public function isOpen(): bool
    {
        return ChatStatus::Closed !== $this->status;
    }

    public function isAssignedTo(ParticipantId $agent): bool
    {
        return $this->agent instanceof ParticipantId && $this->agent->equals($agent);
    }

    /**
     * Whether the token is the visitor's, compared in constant time.
     */
    public function opensWith(#[SensitiveParameter] string $token): bool
    {
        return hash_equals($this->tokenHash, self::hash($token));
    }

    /**
     * The hash a chat keeps of its visitor's token.
     */
    public static function hash(#[SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    public function takenBy(ParticipantId $agent, DateTimeImmutable $at): self
    {
        return $this->with(ChatStatus::Active, $agent, $at, null, $this->transcriptsSent);
    }

    public function touched(DateTimeImmutable $at): self
    {
        return $this->with($this->status, $this->agent, $at, null, $this->transcriptsSent);
    }

    public function closed(DateTimeImmutable $at): self
    {
        return $this->with(ChatStatus::Closed, $this->agent, $this->lastActivityAt, $at, $this->transcriptsSent);
    }

    public function transcriptSent(): self
    {
        return $this->with($this->status, $this->agent, $this->lastActivityAt, $this->closedAt, $this->transcriptsSent + 1);
    }

    private function with(ChatStatus $status, ?ParticipantId $agent, DateTimeImmutable $lastActivityAt, ?DateTimeImmutable $closedAt, int $transcriptsSent): self
    {
        return new self(
            $this->id,
            $this->visitor,
            $this->tokenHash,
            $this->visitorName,
            $status,
            $agent,
            $this->startedAt,
            $lastActivityAt,
            $closedAt,
            $transcriptsSent,
            $this->version + 1,
        );
    }
}
