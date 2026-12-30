<?php

declare(strict_types=1);

namespace Phil\FormsAutosaveBundle\Infrastructure\Privacy;

use Override;
use Phil\FormsAutosaveBundle\Application\Contract\DraftOwner;
use Phil\PrivacyBundle\Application\Contract\CurrentDataSubject;

/**
 * The person `phil/privacy-bundle` answers requests about, so that a request names the drafts by the identifier they are
 * kept under: the user identifier of Symfony Security, often an address, may be another.
 */
final readonly class DataSubjectDraftOwner implements DraftOwner
{
    public function __construct(
        private CurrentDataSubject $subjects,
    ) {
    }

    #[Override]
    public function current(): ?string
    {
        return $this->subjects->current()?->value;
    }
}
