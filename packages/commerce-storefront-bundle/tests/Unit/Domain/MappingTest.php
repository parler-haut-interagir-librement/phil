<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The columns that hold a key: as wide as the rules that bound its values, and fixed when it is a hash.
 */
#[CoversClass(Cart::class)]
#[CoversClass(Checkout::class)]
final class MappingTest extends TestCase
{
    public function testTheColumnsOfACart(): void
    {
        // Built once, so that the constructor, whose parameters carry the mapping of the keys, counts as covered by this test.
        $cart = Cart::open(hash('sha256', 'token'), 'W-1', 'web', new DateTimeImmutable());
        $metadata = $this->metadata($cart::class);

        self::assertSame(64, $metadata->fieldMappings['tokenHash']->length);
        self::assertTrue($metadata->fieldMappings['tokenHash']->options['fixed'] ?? false);
        self::assertSame(64, $metadata->fieldMappings['orderNumber']->length);
        self::assertSame(64, $metadata->fieldMappings['channel']->length);
    }

    public function testTheColumnsOfACheckout(): void
    {
        $checkout = Checkout::start('W-1', new DateTimeImmutable());
        $metadata = $this->metadata($checkout::class);

        self::assertSame(64, $metadata->fieldMappings['orderNumber']->length);
        self::assertSame(64, $metadata->fieldMappings['idempotencyKey']->length);
        self::assertSame(254, $metadata->fieldMappings['email']->length);
        self::assertSame(255, $metadata->fieldMappings['claimedBy']->length);
        self::assertSame(255, $metadata->fieldMappings['claimLink']->length);
        self::assertTrue($metadata->fieldMappings['claimLink']->nullable);
        self::assertTrue($metadata->fieldMappings['claimSentAt']->nullable);
    }

    /**
     * @param class-string $class
     *
     * @return ClassMetadata<object>
     */
    private function metadata(string $class): ClassMetadata
    {
        $metadata = new ClassMetadata($class);
        $metadata->initializeReflection(new RuntimeReflectionService());
        new AttributeDriver([__DIR__.'/../../../src/Domain/Model'])->loadMetadataForClass($class, $metadata);

        return $metadata;
    }
}
