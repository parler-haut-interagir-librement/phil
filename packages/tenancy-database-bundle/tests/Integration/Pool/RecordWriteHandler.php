<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Integration\Pool;

use Doctrine\DBAL\Connection;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use RuntimeException;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Writes the label of the message with the tenant it is handled in, an empty string for none, on the connection that
 * follows the tenant.
 */
#[AsMessageHandler]
final readonly class RecordWriteHandler
{
    public function __construct(
        private TenantContext $context,
        private Connection $connection,
    ) {
    }

    public function __invoke(RecordWrite $message): void
    {
        if (null !== $message->enter) {
            $this->context->enter(TenantId::fromString($message->enter));
        }

        if ($message->leaveOpen) {
            $this->connection->beginTransaction();
        }

        $this->connection->insert('pool_write', ['label' => $message->label, 'tenant' => $this->context->current()->value ?? '']);

        if ($message->fail) {
            throw new RuntimeException('The handler failed after writing.');
        }
    }
}
