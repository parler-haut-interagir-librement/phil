<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit\Preview;

use Phil\DocumentPreview\Exception\InvalidDocument;
use Phil\DocumentPreview\Exception\PreviewFailed;
use Phil\DocumentPreview\Preview\PreviewKey;
use Phil\DocumentPreview\Preview\ThumbnailOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PreviewKey::class)]
#[CoversClass(InvalidDocument::class)]
#[CoversClass(PreviewFailed::class)]
final class PreviewKeyTest extends TestCase
{
    private const string DIGEST = 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855';

    public function testAKeyIsTheMediaTheDigestOfItsFileAndTheOptions(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'key');
        self::assertIsString($file);
        file_put_contents($file, '');

        $key = PreviewKey::forFile('media-42', $file, new ThumbnailOptions());
        unlink($file);

        self::assertSame('media-42', $key->mediaId);
        self::assertSame(self::DIGEST, $key->digest);
        self::assertSame('3p-72dpi-png', $key->variant);
        self::assertSame(self::DIGEST.'-3p-72dpi-png', $key->name());
    }

    public function testAFileThatCannotBeReadHasNoKey(): void
    {
        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs('The document "/nowhere/slides.pdf" cannot be read.');

        PreviewKey::forFile('media', '/nowhere/slides.pdf', new ThumbnailOptions());
    }

    public function testADirectoryHasNoKey(): void
    {
        $this->expectException(PreviewFailed::class);

        PreviewKey::forFile('media', sys_get_temp_dir(), new ThumbnailOptions());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function mediaIds(): iterable
    {
        yield 'a number' => ['1'];
        yield 'a UUID' => ['0193a6f2-7c1e-7b39-9a4e-3f1c2d5e6a7b'];
        yield 'dots and underscores inside' => ['a.b_c'];
        yield '128 characters' => [str_repeat('a', 128)];
    }

    #[DataProvider('mediaIds')]
    public function testAMediaIdentifierThatNamesADirectorySafelyIsKept(string $mediaId): void
    {
        self::assertSame($mediaId, new PreviewKey($mediaId, self::DIGEST, 'v')->mediaId);
        self::assertSame($mediaId, PreviewKey::checkMediaId($mediaId));
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function invalidKeys(): iterable
    {
        $media = 'A media identifier is made of up to 128 letters, digits, ".", "_" or "-", starting with a letter or a digit; got "%s".';
        yield 'no identifier' => ['', self::DIGEST, 'v', \sprintf($media, '')];
        yield 'a parent directory' => ['..', self::DIGEST, 'v', \sprintf($media, '..')];
        yield 'a hidden name' => ['.media', self::DIGEST, 'v', \sprintf($media, '.media')];
        yield 'a path' => ['a/b', self::DIGEST, 'v', \sprintf($media, 'a/b')];
        yield 'a line feed at the end' => ["a\n", self::DIGEST, 'v', \sprintf($media, "a\n")];
        yield '129 characters' => [str_repeat('a', 129), self::DIGEST, 'v', \sprintf($media, str_repeat('a', 129))];
        yield 'a short digest' => ['a', 'abc', 'v', 'A digest is a SHA-256 in lowercase hexadecimal; got "abc".'];
        yield 'an uppercase digest' => ['a', strtoupper(self::DIGEST), 'v', \sprintf('A digest is a SHA-256 in lowercase hexadecimal; got "%s".', strtoupper(self::DIGEST))];
        yield 'a digest after another character' => ['a', 'x'.self::DIGEST, 'v', \sprintf('A digest is a SHA-256 in lowercase hexadecimal; got "x%s".', self::DIGEST)];
        yield 'a digest and a line feed' => ['a', self::DIGEST."\n", 'v', \sprintf("A digest is a SHA-256 in lowercase hexadecimal; got \"%s\n\".", self::DIGEST)];
        yield 'no variant' => ['a', self::DIGEST, '', 'A variant is made of up to 64 lowercase letters, digits or "-"; got "".'];
        yield 'a variant with a slash' => ['a', self::DIGEST, 'a/b', 'A variant is made of up to 64 lowercase letters, digits or "-"; got "a/b".'];
        yield 'a variant and a line feed' => ['a', self::DIGEST, "v\n", "A variant is made of up to 64 lowercase letters, digits or \"-\"; got \"v\n\"."];
        yield 'a variant of 65 characters' => ['a', self::DIGEST, str_repeat('v', 65), \sprintf('A variant is made of up to 64 lowercase letters, digits or "-"; got "%s".', str_repeat('v', 65))];
    }

    #[DataProvider('invalidKeys')]
    public function testAKeyThatCouldNotNameADirectoryIsRefused(string $mediaId, string $digest, string $variant, string $reason): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIs($reason);

        new PreviewKey($mediaId, $digest, $variant);
    }

    public function testAVariantOf64CharactersIsKept(): void
    {
        self::assertSame(str_repeat('v', 64), new PreviewKey('a', self::DIGEST, str_repeat('v', 64))->variant);
    }
}
