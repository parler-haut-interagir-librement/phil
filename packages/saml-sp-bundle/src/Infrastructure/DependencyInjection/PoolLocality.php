<?php

declare(strict_types=1);

namespace Phil\SamlSpBundle\Infrastructure\DependencyInjection;

use Symfony\Component\Cache\Adapter\ApcuAdapter;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\CouchbaseCollectionAdapter;
use Symfony\Component\Cache\Adapter\DoctrineDbalAdapter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\Cache\Adapter\FilesystemTagAwareAdapter;
use Symfony\Component\Cache\Adapter\MemcachedAdapter;
use Symfony\Component\Cache\Adapter\MongoDbAdapter;
use Symfony\Component\Cache\Adapter\MongoDbTagAwareAdapter;
use Symfony\Component\Cache\Adapter\PdoAdapter;
use Symfony\Component\Cache\Adapter\PdoTagAwareAdapter;
use Symfony\Component\Cache\Adapter\PhpArrayAdapter;
use Symfony\Component\Cache\Adapter\PhpFilesAdapter;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Cache\Adapter\RedisTagAwareAdapter;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Whether a cache pool keeps its items on the server that runs it, or on a store the servers share, read from the
 * service definitions before the container is compiled.
 *
 * A pool is local when it ends on the APCu, array, filesystem or system adapter of the framework, by its parent, or on
 * one of the classes of those adapters, the filesystem one being that of `cache.app` by default. It is shared when it
 * ends on the Redis, Valkey, Memcached, PDO, Doctrine DBAL, MongoDB or Couchbase ones. Aliases and parents are followed.
 * Any other pool is neither: a class of the application, a decorator, a chain of more than 32 services or one that
 * loops may keep its items anywhere. The classes are compared by name, which loads nothing: `symfony/cache` need not be
 * installed.
 */
final readonly class PoolLocality
{
    /** The abstract adapters of the framework whose pools stay on the server. */
    public const array LOCAL_ADAPTERS = ['cache.adapter.apcu', 'cache.adapter.array', 'cache.adapter.filesystem', 'cache.adapter.system'];

    /** The classes of the pools that stay on the server. */
    public const array LOCAL_CLASSES = [
        ApcuAdapter::class,
        ArrayAdapter::class,
        FilesystemAdapter::class,
        FilesystemTagAwareAdapter::class,
        PhpFilesAdapter::class,
        PhpArrayAdapter::class,
    ];

    /** The abstract adapters of the framework whose pools are on a store the servers share. */
    public const array SHARED_ADAPTERS = [
        'cache.adapter.doctrine_dbal',
        'cache.adapter.memcached',
        'cache.adapter.mongodb',
        'cache.adapter.mongodb_tag_aware',
        'cache.adapter.pdo',
        'cache.adapter.pdo_tag_aware',
        'cache.adapter.redis',
        'cache.adapter.redis_tag_aware',
        'cache.adapter.valkey',
        'cache.adapter.valkey_tag_aware',
    ];

    /** The classes of the pools that are on a store the servers share. */
    public const array SHARED_CLASSES = [
        CouchbaseCollectionAdapter::class,
        DoctrineDbalAdapter::class,
        MemcachedAdapter::class,
        MongoDbAdapter::class,
        MongoDbTagAwareAdapter::class,
        PdoAdapter::class,
        PdoTagAwareAdapter::class,
        RedisAdapter::class,
        RedisTagAwareAdapter::class,
    ];

    /** The most services followed from the pool asked about. */
    public const int MAX_DEPTH = 32;

    /**
     * @param string $id the service of the pool, or an alias of it
     */
    public function isLocal(ContainerBuilder $container, string $id): bool
    {
        return $this->endsOn($container, $id, self::LOCAL_ADAPTERS, self::LOCAL_CLASSES);
    }

    /**
     * @param string $id the service of the pool, or an alias of it
     */
    public function isShared(ContainerBuilder $container, string $id): bool
    {
        return $this->endsOn($container, $id, self::SHARED_ADAPTERS, self::SHARED_CLASSES);
    }

    /**
     * @param list<string> $adapters
     * @param list<string> $classes
     */
    private function endsOn(ContainerBuilder $container, string $id, array $adapters, array $classes): bool
    {
        $seen = [];

        for ($depth = 0; $depth < self::MAX_DEPTH; ++$depth) {
            if (!$container->has($id) || isset($seen[$id])) {
                return false;
            }

            $seen[$id] = true;
            $definition = $container->findDefinition($id);

            if ($definition instanceof ChildDefinition) {
                $id = $definition->getParent();

                if (\in_array($id, $adapters, true)) {
                    return true;
                }

                continue;
            }

            $class = $container->getParameterBag()->resolveValue($definition->getClass());

            return \is_string($class) && \in_array(ltrim($class, '\\'), $classes, true);
        }

        return false;
    }
}
