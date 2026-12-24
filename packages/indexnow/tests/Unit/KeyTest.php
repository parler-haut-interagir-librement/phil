<?php

declare(strict_types=1);

namespace Phil\Indexnow\Tests\Unit;

use Phil\Indexnow\Exception\InvalidIndexNow;
use Phil\Indexnow\Key;
use Phil\Url\Url;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Key::class)]
#[CoversClass(InvalidIndexNow::class)]
final class KeyTest extends TestCase
{
    public function testAKeyAtTheRootIsServedAsATextFileNamedAfterIt(): void
    {
        $key = new Key('a1B2-c3D4');

        self::assertSame('a1B2-c3D4', $key->value);
        self::assertNull($key->location);
        self::assertSame('/a1B2-c3D4.txt', $key->filePath());
        self::assertTrue($key->covers(Url::fromString('https://example.org/any/page')));
    }

    public function testTheShortestAndLongestKeysAreTaken(): void
    {
        self::assertSame(8, \strlen(new Key(str_repeat('a', 8))->value));
        self::assertSame(128, \strlen(new Key(str_repeat('Z', 128))->value));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedKeys(): iterable
    {
        yield 'too short' => [str_repeat('a', 7)];
        yield 'too long' => [str_repeat('a', 129)];
        yield 'an underscore' => ['abcd_efgh'];
        yield 'a space' => ['abcd efgh'];
        yield 'a line break at the end' => ["abcdefgh\n"];
        yield 'a letter outside ASCII' => ['abcdéfgh'];
        yield 'empty' => [''];
    }

    #[DataProvider('refusedKeys')]
    public function testAKeyOfOtherCharactersOrLengthIsRefused(string $value): void
    {
        $this->expectException(InvalidIndexNow::class);
        $this->expectExceptionMessageIs('An IndexNow key is 8 to 128 letters, digits or hyphens; "'.mb_substr($value, 0, 40).'" is not.');

        new Key($value);
    }

    public function testTheMessageCutsALongKeyToFortyCharacters(): void
    {
        $this->expectExceptionMessageIsOrContains('"'.str_repeat('é', 40).'" is not.');

        new Key(str_repeat('é', 50));
    }

    public function testAKeyFileElsewhereVouchesForTheAddressesUnderItsFolder(): void
    {
        $key = new Key('abcdefgh', Url::fromString('https://example.org/fr/abcdefgh.txt'));

        self::assertSame('/fr/abcdefgh.txt', $key->filePath());
        self::assertTrue($key->covers(Url::fromString('https://example.org/fr/')));
        self::assertTrue($key->covers(Url::fromString('https://example.org/fr/news/opening')));
        self::assertFalse($key->covers(Url::fromString('https://example.org/en/news/opening')));
        self::assertFalse($key->covers(Url::fromString('https://example.org/french')));
        self::assertFalse($key->covers(Url::fromString('http://example.org/fr/news')));
        self::assertFalse($key->covers(Url::fromString('https://example.org:8443/fr/news')));
    }

    public function testAKeyFileAtTheRootByItsAddressVouchesForTheWholeHost(): void
    {
        $key = new Key('abcdefgh', Url::fromString('https://example.org/abcdefgh.txt'));

        self::assertTrue($key->covers(Url::fromString('https://example.org/en/page')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedLocations(): iterable
    {
        yield 'another name' => ['https://example.org/key.txt'];
        yield 'another extension' => ['https://example.org/abcdefgh.html'];
        yield 'a name ending with the key' => ['https://example.org/xabcdefgh.txt'];
        yield 'a query' => ['https://example.org/abcdefgh.txt?v=1'];
        yield 'a fragment' => ['https://example.org/abcdefgh.txt#top'];
    }

    #[DataProvider('refusedLocations')]
    public function testALocationThatIsNotTheKeyFileIsRefused(string $location): void
    {
        $this->expectException(InvalidIndexNow::class);
        $this->expectExceptionMessageIs('The key file is named after the key, "abcdefgh.txt", without a query or a fragment; "'.$location.'" is not.');

        new Key('abcdefgh', Url::fromString($location));
    }

    public function testAGeneratedKeyIsThirtyTwoHexadecimalDigitsAndNewEachTime(): void
    {
        $key = Key::generate();

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $key->value);
        self::assertNotSame($key->value, Key::generate()->value);
    }
}
