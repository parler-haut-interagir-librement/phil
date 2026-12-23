<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Benchmark;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Generator;
use LogicException;
use Phil\Bench\Attribute\BeforeMethods;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;
use Phil\Bench\Attribute\Warmup;
use Phil\TenancyBundle\Infrastructure\KeyManagement\TenantEncryptedColumns;
use Phil\TenancyBundle\Tests\Benchmark\Fixture\Registry;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;

/**
 * Under PHP-FPM, the first flush of each request reads the encrypted columns: every entity of the application is asked
 * for, whichever one is written. The entity manager is new, its metadata already in the cache of Doctrine, as in
 * production; the entity classes are loaded beforehand, as OPcache would give them. Out of debug mode, the bundle keeps
 * the answer in `cache.system`: the second subject reads it from there.
 */
#[BeforeMethods('setUp')]
#[Revs(1)]
#[Warmup(0)]
#[Groups('tenancy', 'doctrine')]
final class TenantEncryptedColumnsBench
{
    private ?TenantEncryptedColumns $columns = null;

    private ?TenantEncryptedColumns $kept = null;

    /**
     * @param array{entities: int} $params
     */
    public function setUp(array $params): void
    {
        $directory = $this->entities($params['entities']);
        $metadata = new ArrayAdapter();

        $this->manager($directory, $metadata)->getMetadataFactory()->getAllMetadata();
        $this->columns = new TenantEncryptedColumns(new Registry($this->manager($directory, $metadata)));

        $this->cached($directory, $metadata)->covers('entity.0.note');
        $this->kept = $this->cached($directory, $metadata);
    }

    /**
     * @param array{entities: int} $params
     */
    #[ParamProviders('applications')]
    public function benchFirstQuestion(array $params): void
    {
        $this->ask($this->columns, $params['entities']);
    }

    /**
     * @param array{entities: int} $params
     */
    #[ParamProviders('applications')]
    public function benchFirstQuestionFromTheCache(array $params): void
    {
        $this->ask($this->kept, $params['entities']);
    }

    /**
     * @return Generator<string, array{entities: int}>
     */
    public static function applications(): Generator
    {
        yield '10 entities' => ['entities' => 10];
        yield '100 entities' => ['entities' => 100];
    }

    private function ask(?TenantEncryptedColumns $columns, int $entities): void
    {
        if (!$columns instanceof TenantEncryptedColumns || !$columns->covers('entity.0.note') || !$columns->covers(\sprintf('entity.%d.note', $entities - 1))) {
            throw new LogicException('An encrypted column was not found.');
        }
    }

    /**
     * A cache of its own each time, as each process builds one on the files the others wrote. `cache.system` writes PHP
     * files, whose values stay in the memory of the process that wrote them, this one: a file read and unserialized is
     * the fairer measure.
     */
    private function cached(string $directory, ArrayAdapter $metadata): TenantEncryptedColumns
    {
        return new TenantEncryptedColumns(new Registry($this->manager($directory, $metadata)), new FilesystemAdapter('bench', 0, $directory.'-cache'));
    }

    private function manager(string $directory, ArrayAdapter $metadata): EntityManagerInterface
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([$directory]);
        $configuration->enableNativeLazyObjects(true);
        $configuration->setMetadataCache($metadata);

        return new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $configuration), $configuration);
    }

    /**
     * Writes entities of eight columns, one of them encrypted, and loads their classes.
     */
    private function entities(int $count): string
    {
        $directory = \sprintf('%s/phil-tenancy-bundle-bench/%d', sys_get_temp_dir(), $count);

        if (!is_dir($directory) && !mkdir($directory, 0o700, true) && !is_dir($directory)) {
            throw new LogicException('The directory of the entities cannot be created.');
        }

        for ($i = 0; $i < $count; ++$i) {
            $file = \sprintf('%s/Entity%d.php', $directory, $i);
            $columns = '';

            for ($column = 0; $column < 5; ++$column) {
                $columns .= \sprintf("    #[ORM\\Column]\n    public string \$column%d = '';\n", $column);
            }

            $code = \sprintf(<<<'PHP'
                <?php
                namespace Phil\TenancyBundle\Tests\Benchmark\Generated%1$d;
                use Doctrine\ORM\Mapping as ORM;
                use Phil\TenancyBundle\Domain\Attribute\TenantScoped;
                use Symfony\Component\KeyManagement\Bridge\DoctrineOrm\Attribute\Encrypted;
                #[ORM\Entity]
                #[TenantScoped(field: 'tenantRef')]
                class Entity%2$d
                {
                    #[ORM\Id]
                    #[ORM\Column]
                    public int $id = 0;
                    #[ORM\Column]
                    public string $tenantRef = '';
                    #[ORM\Column]
                    #[Encrypted(key: 'entity.%2$d.note')]
                    public string $note = '';
                %3$s}
                PHP, $count, $i, $columns);

            if (!is_file($file) || file_get_contents($file) !== $code) {
                file_put_contents($file, $code, \LOCK_EX);
            }

            require_once $file;
        }

        return $directory;
    }
}
