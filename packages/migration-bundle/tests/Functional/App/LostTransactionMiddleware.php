<?php

declare(strict_types=1);

namespace Phil\MigrationBundle\Tests\Functional\App;

use Override;
use RuntimeException;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

/**
 * Stands for `doctrine_transaction` on MySQL after a migration that changed a table: its savepoint is gone, and every
 * message is refused.
 */
final class LostTransactionMiddleware implements MiddlewareInterface
{
    #[Override]
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        throw new RuntimeException('SAVEPOINT DOCTRINE_2 does not exist');
    }
}
