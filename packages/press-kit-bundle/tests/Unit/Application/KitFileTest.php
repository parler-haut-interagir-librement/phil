<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Tests\Unit\Application;

use Phil\PressKitBundle\Application\KitFile;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(KitFile::class)]
final class KitFileTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function names(): iterable
    {
        yield 'plain' => ['logo_dark-2.png', 'logo_dark-2.png'];
        yield 'spaces and accents' => ['Logo été (2).png', 'Logo-t-2-.png'];
        yield 'leading dot' => ['.htaccess', 'htaccess'];
        yield 'path' => ['../../etc/passwd', 'etc-passwd'];
        yield 'nothing left' => ['ééé', 'file'];
        yield 'long' => [str_repeat('a', 120).'.png', str_repeat('a', 96).'.png'];
        yield 'long with a dot cut' => [str_repeat('a', 10).'.'.str_repeat('b', 99), str_repeat('b', 99)];
    }

    #[DataProvider('names')]
    public function testTheNameInAnArchiveIsSafe(string $filename, string $safe): void
    {
        self::assertSame($safe, new KitFile($filename, 'image/png', '')->safeName());
    }

    public function testOnlyRasterImagesAreShownInline(): void
    {
        foreach (['image/png', 'image/jpeg', 'image/webp', 'image/avif', 'image/gif'] as $type) {
            self::assertTrue(new KitFile('a', $type, '')->isInline(), $type);
        }

        foreach (['image/svg+xml', 'application/pdf', 'text/html'] as $type) {
            self::assertFalse(new KitFile('a', $type, '')->isInline(), $type);
        }
    }
}
