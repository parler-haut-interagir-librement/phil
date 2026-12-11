<?php

declare(strict_types=1);

namespace Phil\GalleryBundle\Tests\Unit\Application;

use Phil\GalleryBundle\Application\Exception\AlbumNotFound;
use Phil\GalleryBundle\Application\Exception\PhotoNotFound;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AlbumNotFound::class)]
#[CoversClass(PhotoNotFound::class)]
final class ExceptionsTest extends TestCase
{
    public function testAnIdentifierNotFoundIsQuotedByCharacters(): void
    {
        self::assertSame(\sprintf('No album "%s".', str_repeat('é', 64)), AlbumNotFound::withId(str_repeat('é', 70))->getMessage());
        self::assertSame(\sprintf('No photo "%s".', str_repeat('é', 64)), PhotoNotFound::withId(str_repeat('é', 70))->getMessage());
    }
}
