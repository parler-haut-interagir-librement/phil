<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Tests\Unit\Domain;

use Phil\AbandonedCartBundle\Domain\CustomerLanguage;
use Phil\AbandonedCartBundle\Domain\Exception\InvalidAbandonedCart;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CustomerLanguage::class)]
final class CustomerLanguageTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function languages(): iterable
    {
        yield 'a language' => ['fr', 'fr'];
        yield 'a language of three letters' => ['fil', 'fil'];
        yield 'a region' => ['fr_CA', 'fr_CA'];
        yield 'a hyphen' => ['fr-CA', 'fr_CA'];
        yield 'any case' => ['FR_ca', 'fr_CA'];
        yield 'a script and a region' => ['zh-HANT-tw', 'zh_Hant_TW'];
        yield 'a script alone' => ['sr_latn', 'sr_Latn'];
        yield 'a numeric region' => ['es_419', 'es_419'];
    }

    #[DataProvider('languages')]
    public function testALanguageIsReadAsTheTranslatorReadsIt(string $given, string $read): void
    {
        $language = CustomerLanguage::fromString($given);

        self::assertSame($read, $language->value);
        self::assertSame($read, (string) $language);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'nothing' => [''];
        yield 'one letter' => ['f'];
        yield 'four letters' => ['fran'];
        yield 'a name' => ['français'];
        yield 'a variant' => ['en_US_POSIX'];
        yield 'a region of three letters' => ['en_USA'];
        yield 'a trailing separator' => ['fr_'];
        yield 'a line break' => ["fr\n"];
        yield 'a path' => ['../fr'];
        yield 'a space' => ['fr CA'];
    }

    #[DataProvider('refused')]
    public function testAnythingElseIsRefused(string $given): void
    {
        $this->expectException(InvalidAbandonedCart::class);
        $this->expectExceptionMessageIs('Not a language, such as "fr" or "fr_CA".');

        CustomerLanguage::fromString($given);
    }
}
