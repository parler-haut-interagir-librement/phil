<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Infrastructure\Http;

use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Domain\Model\Ticket;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The absolute link to a request for the person a mail goes to: the requester's page for its requester, the agents'
 * page for anyone else, so that each opens the same request where they may read it. The link is absolute, for a mail
 * read on another device; outside a request, the router builds it on its `default_uri`.
 */
final readonly class TicketLinks
{
    public function __construct(
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function for(Ticket $ticket, ParticipantId $recipient): string
    {
        $route = $ticket->isRequestedBy($recipient) ? RequesterController::REQUEST_ROUTE : AgentController::TICKET_ROUTE;

        return $this->urls->generate($route, ['id' => $ticket->conversation->value], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
