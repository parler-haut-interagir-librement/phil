<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Infrastructure\Audit;

use Phil\AuditBundle\Application\AuditTrail;
use Phil\AuditBundle\Domain\Chain\Facts;
use Phil\AuditBundle\Domain\Chain\Subject;
use Phil\ContentBundle\Application\Publication\VersionErased;

/**
 * Writes each erased version to the trail of phil/audit-bundle: the content as the subject, who erased as the actor,
 * the version, the rows and the working copies removed, and the request answered. Never a value of the erased rows: the trail would keep what
 * the erasure took away.
 */
final readonly class AuditVersionErasures
{
    public const string ACTION = 'content.version.erased';

    public const string SUBJECT = 'content';

    public function __construct(
        private AuditTrail $trail,
        private string $segment = 'content',
    ) {
    }

    public function __invoke(VersionErased $event): void
    {
        $this->trail->record(
            $this->segment,
            ['version' => $event->version, 'rows' => $event->rows, 'copies' => $event->copies, 'request' => $event->request],
            Facts::of(self::ACTION, $event->erasedBy, Subject::of(self::SUBJECT, $event->reference)),
        );
    }
}
