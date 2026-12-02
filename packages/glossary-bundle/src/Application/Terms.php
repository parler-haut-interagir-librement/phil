<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Application;

use Phil\GlossaryBundle\Domain\Contract\TermRepositoryInterface;
use Phil\GlossaryBundle\Domain\Exception\InvalidTerm;
use Phil\GlossaryBundle\Domain\Model\Term;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryEntry;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Psr\Clock\ClockInterface;

/**
 * Writes the terms of the glossaries, then has the glossary forget the scope it changed: defines a new term or revises
 * one, its slug included, and removes one.
 */
final readonly class Terms
{
    public function __construct(
        private TermRepositoryInterface $repository,
        private Glossary $glossary,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Defines the term of the entry's slug, or revises it when it exists.
     */
    public function define(GlossaryScope $scope, GlossaryEntry $entry): Term
    {
        return $this->revise($scope, $entry->slug->value, $entry);
    }

    /**
     * Revises the term of a slug — or defines it when there is none — with an entry that may bear another slug, as long
     * as no other term of the scope bears it.
     */
    public function revise(GlossaryScope $scope, string $slug, GlossaryEntry $entry): Term
    {
        $term = $this->repository->find($scope, $slug);

        if ($entry->slug->value !== $slug && $this->repository->find($scope, $entry->slug->value) instanceof Term) {
            throw InvalidTerm::because(\sprintf('Another term of "%s" is "%s" already.', $scope->key(), $entry->slug->value));
        }

        if (!$term instanceof Term) {
            if (\count($this->repository->inScope($scope)) >= TermRepositoryInterface::MAX_TERMS) {
                throw InvalidTerm::because(\sprintf('The glossary "%s" holds %d terms, the most it may.', $scope->key(), TermRepositoryInterface::MAX_TERMS));
            }

            $term = new Term($scope, $entry, $this->clock->now());
        } else {
            $term->revise($entry, $this->clock->now());
        }

        $this->repository->save($term);
        $this->glossary->forget($scope);

        return $term;
    }

    /**
     * Removes the term of a slug; false when there was none.
     */
    public function remove(GlossaryScope $scope, string $slug): bool
    {
        $term = $this->repository->find($scope, $slug);

        if (!$term instanceof Term) {
            return false;
        }

        $this->repository->remove($term);
        $this->glossary->forget($scope);

        return true;
    }
}
