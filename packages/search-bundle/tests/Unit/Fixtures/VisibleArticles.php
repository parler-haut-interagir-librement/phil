<?php

declare(strict_types=1);

namespace Phil\SearchBundle\Tests\Unit\Fixtures;

use Override;
use Phil\SearchBundle\Application\Contract\VisibleDocuments;
use Phil\SearchBundle\Application\DocumentProvider;
use Phil\SearchBundle\Domain\ValueObject\Document;

/**
 * A provider whose index the tests only search: some of the documents found the person asking may no longer see;
 * the questions it was asked.
 */
final class VisibleArticles implements DocumentProvider, VisibleDocuments
{
    /** @var list<list<string>> */
    public array $asked = [];

    /**
     * @param list<string> $hidden
     */
    public function __construct(
        private readonly array $hidden,
        private readonly string $index = 'articles',
    ) {
    }

    #[Override]
    public function index(): string
    {
        return $this->index;
    }

    #[Override]
    public function visible(array $ids): array
    {
        $this->asked[] = $ids;

        return array_values(array_diff($ids, $this->hidden));
    }

    #[Override]
    public function supports(object $resource): bool
    {
        return false;
    }

    #[Override]
    public function document(object $resource): ?Document
    {
        return null;
    }

    #[Override]
    public function id(object $resource): string
    {
        return '';
    }

    #[Override]
    public function all(): iterable
    {
        return [];
    }
}
