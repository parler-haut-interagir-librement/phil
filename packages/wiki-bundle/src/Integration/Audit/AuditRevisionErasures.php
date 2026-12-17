<?php

declare(strict_types=1);

namespace Phil\WikiBundle\Integration\Audit;

use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Domain\Chain\Facts;
use Phil\AuditBundle\Domain\Chain\Subject;
use Phil\WikiBundle\Domain\Event\PageRevisionErased;

/**
 * Writes each erased revision to the trail of phil/audit-bundle: the page as the subject, the member who erased as the
 * actor, the revision number and the request answered. Never the erased content, title or summary: the trail would
 * keep what the erasure took away.
 */
final readonly class AuditRevisionErasures
{
    public const string ACTION = 'wiki.revision.erased';

    public const string SUBJECT = 'wiki_page';

    public function __construct(
        private AuditTrail $trail,
        private string $segment = 'wiki',
    ) {
    }

    public function __invoke(PageRevisionErased $event): void
    {
        $this->trail->record(
            $this->segment,
            ['revision' => $event->revision, 'request' => $event->request],
            Facts::of(self::ACTION, $event->erasedBy, Subject::of(self::SUBJECT, $event->pageId)),
        );
    }
}
