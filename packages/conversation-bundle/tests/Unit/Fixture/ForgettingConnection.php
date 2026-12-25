<?php

declare(strict_types=1);

namespace Phil\ConversationBundle\Tests\Unit\Fixture;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Override;

/**
 * A connection on which the direct conversations lose their key as soon as a refused one is rolled back, as when a
 * participant of the conversation that took the key is erased at that moment.
 */
final class ForgettingConnection extends Connection
{
    public static function sqlite(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true, 'wrapperClass' => self::class]);
        Store::create($connection);

        return $connection;
    }

    #[Override]
    public function rollBack(): void
    {
        parent::rollBack();

        $this->executeStatement('UPDATE phil_conversation SET direct_key = NULL');
    }
}
