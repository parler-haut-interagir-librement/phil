<?php

declare(strict_types=1);

namespace Phil\CommerceSubscriptionBundle\Tests\Unit\Infrastructure\Doctrine;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\ORMSetup;
use Phil\CommerceSubscriptionBundle\Domain\Model\Gift;
use Phil\CommerceSubscriptionBundle\Domain\Model\Offer;
use Phil\CommerceSubscriptionBundle\Infrastructure\Doctrine\OfferJsonDefaultListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(OfferJsonDefaultListener::class)]
final class OfferJsonDefaultListenerTest extends TestCase
{
    /**
     * @param class-string         $class
     * @param array<string, mixed> $expected
     */
    #[DataProvider('platforms')]
    public function testOnlyMySqlLosesTheDefaultOfTheOffers(string $version, string $class, array $expected): void
    {
        $config = ORMSetup::createAttributeMetadataConfig([], true);
        $config->enableNativeLazyObjects(true);

        $metadata = new ClassMetadata($class);
        $metadata->mapField(['fieldName' => 'dunning', 'type' => 'json', 'options' => ['comment' => 'kept', 'default' => '[]']]);
        new OfferJsonDefaultListener()->loadClassMetadata(new LoadClassMetadataEventArgs($metadata, new EntityManager(DriverManager::getConnection(['driver' => 'pdo_mysql', 'serverVersion' => $version]), $config)));

        self::assertSame($expected, $metadata->getFieldMapping('dunning')->options);
    }

    /**
     * @return iterable<string, array{string, class-string, array<string, mixed>}>
     */
    public static function platforms(): iterable
    {
        yield 'MySQL' => ['8.4.0', Offer::class, ['comment' => 'kept']];
        yield 'MariaDB' => ['11.8.2-MariaDB', Offer::class, ['comment' => 'kept', 'default' => '[]']];
        yield 'another entity' => ['8.4.0', Gift::class, ['comment' => 'kept', 'default' => '[]']];
    }
}
