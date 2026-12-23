<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Benchmark\Fixture;

use Doctrine\Persistence\ManagerRegistry;
use Doctrine\Persistence\ObjectManager;
use Doctrine\Persistence\ObjectRepository;
use LogicException;
use Override;
use stdClass;

/**
 * The entity managers of an application without a container: only their list is ever asked for.
 */
final readonly class Registry implements ManagerRegistry
{
    /**
     * @var array<string, ObjectManager>
     */
    private array $managers;

    public function __construct(?ObjectManager $manager = null)
    {
        $this->managers = $manager instanceof ObjectManager ? ['default' => $manager] : [];
    }

    #[Override]
    public function getDefaultConnectionName(): string
    {
        return 'default';
    }

    #[Override]
    public function getConnection(?string $name = null): stdClass
    {
        return new stdClass();
    }

    #[Override]
    public function getConnections(): array
    {
        return [];
    }

    #[Override]
    public function getConnectionNames(): array
    {
        return [];
    }

    #[Override]
    public function getDefaultManagerName(): string
    {
        return 'default';
    }

    #[Override]
    public function getManager(?string $name = null): ObjectManager
    {
        return $this->managers['default'] ?? throw new LogicException('No manager.');
    }

    #[Override]
    public function getManagers(): array
    {
        return $this->managers;
    }

    #[Override]
    public function resetManager(?string $name = null): ObjectManager
    {
        throw new LogicException('No manager is reset.');
    }

    #[Override]
    public function getManagerNames(): array
    {
        return [];
    }

    #[Override]
    public function getRepository(string $persistentObject, ?string $persistentManagerName = null): ObjectRepository
    {
        throw new LogicException('No repository.');
    }

    #[Override]
    public function getManagerForClass(string $class): ?ObjectManager
    {
        return $this->managers['default'] ?? null;
    }
}
