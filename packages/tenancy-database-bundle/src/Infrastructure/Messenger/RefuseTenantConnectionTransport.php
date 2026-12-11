<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Infrastructure\Messenger;

use Override;
use Phil\TenancyDatabaseBundle\Domain\Exception\QueueFollowsTenant;
use SensitiveParameter;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\TransportFactoryInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;

/**
 * The Doctrine transport factory of Messenger, which refuses to build a transport on the connection that follows the
 * tenant: the worker would start, or the first message be sent, on a queue split between the tenants' databases.
 *
 * @implements TransportFactoryInterface<TransportInterface>
 */
final readonly class RefuseTenantConnectionTransport implements TransportFactoryInterface
{
    /**
     * @param TransportFactoryInterface<TransportInterface> $doctrine
     * @param string                                        $connection the name of the connection that follows the tenant
     */
    public function __construct(private TransportFactoryInterface $doctrine, private string $connection)
    {
    }

    /**
     * @param array<array-key, mixed> $options
     *
     * @throws QueueFollowsTenant when the DSN names the connection that follows the tenant
     */
    #[Override]
    public function createTransport(#[SensitiveParameter] string $dsn, #[SensitiveParameter] array $options, SerializerInterface $serializer): TransportInterface
    {
        // The connection is the host of the DSN, read with parse_url() before any option, as the Doctrine factory reads it.
        if ($this->connection === parse_url($dsn, \PHP_URL_HOST)) {
            $transport = $options['transport_name'] ?? null;

            throw QueueFollowsTenant::onConnection(\is_string($transport) ? $transport : 'doctrine://'.$this->connection, $this->connection);
        }

        return $this->doctrine->createTransport($dsn, $options, $serializer);
    }

    /**
     * @param array<array-key, mixed> $options
     */
    #[Override]
    public function supports(#[SensitiveParameter] string $dsn, #[SensitiveParameter] array $options): bool
    {
        return $this->doctrine->supports($dsn, $options);
    }
}
