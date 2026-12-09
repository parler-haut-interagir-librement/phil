<?php

declare(strict_types=1);

namespace Phil\SmsBundle\Tests\Unit\Domain;

use Phil\SmsBundle\Domain\Encoding;
use Phil\SmsBundle\Domain\Exception\InvalidSms;
use Phil\SmsBundle\Domain\SegmentCount;
use Phil\SmsBundle\Domain\Segments;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Segments::class)]
#[CoversClass(SegmentCount::class)]
#[CoversClass(Encoding::class)]
final class SegmentsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, Encoding, int, int}>
     */
    public static function texts(): iterable
    {
        yield 'empty' => ['', Encoding::Gsm7, 0, 0];
        yield 'one character' => ['a', Encoding::Gsm7, 1, 1];
        yield 'the GSM-7 letters of French' => ['Été à Montréal ? Ça va !', Encoding::Gsm7, 24, 1];
        yield '160 septets' => [str_repeat('a', 160), Encoding::Gsm7, 160, 1];
        yield '161 septets' => [str_repeat('a', 161), Encoding::Gsm7, 161, 2];
        yield '306 septets' => [str_repeat('a', 306), Encoding::Gsm7, 306, 2];
        yield '307 septets' => [str_repeat('a', 307), Encoding::Gsm7, 307, 3];
        yield 'extension characters count two' => [str_repeat('€', 80), Encoding::Gsm7, 160, 1];
        yield 'one extension character too many' => [str_repeat('a', 159).'{', Encoding::Gsm7, 161, 2];
        yield 'an extension character is not split' => [str_repeat('a', 152).'['.str_repeat('a', 152), Encoding::Gsm7, 306, 3];
        yield 'an extension character fits at the end' => [str_repeat('a', 151).'^'.str_repeat('a', 153), Encoding::Gsm7, 306, 2];
        yield '70 UCS-2 units' => [str_repeat('ê', 70), Encoding::Ucs2, 70, 1];
        yield '71 UCS-2 units' => [str_repeat('ê', 71), Encoding::Ucs2, 71, 2];
        yield '134 UCS-2 units' => [str_repeat('ê', 134), Encoding::Ucs2, 134, 2];
        yield '135 UCS-2 units' => [str_repeat('ê', 135), Encoding::Ucs2, 135, 3];
        yield 'a surrogate pair counts two' => [str_repeat('😀', 35), Encoding::Ucs2, 70, 1];
        yield 'a surrogate pair is not split' => [str_repeat('ê', 66).'😀'.str_repeat('ê', 66), Encoding::Ucs2, 134, 3];
        yield 'a surrogate pair fits at the end' => [str_repeat('ê', 65).'😀'.str_repeat('ê', 67), Encoding::Ucs2, 134, 2];
        yield 'extension characters count one in UCS-2' => ['€ê', Encoding::Ucs2, 2, 1];
        yield 'three-byte characters count one' => ['中', Encoding::Ucs2, 1, 1];
        yield 'line breaks and form feeds are GSM-7' => ["a\nb\rc\f", Encoding::Gsm7, 7, 1];
    }

    #[DataProvider('texts')]
    public function testTheCount(string $text, Encoding $encoding, int $units, int $segments): void
    {
        $count = Segments::count($text);

        self::assertSame($encoding, $count->encoding);
        self::assertSame($units, $count->units);
        self::assertSame($segments, $count->segments);
    }

    public function testTheCharactersThatMoveATextToUcs2AreNamedOnceInOrder(): void
    {
        $count = Segments::count('Ça coûte 5 € : ôté, coût ô');

        self::assertSame(['û', 'ô'], $count->ucs2Triggers);
        self::assertFalse($count->isUcs2BecauseOfOneCharacter());
    }

    public function testOneCharacterMovingTheTextToUcs2IsTheWarning(): void
    {
        $count = Segments::count('Rendez-vous à 9 h, salle î');

        self::assertSame(['î'], $count->ucs2Triggers);
        self::assertTrue($count->isUcs2BecauseOfOneCharacter());
        self::assertFalse(Segments::count('abc')->isUcs2BecauseOfOneCharacter());
        self::assertSame([], Segments::count('abc')->ucs2Triggers);
    }

    public function testTheSegmentSizes(): void
    {
        self::assertSame([160, 153], [Encoding::Gsm7->singleSegment(), Encoding::Gsm7->concatenatedSegment()]);
        self::assertSame([70, 67], [Encoding::Ucs2->singleSegment(), Encoding::Ucs2->concatenatedSegment()]);
    }

    public function testATextThatIsNotUtf8IsRefused(): void
    {
        $this->expectException(InvalidSms::class);
        $this->expectExceptionMessageIs('The text is not UTF-8.');

        Segments::count("caf\xE9");
    }

    public function testTheLongestTextIsCounted(): void
    {
        self::assertSame(66, Segments::count(str_repeat('a', Segments::MAX_LENGTH))->segments);
        self::assertSame(150, Segments::count(str_repeat('ê', Segments::MAX_LENGTH))->segments);
    }

    public function testALongerTextIsRefused(): void
    {
        $this->expectException(InvalidSms::class);
        $this->expectExceptionMessageIs('The text is longer than 10000 characters.');

        Segments::count(str_repeat('é', Segments::MAX_LENGTH + 1));
    }
}
