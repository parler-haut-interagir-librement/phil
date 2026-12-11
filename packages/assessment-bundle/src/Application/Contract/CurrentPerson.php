<?php

declare(strict_types=1);

namespace Phil\AssessmentBundle\Application\Contract;

/**
 * The person signed in, by the identifier the application gives them, or nobody.
 */
interface CurrentPerson
{
    public function current(): ?string;
}
