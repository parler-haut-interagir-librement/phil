<?php

declare(strict_types=1);

namespace Phil\CommerceProductTemplateBundle\Tests\Integration;

use Override;
use Phil\CommerceProductTemplateBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\CommerceProductTemplateBundle\Infrastructure\Doctrine\DesignJsonDefaultListener;
use Phil\CommerceProductTemplateBundle\Infrastructure\Doctrine\DoctrineProductGroupRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * On MySQL 8.4, read from `PHIL_TEST_MYSQL_URL`, whose default collation folds case and accents.
 */
#[CoversClass(BinaryKeysListener::class)]
#[CoversClass(DesignJsonDefaultListener::class)]
#[CoversClass(DoctrineProductGroupRepository::class)]
#[Group('mysql')]
final class MySqlBinaryKeysTest extends ServerBinaryKeysTestCase
{
    #[Override]
    protected function variable(): string
    {
        return 'PHIL_TEST_MYSQL_URL';
    }
}
