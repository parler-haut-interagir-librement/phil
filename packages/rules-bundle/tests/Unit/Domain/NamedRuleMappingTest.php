<?php

declare(strict_types=1);

namespace Phil\RulesBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use Phil\RulesBundle\Domain\Model\NamedRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NamedRule::class)]
final class NamedRuleMappingTest extends TestCase
{
    public function testTheColumnsOfTheTable(): void
    {
        $metadata = new ClassMetadata(NamedRule::class);
        $metadata->initializeReflection(new RuntimeReflectionService());
        new AttributeDriver([\dirname(__DIR__, 3).'/src/Domain/Model'])->loadMetadataForClass(NamedRule::class, $metadata);

        self::assertSame('phil_rules_named_rule', $metadata->getTableName());
        self::assertSame(['name'], $metadata->getIdentifier());
        self::assertSame(128, $metadata->getFieldMapping('name')->length);
        self::assertSame(64, $metadata->getFieldMapping('scope')->length);
        self::assertTrue($metadata->getFieldMapping('label')->nullable);
        self::assertSame(255, $metadata->getFieldMapping('label')->length);
        self::assertSame(64, $metadata->getFieldMapping('fingerprint')->length);
        self::assertTrue($metadata->getFieldMapping('fingerprint')->options['fixed'] ?? false);
        self::assertTrue($metadata->isVersioned);
        self::assertSame('intro', NamedRule::define('intro', 'course.access', null, '{}', str_repeat('a', 64), new DateTimeImmutable())->name);
    }
}
