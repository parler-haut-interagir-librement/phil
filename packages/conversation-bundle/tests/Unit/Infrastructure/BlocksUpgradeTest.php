<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Phil\ConversationBundle\Tests\Unit\Fixture\CopiesTheBlocks;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The upgrade from 0.2 on SQLite.
 */
#[CoversNothing]
final class BlocksUpgradeTest extends TestCase
{
    use CopiesTheBlocks;

    private function upgraded(): Connection
    {
        return DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
    }
}
