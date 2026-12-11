<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Infrastructure\Messenger;

use Override;
use Phil\TenancyDatabaseBundle\Domain\Exception\QueueFollowsTenant;
use Phil\TenancyDatabaseBundle\Infrastructure\Messenger\RefuseTenantConnectionTransport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;
use Symfony\Component\Messenger\Transport\TransportFactoryInterface;
use Symfony\Component\Messenger\Transport\TransportInterface;

#[CoversClass(RefuseTenantConnectionTransport::class)]
final class RefuseTenantConnectionTransportTest extends TestCase
{
    /**
     * @var TransportFactoryInterface<TransportInterface>&object{created: list<array{string, array<array-key, mixed>, SerializerInterface}>, supported: list<string>}
     */
    private TransportFactoryInterface $doctrine;

    private RefuseTenantConnectionTransport $factory;

    protected function setUp(): void
    {
        $this->doctrine = new class implements TransportFactoryInterface {
            /** @var list<array{string, array<array-key, mixed>, SerializerInterface}> */
            public array $created = [];

            /** @var list<string> */
            public array $supported = [];

            /**
             * @param array<array-key, mixed> $options
             */
            #[Override]
            public function createTransport(string $dsn, array $options, SerializerInterface $serializer): TransportInterface
            {
                $this->created[] = [$dsn, $options, $serializer];

                return new InMemoryTransport();
            }

            /**
             * @param array<array-key, mixed> $options
             */
            #[Override]
            public function supports(string $dsn, array $options): bool
            {
                $this->supported[] = $dsn;

                return str_starts_with($dsn, 'doctrine://');
            }
        };
        $this->factory = new RefuseTenantConnectionTransport($this->doctrine, 'tenants');
    }

    public function testATransportOnTheConnectionThatFollowsTheTenantIsRefusedByItsName(): void
    {
        $this->expectExceptionObject(QueueFollowsTenant::onConnection('async', 'tenants'));

        try {
            $this->factory->createTransport('doctrine://tenants?queue_name=mail', ['transport_name' => 'async'], new PhpSerializer());
        } finally {
            self::assertSame([], $this->doctrine->created, 'Nothing was built.');
        }
    }

    public function testATransportWithoutANameIsRefusedByItsConnection(): void
    {
        $this->expectExceptionObject(QueueFollowsTenant::onConnection('doctrine://tenants', 'tenants'));

        $this->factory->createTransport('doctrine://tenants', ['transport_name' => 7], new PhpSerializer());
    }

    public function testATransportOnAnotherConnectionIsBuiltByTheDoctrineFactory(): void
    {
        $serializer = new PhpSerializer();
        $options = ['transport_name' => 'async', 'use_notify' => false];

        foreach (['doctrine://messenger', 'doctrine://tenants_queue', 'doctrine://'] as $dsn) {
            self::assertInstanceOf(InMemoryTransport::class, $this->factory->createTransport($dsn, $options, $serializer));
        }

        self::assertSame([
            ['doctrine://messenger', $options, $serializer],
            ['doctrine://tenants_queue', $options, $serializer],
            ['doctrine://', $options, $serializer],
        ], $this->doctrine->created);
    }

    public function testTheDsnsAreThoseOfTheDoctrineFactory(): void
    {
        self::assertTrue($this->factory->supports('doctrine://messenger', []));
        self::assertFalse($this->factory->supports('redis://localhost', []));
        self::assertSame(['doctrine://messenger', 'redis://localhost'], $this->doctrine->supported);
    }
}
