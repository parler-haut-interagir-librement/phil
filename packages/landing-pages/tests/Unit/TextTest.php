<?php

declare(strict_types=1);

namespace Phil\LandingPages\Tests\Unit;

use Phil\LandingPages\Exception\InvalidLandingPage;
use Phil\LandingPages\Text;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Text::class)]
#[CoversClass(InvalidLandingPage::class)]
final class TextTest extends TestCase
{
    public function testATextIsKeptTrimmed(): void
    {
        self::assertSame("Line one\n\tLine two", Text::required("  Line one\n\tLine two\r\n ", 'A text'));
        self::assertSame('Québec', Text::optional(' Québec ', 'A text'));
    }

    public function testABlankOptionalTextIsLeftOut(): void
    {
        self::assertNull(Text::optional(null, 'A text'));
        self::assertNull(Text::optional(" \n ", 'A text'));
        self::assertSame('0', Text::optional('0', 'A text'));
    }

    public function testARequiredTextIsNotBlank(): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('The title is not blank.'));

        Text::required(' ', 'The title');
    }

    public function testATextIsUtf8(): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('The title is UTF-8.'));

        Text::optional("Qu\xE9bec", 'The title');
    }

    #[DataProvider('controlCharacters')]
    public function testATextHoldsNoControlCharacter(string $character): void
    {
        $this->expectExceptionObject(InvalidLandingPage::because('The title holds no control character.'));

        Text::required('a'.$character.'b', 'The title');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function controlCharacters(): iterable
    {
        yield 'null' => ["\x00"];
        yield 'backspace' => ["\x08"];
        yield 'vertical tab' => ["\x0B"];
        yield 'form feed' => ["\x0C"];
        yield 'shift out' => ["\x0E"];
        yield 'unit separator' => ["\x1F"];
        yield 'delete' => ["\x7F"];
    }
}
