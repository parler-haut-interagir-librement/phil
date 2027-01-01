<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Infrastructure\Privacy;

use DateTimeImmutable;
use DateTimeInterface;
use Override;
use Phil\ConversationBundle\Domain\Exception\InvalidParticipant;
use Phil\ConversationBundle\Domain\Repository\ConversationRepository;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Domain\Model\Ticket;
use Phil\HelpdeskBundle\Domain\Repository\MailThreadRepository;
use Phil\HelpdeskBundle\Domain\Repository\TicketRepository;
use Phil\HelpdeskBundle\Domain\ValueObject\NotedMail;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\HelpdeskTables;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The help desk's part of an access or erasure request, the data subject being the participant's identifier: the
 * export lists the requests the person opened, is assigned, is an agent of or took part in, and the emails noted for
 * those they opened; the erasure wipes them as requester and as assignee — the requests stay, for the statistics of the queues —,
 * with the emails of the requests they opened and their notes as an agent. What the requests say is in their conversations, which
 * phil/conversation-bundle exports and erases.
 */
final readonly class HelpdeskPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'helpdesk';

    public function __construct(
        private TicketRepository $tickets,
        private MailThreadRepository $mails,
        private ConversationRepository $conversations,
    ) {
    }

    #[Override]
    public function module(): ModuleName
    {
        return ModuleName::fromString(self::MODULE);
    }

    #[Override]
    public function export(DataSubject $subject): array
    {
        $participant = $this->participant($subject);

        if (!$participant instanceof ParticipantId) {
            return [];
        }

        $requests = [];

        foreach ($this->tickets->concerning($participant) as $ticket) {
            $requests[$ticket->conversation->value] = $this->row($ticket, $ticket->isRequestedBy($participant) ? 'requester' : 'assignee');
        }

        foreach ($this->tickets->conversationsOfAgent($participant) as $conversation) {
            $ticket = $this->tickets->find($conversation);

            if ($ticket instanceof Ticket) {
                $requests[$conversation->value] ??= $this->row($ticket, 'agent');
            }
        }

        // An agent taken out of a request is no longer noted as one: only their participation remains, and nothing tells
        // it from that of someone who never was an agent.
        foreach ($this->conversations->conversationsOf($participant) as $entry) {
            $conversation = $entry->conversation->id;

            if (!isset($requests[$conversation->value]) && ($ticket = $this->tickets->find($conversation)) instanceof Ticket) {
                $requests[$conversation->value] = $this->row($ticket, 'participant');
            }
        }

        return [] === $requests ? [] : [
            'requests' => array_values($requests),
            'mails' => array_map(fn (NotedMail $noted): array => [
                'message_id' => $noted->mail->value,
                'conversation' => $noted->conversation->value,
                'noted_at' => $this->moment($noted->notedAt),
            ], $this->mails->ofRequests($this->requestedBy($participant))),
        ];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $participant = $this->participant($subject);

        if ($participant instanceof ParticipantId) {
            // The mails first: once the requester is wiped, nothing would tell an erasure run again which are theirs.
            $this->mails->forgetRequests($this->requestedBy($participant));
            $this->tickets->forget($participant);
        }

        return ErasureReport::of(self::MODULE, [
            HelpdeskTables::TICKET => ErasureEffect::Redacted,
            HelpdeskTables::MAIL => ErasureEffect::Deleted,
            HelpdeskTables::AGENT => ErasureEffect::Deleted,
        ]);
    }

    /**
     * @return list<ConversationId>
     */
    private function requestedBy(ParticipantId $participant): array
    {
        $requested = [];

        foreach ($this->tickets->concerning($participant) as $ticket) {
            if ($ticket->isRequestedBy($participant)) {
                $requested[] = $ticket->conversation;
            }
        }

        return $requested;
    }

    private function participant(DataSubject $subject): ?ParticipantId
    {
        try {
            return ParticipantId::fromString($subject->value);
        } catch (InvalidParticipant) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Ticket $ticket, string $role): array
    {
        return [
            'conversation' => $ticket->conversation->value,
            'role' => $role,
            'queue' => $ticket->queue()->value,
            'status' => $ticket->status()->value,
            'opened_at' => $this->moment($ticket->openedAt),
            'updated_at' => $this->moment($ticket->updatedAt()),
            'closed_at' => $this->moment($ticket->closedAt()),
        ];
    }

    private function moment(?DateTimeImmutable $moment): ?string
    {
        return $moment?->format(DateTimeInterface::ATOM);
    }
}
