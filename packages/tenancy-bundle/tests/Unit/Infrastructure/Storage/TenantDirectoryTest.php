<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Unit\Infrastructure\Storage;

use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Storage\TenantDirectory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TenantDirectory::class)]
final class TenantDirectoryTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function readableReferences(): iterable
    {
        yield 'a slug' => ['acme-shop_2'];
        yield 'one character' => ['a'];
        yield 'at the readable length' => [str_repeat('a', TenantDirectory::READABLE_LENGTH)];
    }

    #[DataProvider('readableReferences')]
    public function testAReadableReferenceNamesTheDirectory(string $reference): void
    {
        self::assertSame('tenant.'.$reference, TenantDirectory::of(TenantId::fromString($reference)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function hashedReferences(): iterable
    {
        yield 'an uppercase letter, which a file system may fold' => ['Acme'];
        yield 'a dot' => ['acme.shop'];
        yield 'a dot segment' => ['..'];
        yield 'a separator' => ['acme/shop'];
        yield 'a backslash' => ['acme\shop'];
        yield 'a space' => ['acme shop'];
        yield 'a letter with an accent' => ['café'];
        yield 'past the readable length' => [str_repeat('a', TenantDirectory::READABLE_LENGTH + 1)];
        yield 'a new line at the end' => ["acme\u{2028}x"];
    }

    #[DataProvider('hashedReferences')]
    public function testAnyOtherReferenceIsHashed(string $reference): void
    {
        self::assertSame('tenant-'.hash('sha256', $reference), TenantDirectory::of(TenantId::fromString($reference)));
    }

    public function testTwoReferencesThatDifferOnlyByCaseGetTwoDirectoriesThatDifferOtherwise(): void
    {
        self::assertNotSame(
            strtolower(TenantDirectory::of(TenantId::fromString('Acme'))),
            strtolower(TenantDirectory::of(TenantId::fromString('acme'))),
        );
    }
}
