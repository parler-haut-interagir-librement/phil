<?php

declare(strict_types=1);

namespace Phil\FormsAutosaveBundle\Infrastructure\Privacy;

use DateTimeInterface;
use Override;
use Phil\FormsAutosaveBundle\Application\DraftCopy;
use Phil\FormsAutosaveBundle\Application\Drafts;
use Phil\FormsAutosaveBundle\Domain\Model\Draft;
use Phil\PrivacyBundle\Application\Contract\PersonalDataEraser;
use Phil\PrivacyBundle\Application\Contract\PersonalDataExporter;
use Phil\PrivacyBundle\Domain\Retention\ErasureEffect;
use Phil\PrivacyBundle\Domain\Subject\DataSubject;
use Phil\PrivacyBundle\Domain\Subject\ErasureReport;
use Phil\PrivacyBundle\Domain\Subject\ModuleName;

/**
 * The drafts' part of an access or erasure request: what the person typed and has not sent, kept on the server. A draft
 * that does not open is exported with its dates and `unreadable`. The copies in the person's browsers are out of reach.
 */
final readonly class DraftsPrivacy implements PersonalDataExporter, PersonalDataEraser
{
    public const string MODULE = 'forms_autosave';

    public function __construct(
        private Drafts $drafts,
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
        $drafts = array_map(static fn (array $kept): array => [
            'saved_at' => $kept['draft']->savedAt()->format(DateTimeInterface::ATOM),
            'delete_after' => $kept['draft']->expiresAt()->format(DateTimeInterface::ATOM),
            ...$kept['copy'] instanceof DraftCopy ? ['fields' => $kept['copy']->content->fields] : ['unreadable' => true],
        ], $this->drafts->ofUser($subject->value));

        return [] === $drafts ? [] : ['drafts' => $drafts];
    }

    #[Override]
    public function erase(DataSubject $subject): ErasureReport
    {
        $this->drafts->forgetUser($subject->value);

        return ErasureReport::of(self::MODULE, [Draft::TABLE => ErasureEffect::Deleted]);
    }
}
