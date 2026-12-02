<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Domain\Contract;

use Phil\GlossaryBundle\Domain\Model\Term;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;

/**
 * Where the terms are kept.
 */
interface TermRepositoryInterface
{
    /** The most terms one glossary in one locale holds. */
    public const int MAX_TERMS = 10_000;

    /**
     * The terms of a glossary in a locale, by slug, up to MAX_TERMS.
     *
     * @return list<Term>
     */
    public function inScope(GlossaryScope $scope): array;

    public function find(GlossaryScope $scope, string $slug): ?Term;

    /**
     * Keeps a new or changed term at once.
     */
    public function save(Term $term): void;

    public function remove(Term $term): void;
}
