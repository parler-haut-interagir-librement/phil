<?php

declare(strict_types=1);

namespace Phil\QrMenu\Tests\Unit;

use Phil\QrMenu\Exception\InvalidMenu;
use Phil\QrMenu\Spot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(Spot::class)]
final class SpotTest extends TestCase
{
    private const string TOKEN = '0123456789abcdef';

    public function testASpotKeepsItsTokenAndLabel(): void
    {
        $spot = new Spot(self::TOKEN, ' Table  4 ');

        self::assertSame(self::TOKEN, $spot->token);
        self::assertSame('Table 4', $spot->label);
    }

    public function testANewSpotDrawsSixteenCharactersOfTheAlphabet(): void
    {
        $spot = Spot::create('Table 4');

        self::assertTrue(Spot::isToken($spot->token));
        self::assertSame('Table 4', $spot->label);
        self::assertNotSame($spot->token, Spot::create('Table 4')->token);
    }

    public function testASeededRandomizerDrawsTheSameToken(): void
    {
        self::assertSame(
            Spot::create('A', new Randomizer(new Mt19937(7)))->token,
            Spot::create('B', new Randomizer(new Mt19937(7)))->token,
        );
        self::assertSame(
            new Randomizer(new Mt19937(7))->getBytesFromString(Spot::ALPHABET, 16),
            Spot::create('A', new Randomizer(new Mt19937(7)))->token,
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notTokens(): iterable
    {
        yield 'empty' => [''];
        yield 'fifteen characters' => ['0123456789abcde'];
        yield 'seventeen characters' => ['0123456789abcdefg'];
        yield 'upper case' => ['0123456789ABCDEF'];
        yield 'an i' => ['0123456789abcdei'];
        yield 'an l' => ['0123456789abcdel'];
        yield 'an o' => ['0123456789abcdeo'];
        yield 'a u' => ['0123456789abcdeu'];
        yield 'a dash' => ['0123456789abcde-'];
        yield 'a trailing line break' => ["0123456789abcdef\n"];
    }

    #[DataProvider('notTokens')]
    public function testNotATokenIsRefused(string $token): void
    {
        self::assertFalse(Spot::isToken($token));

        $this->expectExceptionObject(InvalidMenu::because(\sprintf('the token "%s" is not 16 characters of Crockford\'s base 32 in lower case', $token)));

        new Spot($token, 'Table 4');
    }

    public function testEveryLetterOfTheAlphabetIsAToken(): void
    {
        self::assertTrue(Spot::isToken('ghjkmnpqrstvwxyz'));
        self::assertSame(32, \strlen(Spot::ALPHABET));
        self::assertCount(32, array_unique(str_split(Spot::ALPHABET)));
    }

    public function testItsLabelIsChecked(): void
    {
        self::assertSame(100, mb_strlen(new Spot(self::TOKEN, str_repeat('é', 100))->label));

        $this->expectExceptionObject(InvalidMenu::because('the label of a spot is longer than 100 characters'));

        new Spot(self::TOKEN, str_repeat('é', 101));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function urls(): iterable
    {
        yield 'host' => ['https://menu.example.com', 'https://menu.example.com/'.self::TOKEN];
        yield 'trailing slash' => ['https://menu.example.com/', 'https://menu.example.com/'.self::TOKEN];
        yield 'path' => ['https://example.com/m', 'https://example.com/m/'.self::TOKEN];
        yield 'path and slash' => ['https://example.com/m/', 'https://example.com/m/'.self::TOKEN];
        yield 'http and port' => ['http://localhost:8000/menu', 'http://localhost:8000/menu/'.self::TOKEN];
        yield 'printable path' => ['https://example.com/a!"$%&\'()*+,-.:;<=>@[\]^_`{|}~', 'https://example.com/a!"$%&\'()*+,-.:;<=>@[\]^_`{|}~/'.self::TOKEN];
    }

    #[DataProvider('urls')]
    public function testTheUrlEndsWithTheToken(string $base, string $url): void
    {
        self::assertSame($url, new Spot(self::TOKEN, 'Table 4')->url($base));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badBases(): iterable
    {
        yield 'relative' => ['/menu'];
        yield 'no host' => ['https:///menu'];
        yield 'other scheme' => ['ftp://example.com'];
        yield 'upper-case scheme' => ['HTTPS://example.com'];
        yield 'query' => ['https://example.com/m?table=4'];
        yield 'fragment' => ['https://example.com/m#4'];
        yield 'user' => ['https://me@example.com'];
        yield 'port too long' => ['https://example.com:123456'];
        yield 'host beyond ASCII' => ['https://café.example'];
        yield 'path beyond ASCII' => ['https://example.com/café'];
        yield 'space in path' => ['https://example.com/a b'];
        yield 'leading space' => [' https://example.com'];
        yield 'trailing line break' => ["https://example.com\n"];
    }

    #[DataProvider('badBases')]
    public function testABadBaseIsRefused(string $base): void
    {
        $this->expectExceptionObject(InvalidMenu::because(\sprintf('the base address "%s" is not an absolute https or http address with an ASCII host and path, without query nor fragment', $base)));

        new Spot(self::TOKEN, 'Table 4')->url($base);
    }
}
