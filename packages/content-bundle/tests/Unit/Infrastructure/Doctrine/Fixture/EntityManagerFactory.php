<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Unit\Infrastructure\Doctrine\Fixture;

use Doctrine\DBAL\Configuration as DbalConfiguration;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\DefaultTypedFieldMapper;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\ORM\Mapping\NamingStrategy;
use Phil\ContentBundle\Domain\Content\DimensionContentId;
use Phil\ContentBundle\Domain\Draft\WorkingCopyId;
use Phil\ContentBundle\Domain\Routing\RouteId;
use Phil\ContentBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\ContentBundle\Infrastructure\Doctrine\ContentRoots;
use Phil\ContentBundle\Infrastructure\Doctrine\DimensionContentMappingListener;
use Phil\ContentBundle\Infrastructure\Doctrine\Mapping\BodyCapabilityMapping;
use Phil\ContentBundle\Infrastructure\Doctrine\Mapping\CapabilityMapping;
use Phil\ContentBundle\Infrastructure\Doctrine\Mapping\ExcerptCapabilityMapping;
use Phil\ContentBundle\Infrastructure\Doctrine\Mapping\LinkCapabilityMapping;
use Phil\ContentBundle\Infrastructure\Doctrine\Mapping\RoutableCapabilityMapping;
use Phil\ContentBundle\Infrastructure\Doctrine\Mapping\SeoCapabilityMapping;
use Phil\ContentBundle\Infrastructure\Doctrine\Mapping\TemplateCapabilityMapping;
use Phil\ContentBundle\Infrastructure\Doctrine\Mapping\WorkflowCapabilityMapping;
use Phil\ContentBundle\Infrastructure\Doctrine\Type\LocaleType;
use Phil\ContentBundle\Infrastructure\Doctrine\Type\StageType;
use Phil\ContentBundle\Infrastructure\Doctrine\Type\VersionType;
use Phil\DddBundle\Infrastructure\Doctrine\IdentifierType;
use Phil\LocaleDimensions\Locale;
use Phil\LocaleDimensions\Version;

/**
 * An entity manager wired the way the bundle wires one under DoctrineBundle: its DBAL types, one per identifier
 * class, the typed field mapper that lets their columns name no type, the attribute mapping of its base classes, of
 * its working copies and of the fixtures, the mapping listener and the listener of the binary keys.
 *
 * Reading metadata opens no connection, so the metadata tests use it with SQLite parameters and never query.
 *
 * @phpstan-import-type Params from DriverManager
 */
final class EntityManagerFactory
{
    /**
     * The identifier classes of the bundle and of the fixtures, each the name of its type.
     */
    private const array IDENTIFIERS = [ArticleId::class, DimensionContentId::class, RouteId::class, WorkingCopyId::class];

    /**
     * @param Params                           $connection
     * @param list<class-string>|null          $roots        the declared roots; all the example roots by default
     * @param iterable<CapabilityMapping>|null $capabilities every one of the bundle's by default
     */
    public static function create(
        array $connection = ['driver' => 'pdo_sqlite', 'memory' => true],
        ?array $roots = null,
        ?iterable $capabilities = null,
        ?NamingStrategy $namingStrategy = null,
    ): EntityManager {
        self::registerTypes();

        $config = new Configuration();
        $config->setMetadataDriverImpl(new AttributeDriver([
            __DIR__,
            \dirname(__DIR__, 5).'/src/Domain/Content',
            \dirname(__DIR__, 5).'/src/Domain/Routing',
            \dirname(__DIR__, 5).'/src/Domain/Draft',
        ]));
        $config->enableNativeLazyObjects(true);
        $config->setTypedFieldMapper(new DefaultTypedFieldMapper([
            ...array_combine(self::IDENTIFIERS, self::IDENTIFIERS),
            Locale::class => LocaleType::NAME,
            Version::class => VersionType::NAME,
        ]));

        if ($namingStrategy instanceof NamingStrategy) {
            $config->setNamingStrategy($namingStrategy);
        }

        $entityManager = new EntityManager(DriverManager::getConnection($connection, $config), $config);
        $entityManager->getEventManager()->addEventListener(
            Events::loadClassMetadata,
            new DimensionContentMappingListener(
                ContentRoots::fromClassNames($roots ?? [Article::class, Page::class, Note::class, Brief::class, Memo::class]),
                $capabilities ?? self::capabilityMappings(),
            ),
        );
        $entityManager->getEventManager()->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());

        return $entityManager;
    }

    /**
     * @return list<CapabilityMapping>
     */
    public static function capabilityMappings(): array
    {
        return [
            new TemplateCapabilityMapping(),
            new WorkflowCapabilityMapping(),
            new SeoCapabilityMapping(),
            new ExcerptCapabilityMapping(),
            new LinkCapabilityMapping(),
            new RoutableCapabilityMapping(),
            new BodyCapabilityMapping(),
        ];
    }

    private static function registerTypes(): void
    {
        // A configuration without a type provider of its own gives the static registry of DBAL.
        $registry = new DbalConfiguration()->getTypeProvider();
        \assert($registry instanceof TypeRegistry);

        $types = [LocaleType::NAME => new LocaleType(), StageType::NAME => new StageType(), VersionType::NAME => new VersionType()];

        foreach (self::IDENTIFIERS as $identifier) {
            $types[$identifier] = new IdentifierType($identifier);
        }

        foreach ($types as $name => $type) {
            if (!$registry->has($name)) {
                $registry->register($name, $type);
            }
        }
    }
}
