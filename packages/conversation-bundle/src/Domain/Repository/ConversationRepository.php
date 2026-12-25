<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Domain\Repository;

use DateTimeImmutable;
use Phil\ConversationBundle\Domain\Exception\DirectConversationExists;
use Phil\ConversationBundle\Domain\Exception\NotAParticipant;
use Phil\ConversationBundle\Domain\Model\Conversation;
use Phil\ConversationBundle\Domain\Model\Message;
use Phil\ConversationBundle\Domain\Model\Participation;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\InboxEntry;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;

/**
 * Where conversations, their participants and their messages are kept. Subjects and bodies come in and go out in the
 * clear: the store seals them at rest.
 */
interface ConversationRepository
{
    public function find(ConversationId $id): ?Conversation;

    /**
     * Keeps a new conversation, its participants and its first message, which it numbers, all together or not at all.
     *
     * @param list<Participation> $participations
     *
     * @throws DirectConversationExists when the two participants of a direct conversation already share another one
     */
    public function start(Conversation $conversation, array $participations, Message $message): void;

    /**
     * The direct conversation between two participants, whether or not they left it.
     */
    public function directBetween(ParticipantId $one, ParticipantId $other): ?Conversation;

    /**
     * Every participation of the conversation, active or left, in the order they joined.
     *
     * @return list<Participation>
     */
    public function participations(ConversationId $id): array;

    public function participation(ConversationId $id, ParticipantId $participant): ?Participation;

    /**
     * Keeps a message of an active participant and numbers it: it becomes the last of the conversation, read by its
     * author. A departure or an erasure of the author at the same moment comes either before it, and refuses it, or
     * after it.
     *
     * @throws NotAParticipant when the author is not, or is no longer, an active participant
     */
    public function append(Message $message): void;

    /**
     * Adds a new participant: the only call that does, so that no other brings an erased one back.
     */
    public function join(Participation $participation): void;

    /**
     * Brings back a participant who left.
     */
    public function rejoin(ConversationId $id, ParticipantId $participant): void;

    /**
     * Notes that the participant read up to a sequence; the mark never moves back.
     */
    public function read(ConversationId $id, ParticipantId $participant, int $upTo): void;

    public function mute(ConversationId $id, ParticipantId $participant, bool $muted): void;

    /**
     * Notes the departure of an active participant.
     */
    public function leave(ConversationId $id, ParticipantId $participant, DateTimeImmutable $at): void;

    /**
     * Up to `$limit` messages of the conversation, those before the sequence `$before` when it is given, the latest
     * ones, in the order they were sent.
     *
     * @param positive-int $limit
     *
     * @return list<Message>
     */
    public function messages(ConversationId $id, int $limit, ?int $before = null): array;

    /**
     * Up to `$limit` conversations the participant is active in, latest message first, those whose last sequence is
     * before `$before` when it is given.
     *
     * @param positive-int $limit
     *
     * @return list<InboxEntry>
     */
    public function inbox(ParticipantId $participant, int $limit, ?int $before = null): array;

    /**
     * How many of the participant's active conversations hold messages of the others the participant has not read.
     */
    public function unreadConversations(ParticipantId $participant): int;

    /**
     * Every conversation the participant took part in, active or left, with their participation.
     *
     * @return list<InboxEntry>
     */
    public function conversationsOf(ParticipantId $participant): array;

    /**
     * Every message the participant wrote.
     *
     * @return list<Message>
     */
    public function messagesBy(ParticipantId $participant): array;

    /**
     * Erases the participant: the body and author of each of their messages are wiped, with the subject of the
     * conversations they opened, their participations removed, and the conversations left without anyone removed with
     * their messages.
     *
     * @return array{messages: int, participations: int, conversations: int}
     */
    public function forget(ParticipantId $participant): array;
}
