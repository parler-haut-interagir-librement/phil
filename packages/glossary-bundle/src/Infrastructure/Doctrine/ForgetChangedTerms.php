<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Infrastructure\Doctrine;

use Phil\GlossaryBundle\Application\Glossary;
use Phil\GlossaryBundle\Domain\Model\Term;

/**
 * Has the glossary forget the scope of a term the application wrote through Doctrine on its own — an administration
 * page, a fixture, an import —, as `Terms` does for the terms it writes.
 */
final readonly class ForgetChangedTerms
{
    public function __construct(
        private Glossary $glossary,
    ) {
    }

    public function postPersist(Term $term): void
    {
        $this->glossary->forget($term->scope());
    }

    public function postUpdate(Term $term): void
    {
        $this->glossary->forget($term->scope());
    }

    public function postRemove(Term $term): void
    {
        $this->glossary->forget($term->scope());
    }
}
