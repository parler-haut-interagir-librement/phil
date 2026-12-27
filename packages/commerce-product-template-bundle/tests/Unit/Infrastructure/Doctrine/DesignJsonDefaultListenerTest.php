<?php

declare(strict_types=1);

namespace Phil\CommerceProductTemplateBundle\Tests\Unit\Infrastructure\Doctrine;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\ORMSetup;
use Phil\CommerceProductTemplateBundle\Domain\Model\ProductDesign;
use Phil\CommerceProductTemplateBundle\Domain\Model\ProductTemplate;
use Phil\CommerceProductTemplateBundle\Infrastructure\Doctrine\DesignJsonDefaultListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DesignJsonDefaultListener::class)]
final class DesignJsonDefaultListenerTest extends TestCase
{
    /**
     * @param class-string         $class
     * @param array<string, mixed> $expected
     */
    #[DataProvider('platforms')]
    public function testOnlyMySqlLosesTheDefaultOfTheDesigns(string $version, string $class, array $expected): void
    {
        $config = ORMSetup::createAttributeMetadataConfig([], true);
        $config->enableNativeLazyObjects(true);

        $metadata = new ClassMetadata($class);
        $metadata->mapField(['fieldName' => 'printLayout', 'type' => 'json', 'options' => ['comment' => 'kept', 'default' => '[]']]);
        new DesignJsonDefaultListener()->loadClassMetadata(new LoadClassMetadataEventArgs($metadata, new EntityManager(DriverManager::getConnection(['driver' => 'pdo_mysql', 'serverVersion' => $version]), $config)));

        self::assertSame($expected, $metadata->getFieldMapping('printLayout')->options);
    }

    /**
     * @return iterable<string, array{string, class-string, array<string, mixed>}>
     */
    public static function platforms(): iterable
    {
        yield 'MySQL' => ['8.4.0', ProductDesign::class, ['comment' => 'kept']];
        yield 'MariaDB' => ['11.8.2-MariaDB', ProductDesign::class, ['comment' => 'kept', 'default' => '[]']];
        yield 'another entity' => ['8.4.0', ProductTemplate::class, ['comment' => 'kept', 'default' => '[]']];
    }
}
