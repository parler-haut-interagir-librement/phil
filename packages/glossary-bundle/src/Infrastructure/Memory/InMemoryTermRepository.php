<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Infrastructure\Memory;

use Override;
use Phil\GlossaryBundle\Domain\Contract\TermRepositoryInterface;
use Phil\GlossaryBundle\Domain\Model\Term;
use Phil\GlossaryBundle\Domain\ValueObject\GlossaryScope;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The terms in memory, for tests and demonstrations: forgotten when the kernel resets the service.
 */
final class InMemoryTermRepository implements TermRepositoryInterface, ResetInterface
{
    /** @var array<string, Term> by identifier */
    private array $terms = [];

    #[Override]
    public function inScope(GlossaryScope $scope): array
    {
        $terms = array_filter($this->terms, static fn (Term $term): bool => $term->scope()->key() === $scope->key());
        usort($terms, static fn (Term $a, Term $b): int => strcmp($a->slug(), $b->slug()));

        return \array_slice($terms, 0, self::MAX_TERMS);
    }

    #[Override]
    public function find(GlossaryScope $scope, string $slug): ?Term
    {
        foreach ($this->terms as $term) {
            if ($term->slug() === $slug && $term->scope()->key() === $scope->key()) {
                return $term;
            }
        }

        return null;
    }

    #[Override]
    public function save(Term $term): void
    {
        $this->terms[$term->id()] = $term;
    }

    #[Override]
    public function remove(Term $term): void
    {
        unset($this->terms[$term->id()]);
    }

    #[Override]
    public function reset(): void
    {
        $this->terms = [];
    }
}
