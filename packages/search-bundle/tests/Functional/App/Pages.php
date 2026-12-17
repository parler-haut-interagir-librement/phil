<?php

declare(strict_types=1);

namespace Phil\SearchBundle\Tests\Functional\App;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Phil\SearchBundle\Application\Contract\VisibleDocuments;
use Phil\SearchBundle\Application\DocumentProvider;
use Phil\SearchBundle\Domain\ValueObject\Document;
use Phil\SearchBundle\Tests\Functional\App\Entity\Page;

/**
 * The pages, but the private ones; at each search, the pages found that are still public.
 */
final readonly class Pages implements DocumentProvider, VisibleDocuments
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function index(): string
    {
        return 'pages';
    }

    public function supports(object $resource): bool
    {
        return $resource instanceof Page;
    }

    public function document(object $resource): ?Document
    {
        \assert($resource instanceof Page);

        return $resource->private ? null : Document::of('pages', $resource->id, ['title' => $resource->title], ['locale' => $resource->locale]);
    }

    public function id(object $resource): string
    {
        \assert($resource instanceof Page);

        return $resource->id;
    }

    public function all(): iterable
    {
        return $this->entityManager->getRepository(Page::class)->findAll();
    }

    public function visible(array $ids): array
    {
        $rows = $this->entityManager->getConnection()->fetchFirstColumn('SELECT id FROM page WHERE private = ? AND id IN (?)', [false, $ids], [ParameterType::BOOLEAN, ArrayParameterType::STRING]);

        return array_values(array_filter($rows, \is_string(...)));
    }
}
