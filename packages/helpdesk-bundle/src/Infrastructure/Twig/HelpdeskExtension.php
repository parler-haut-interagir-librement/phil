<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Infrastructure\Twig;

use Phil\ConversationBundle\Application\Contract\ParticipantDirectory;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Domain\Model\Ticket;
use Phil\HelpdeskBundle\Infrastructure\Http\TicketLinks;
use Twig\Attribute\AsTwigFunction;

/**
 * The functions of the bundle's templates and of the application's mails: `phil_helpdesk_kit()`, the name under which
 * a recipe of the kit is installed, `phil_helpdesk_name()`, the name the directory of the conversations gives a
 * participant, and `phil_helpdesk_link()`, the absolute link to a request for the person a mail goes to.
 */
final readonly class HelpdeskExtension
{
    public function __construct(
        private KitComponents $kit,
        private ParticipantDirectory $directory,
        private TicketLinks $links,
    ) {
    }

    /**
     * `{% component (phil_helpdesk_kit('Button')) %}`.
     */
    #[AsTwigFunction(name: 'phil_helpdesk_kit')]
    public function kit(string $recipe): string
    {
        return $this->kit->name($recipe);
    }

    #[AsTwigFunction(name: 'phil_helpdesk_name')]
    public function name(?ParticipantId $participant): ?string
    {
        return $participant instanceof ParticipantId ? $this->directory->displayName($participant) : null;
    }

    /**
     * `{{ phil_helpdesk_link(ticket, recipient) }}`.
     */
    #[AsTwigFunction(name: 'phil_helpdesk_link')]
    public function link(Ticket $ticket, ParticipantId $recipient): string
    {
        return $this->links->for($ticket, $recipient);
    }
}
