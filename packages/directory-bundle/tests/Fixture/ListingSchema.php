<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Tests\Fixture;

use Doctrine\DBAL\Configuration as DbalConfiguration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\TypeRegistry;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Events;
use Doctrine\ORM\Mapping\DefaultTypedFieldMapper;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\ContentBundle\Domain\Content\DimensionContentId;
use Phil\ContentBundle\Infrastructure\Doctrine\ContentRoots;
use Phil\ContentBundle\Infrastructure\Doctrine\DimensionContentMappingListener;
use Phil\ContentBundle\Infrastructure\Doctrine\Type\LocaleType;
use Phil\ContentBundle\Infrastructure\Doctrine\Type\StageType;
use Phil\ContentBundle\Infrastructure\Doctrine\Type\VersionType;
use Phil\DddBundle\Infrastructure\Doctrine\IdentifierType;
use Phil\DirectoryBundle\Domain\Model\Listing;
use Phil\DirectoryBundle\Domain\Model\ListingClaim;
use Phil\DirectoryBundle\Domain\Model\ListingDimension;
use Phil\DirectoryBundle\Domain\ValueObject\ClaimId;
use Phil\DirectoryBundle\Domain\ValueObject\ListingId;
use Phil\DirectoryBundle\Infrastructure\Doctrine\BinaryKeysListener;
use Phil\DirectoryBundle\Infrastructure\Doctrine\EditedByCapabilityMapping;
use Phil\DirectoryBundle\Infrastructure\Doctrine\GenreDataCapabilityMapping;
use Phil\LocaleDimensions\Locale;
use Phil\LocaleDimensions\Version;

/**
 * The schema of the listing table and of the table of its rows, as the ORM generates it in an application: the mapping
 * listener of content-bundle first, with the two capabilities whose columns these tests read — who wrote a
 * version and what its genre adds —, then, when listening, the bundle's `BinaryKeysListener`.
 */
final class ListingSchema
{
    public const string CLAIM_TABLE = 'phil_directory_claim';

    public const string LISTING_TABLE = 'phil_directory_listing';

    public const string ROW_TABLE = 'phil_directory_listing_dimension';

    public static function of(Connection $connection, bool $listening): Schema
    {
        $entityManager = self::manager($connection, $listening);

        return new SchemaTool($entityManager)->getSchemaFromMetadata(array_map($entityManager->getClassMetadata(...), [Listing::class, ListingDimension::class, ListingClaim::class]));
    }

    /**
     * The entity manager of those tables on a connection, with no table created.
     */
    public static function manager(Connection $connection, bool $listening): EntityManager
    {
        $types = [
            ListingId::class => new IdentifierType(ListingId::class),
            ClaimId::class => new IdentifierType(ClaimId::class),
            DimensionContentId::class => new IdentifierType(DimensionContentId::class),
            LocaleType::NAME => new LocaleType(),
            StageType::NAME => new StageType(),
            VersionType::NAME => new VersionType(),
        ];

        // A configuration without a type provider of its own gives the static registry of DBAL.
        $registry = new DbalConfiguration()->getTypeProvider();
        \assert($registry instanceof TypeRegistry);

        foreach ($types as $name => $type) {
            if (!$registry->has($name)) {
                $registry->register($name, $type);
            }
        }

        $config = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $config->enableNativeLazyObjects(true);
        // The typed field mapper the bundles chain under DoctrineBundle: the columns of the identifiers, the locale and
        // the version name no type.
        $config->setTypedFieldMapper(new DefaultTypedFieldMapper([
            ListingId::class => ListingId::class,
            ClaimId::class => ClaimId::class,
            DimensionContentId::class => DimensionContentId::class,
            Locale::class => LocaleType::NAME,
            Version::class => VersionType::NAME,
        ]));

        $entityManager = new EntityManager($connection, $config);
        $events = $entityManager->getEventManager();
        $events->addEventListener(Events::loadClassMetadata, new DimensionContentMappingListener(ContentRoots::fromClassNames([Listing::class]), [new EditedByCapabilityMapping(), new GenreDataCapabilityMapping()]));

        if ($listening) {
            $events->addEventListener(Events::loadClassMetadata, new BinaryKeysListener());
        }

        return $entityManager;
    }
}
