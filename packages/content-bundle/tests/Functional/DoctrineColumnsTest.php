<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Functional;

use Phil\ContentBundle\Domain\Content\DimensionContentId;
use Phil\ContentBundle\Domain\Draft\WorkingCopy;
use Phil\ContentBundle\Domain\Draft\WorkingCopyId;
use Phil\ContentBundle\Domain\Routing\Route;
use Phil\ContentBundle\Domain\Routing\RouteId;
use Phil\ContentBundle\Infrastructure\Doctrine\ColumnTypes;
use Phil\ContentBundle\Infrastructure\Doctrine\Type\LocaleType;
use Phil\ContentBundle\Infrastructure\Doctrine\Type\StageType;
use Phil\ContentBundle\Infrastructure\Doctrine\Type\VersionType;
use Phil\ContentBundle\PhilContentBundle;
use Phil\ContentBundle\Tests\Functional\App\Entity\News;
use Phil\ContentBundle\Tests\Functional\App\Entity\NewsDimension;
use Phil\ContentBundle\Tests\Functional\App\Entity\NewsId;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The columns of the bundle's entities name no type for an identifier, a locale or a version: the typed field mapper
 * gives each one its own, in an application that leaves PhilDddBundle out.
 */
#[CoversClass(PhilContentBundle::class)]
#[CoversClass(ColumnTypes::class)]
final class DoctrineColumnsTest extends FunctionalTestCase
{
    public function testTheColumnsWithoutTypeMapToTheTypeOfTheirClass(): void
    {
        $entityManager = $this->entityManager();
        $route = $entityManager->getClassMetadata(Route::class);
        $draft = $entityManager->getClassMetadata(WorkingCopy::class);
        $row = $entityManager->getClassMetadata(NewsDimension::class);

        self::assertSame(RouteId::class, $route->getTypeOfField('id'));
        self::assertSame(LocaleType::NAME, $route->getTypeOfField('locale'));
        self::assertSame(WorkingCopyId::class, $draft->getTypeOfField('id'));
        self::assertSame(LocaleType::NAME, $draft->getTypeOfField('locale'));
        self::assertSame(DimensionContentId::class, $row->getTypeOfField('id'));
        self::assertSame(LocaleType::NAME, $row->getTypeOfField('locale'));
        self::assertSame(12, $row->getFieldMapping('locale')->length);
        self::assertSame(VersionType::NAME, $row->getTypeOfField('version'));

        // A backed enum is the ORM's to map: the stage keeps the type its column names.
        self::assertSame(StageType::NAME, $row->getTypeOfField('stage'));
    }

    /**
     * The application's own identifier, tagged by the kernel, gets the type of its class too.
     */
    public function testTheIdentifierOfTheApplicationsRootMapsToItsType(): void
    {
        self::assertSame(NewsId::class, $this->entityManager()->getClassMetadata(News::class)->getTypeOfField('id'));
    }
}
