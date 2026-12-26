<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Infrastructure;

use Override;
use Phil\MenuBuilderUi\Domain\Model\StoredOutline;
use Phil\MenuBuilderUi\Infrastructure\Doctrine\DoctrineOutlineRepository;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The outlines on SQLite, in memory.
 */
#[CoversClass(DoctrineOutlineRepository::class)]
#[CoversClass(StoredOutline::class)]
final class DoctrineOutlineRepositoryTest extends RepositoryTestCase
{
    #[Override]
    protected function url(): string
    {
        return 'sqlite:///:memory:';
    }
}
