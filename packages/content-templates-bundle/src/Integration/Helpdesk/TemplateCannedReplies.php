<?php

declare(strict_types=1);

namespace Phil\ContentTemplatesBundle\Integration\Helpdesk;

use DateTimeZone;
use Override;
use Phil\ContentTemplates\Context;
use Phil\ContentTemplates\Exception\ContentTemplatesExceptionInterface;
use Phil\ContentTemplates\Field;
use Phil\ContentTemplates\Format;
use Phil\ContentTemplates\Purpose;
use Phil\ContentTemplates\Scope;
use Phil\ContentTemplates\Template;
use Phil\ContentTemplates\TemplateLibrary;
use Phil\ContentTemplates\Variables;
use Phil\HelpdeskBundle\Application\CannedReply;
use Phil\HelpdeskBundle\Application\Contract\CannedReplies;
use Phil\HelpdeskBundle\Domain\Exception\CannedReplyNotFound;
use Phil\HelpdeskBundle\Domain\Model\Ticket;

/**
 * The canned replies of phil/helpdesk-bundle drawn from the content templates: the support replies of the queue of the
 * request — container `helpdesk-queue:<queue>` — then the global ones. The desk posts plain text and an agent fills no
 * field, so only a template in plain text without a required field is offered, or written.
 */
final readonly class TemplateCannedReplies implements CannedReplies
{
    /** The type of the container of a queue's replies. */
    public const string SCOPE_TYPE = 'helpdesk-queue';

    public function __construct(
        private TemplateLibrary $library,
        private DateTimeZone $timezone = new DateTimeZone('UTC'),
    ) {
    }

    /**
     * The variables a reply may declare beyond the standard ones, which the adapter fills from the request.
     */
    public static function variables(): Variables
    {
        return Variables::standard()
            ->with('ticket.queue', 'The queue of the request.')
            ->with('ticket.status', 'Where the request stands: new, open, waiting, resolved or closed.');
    }

    public static function scope(Ticket $ticket): Scope
    {
        return Scope::container(self::SCOPE_TYPE, $ticket->queue()->value);
    }

    #[Override]
    public function for(Ticket $ticket): array
    {
        $offered = [];

        foreach ($this->library->offered(Purpose::SupportReply, self::scope($ticket)) as $template) {
            if ($this->fits($template)) {
                $offered[] = new CannedReply($template->id, $template->label);
            }
        }

        return $offered;
    }

    #[Override]
    public function render(string $id, Ticket $ticket, ?string $locale = null): string
    {
        $scope = self::scope($ticket);

        try {
            $template = $this->library->get($id, Purpose::SupportReply, $scope);

            if (!$this->fits($template)) {
                throw CannedReplyNotFound::of($id);
            }

            $context = Context::of(['ticket.queue' => $ticket->queue()->value, 'ticket.status' => $ticket->status()->value], $this->timezone);

            return trim($this->library->use($id, Purpose::SupportReply, $scope, [], $context, $locale)->text);
        } catch (ContentTemplatesExceptionInterface) {
            throw CannedReplyNotFound::of($id);
        }
    }

    private function fits(Template $template): bool
    {
        return Format::Text === $template->format
            && !array_any($template->fields(), static fn (Field $field): bool => $field->required);
    }
}
