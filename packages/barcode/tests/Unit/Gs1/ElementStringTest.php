<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit\Gs1;

use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Exception\InvalidOption;
use Phil\Barcode\Gs1\Element;
use Phil\Barcode\Gs1\ElementString;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ElementString::class)]
final class ElementStringTest extends TestCase
{
    private const string GS = "\x1D";

    public function testAnFnc1EndsEachVariableElementThatAnotherFollows(): void
    {
        $elements = ElementString::of(new Element('01', '09506000134352'), new Element('10', 'ABC123'), new Element('17', '261231'), new Element('21', 'S1'));

        self::assertSame('010950600013435210ABC123'.self::GS.'1726123121S1', $elements->data());
        self::assertSame('(01)09506000134352(10)ABC123(17)261231(21)S1', $elements->humanReadable());
    }

    public function testAnElementOfPredefinedLengthTakesNoSeparatorEvenBeforeAnother(): void
    {
        $elements = ElementString::of(new Element('3103', '001250'), new Element('7003', '2612311200'), new Element('15', '261231'));

        self::assertSame('310300125070032612311200'.self::GS.'15261231', $elements->data());
    }

    public function testTheLegendReadsBack(): void
    {
        $elements = ElementString::fromHumanReadable(' (01) 09506000134352 (17)261231(10)AB(C)12 ');

        self::assertSame('09506000134352', $elements->get('01'));
        self::assertSame('261231', $elements->get('17'));
        self::assertSame('AB(C)12', $elements->get('10'));
        self::assertNull($elements->get('21'));
        self::assertNull($elements->element('21'));
        self::assertSame('17', $elements->element('17')?->code());
        self::assertCount(3, $elements->elements);
    }

    public function testTheDataReadsBackWithItsSymbologyIdentifierAndLeadingFnc1(): void
    {
        $data = ']C1'.self::GS.'010950600013435210ABC123'.self::GS.'1726123121S1';
        $elements = ElementString::fromData($data);

        self::assertSame(['01', '10', '17', '21'], array_map(static fn (Element $e): string => $e->code(), $elements->elements));
        self::assertSame('ABC123', $elements->get('10'));
        self::assertSame('S1', $elements->get('21'));
        self::assertSame('09506000134352', $elements->gtin()?->value);
    }

    public function testASeparatorAfterAFixedElementIsSkipped(): void
    {
        $elements = ElementString::fromData('0109506000134352'.self::GS.'17261231');

        self::assertSame('261231', $elements->get('17'));
        self::assertSame('010950600013435217261231', $elements->data());
    }

    public function testABatchThatSwallowedTheNextElementIsSuspected(): void
    {
        $lost = ElementString::fromData('010950600013435210ABC17261231');

        self::assertSame('ABC17261231', $lost->get('10'));
        self::assertSame(['10'], $lost->suspectedLostSeparators());
        self::assertSame(['10'], ElementString::fromData('10A17261231')->suspectedLostSeparators(), 'a value of one character');
        self::assertSame(['253'], ElementString::fromData('253950600013435217261231')->suspectedLostSeparators(), 'what remains is read from the start of the value');
    }

    public function testEveryVariableValueIsLookedAtNotOnlyTheLast(): void
    {
        $lost = ElementString::fromData('10ABC21S1'.self::GS.'17261231');

        self::assertSame('ABC21S1', $lost->get('10'));
        self::assertSame(['10'], $lost->suspectedLostSeparators());
        self::assertSame(['21', '10'], ElementString::fromData('21S117261231'.self::GS.'10ABC15261231')->suspectedLostSeparators());
    }

    public function testCodesWithTheirSeparatorsRaiseNoSuspicion(): void
    {
        self::assertSame([], ElementString::fromData('010950600013435210ABC'.self::GS.'17261231')->suspectedLostSeparators());
        self::assertSame([], ElementString::fromData('01095060001343521726123110ABC123')->suspectedLostSeparators());
    }

    public function testAnEndThatRepeatsAnIdentifierOfTheCodeIsNoLostElement(): void
    {
        self::assertSame([], ElementString::fromData('1726123110ABC17261231')->suspectedLostSeparators());
    }

    public function testAnEndThatIsNoElementOrLeavesNoValueIsNoLostElement(): void
    {
        self::assertSame([], ElementString::fromData('10ABC99')->suspectedLostSeparators());
        self::assertSame([], ElementString::fromData('10ABC1799')->suspectedLostSeparators(), 'a date of two digits is no (17)');
        self::assertSame([], ElementString::fromData('2531000217261231')->suspectedLostSeparators(), 'a GDTI starts with thirteen digits');
    }

    public function testParseChoosesTheForm(): void
    {
        self::assertSame('ABC', ElementString::parse('  (10)ABC')->get('10'));
        self::assertSame('ABC', ElementString::parse('10ABC')->get('10'));
    }

    public function testTheGtinOfALogisticUnitsContent(): void
    {
        self::assertSame('09506000134352', ElementString::fromData('02095060001343523712')->gtin()?->value);
        self::assertNull(ElementString::fromData('10ABC')->gtin());
    }

    public function testTheLegendAndTheDataAreCheckedTogetherInAnyOrder(): void
    {
        $data = '010950600013435210LOT7'.self::GS.'17261231';

        self::assertTrue(ElementString::legendMatches('(01)09506000134352(10)LOT7(17)261231', $data));
        self::assertTrue(ElementString::legendMatches('(01)09506000134352(17)261231(10)LOT7', $data));
        self::assertFalse(ElementString::legendMatches('(01)09506000134352(17)261231(10)LOT8', $data));
        self::assertFalse(ElementString::legendMatches('(01)09506000134352(17)261231', $data));
        self::assertFalse(ElementString::legendMatches('(01)09506000134352(17)261231(10)LOT7(21)1', $data));
        self::assertFalse(ElementString::legendMatches('no legend', $data));
        self::assertFalse(ElementString::legendMatches('(10)LOT7', '10'));
    }

    public function testSameElementsCompareTheValuesToo(): void
    {
        $a = ElementString::of(new Element('10', '1'), new Element('21', '2'));
        $b = ElementString::of(new Element('21', '2'), new Element('10', '1'));
        $c = ElementString::of(new Element('21', '1'), new Element('10', '2'));

        self::assertTrue($a->sameElementsAs($b));
        self::assertFalse($a->sameElementsAs($c));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badLegends(): iterable
    {
        yield 'no bracket' => ['0109506000134352'];
        yield 'text before the first identifier' => ['x(10)ABC'];
        yield 'an unknown identifier only' => ['(89)ABC'];
        yield 'a value out of format' => ['(17)2612'];
        yield 'an identifier twice' => ['(10)A(10)B'];
    }

    #[DataProvider('badLegends')]
    public function testABadLegendIsRefused(string $legend): void
    {
        $this->expectException(InvalidBarcode::class);
        ElementString::fromHumanReadable($legend);
    }

    public function testAnUnknownBracketedIdentifierStaysInTheValue(): void
    {
        self::assertSame('A(89)B', ElementString::fromHumanReadable('(10)A(89)B')->get('10'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badData(): iterable
    {
        yield 'empty' => [''];
        yield 'a symbology identifier alone' => [']C1'];
        yield 'an unknown identifier' => ['8999'];
        yield 'a GTIN cut short' => ['01095060001343'];
        yield 'a lot too long' => ['10'.str_repeat('A', 21)];
        yield 'an identifier twice' => ['10A'.self::GS.'10B'];
        yield 'an unknown identifier after a known one' => ['010950600013435289X'];
    }

    #[DataProvider('badData')]
    public function testBadDataIsRefused(string $data): void
    {
        $this->expectException(InvalidBarcode::class);
        ElementString::fromData($data);
    }

    public function testTheTextIsBounded(): void
    {
        self::assertSame('ABC', ElementString::fromData(']C1'.str_repeat(self::GS, 504).'10ABC')->get('10'));

        $this->expectException(InvalidBarcode::class);
        $this->expectExceptionMessageIsOrContains('at most 512 bytes');
        ElementString::fromData(str_repeat('1', 513));
    }

    public function testTheLegendIsBounded(): void
    {
        $this->expectExceptionMessageIsOrContains('at most 512 bytes');
        ElementString::fromHumanReadable('(10)A'.str_repeat(' ', 508).'B');
    }

    public function testTheNumberOfElementsIsBounded(): void
    {
        try {
            ElementString::of();
            self::fail('No element was accepted.');
        } catch (InvalidOption $invalidOption) {
            self::assertStringContainsString('from 1 to 32', $invalidOption->getMessage());
        }

        $codes = ['00' => '106141411234567897', '01' => '09506000134352', '10' => 'A', '11' => '260101', '12' => '260101', '13' => '260101', '15' => '260101', '16' => '260101', '17' => '260101', '20' => '01', '21' => 'A', '22' => 'A', '235' => 'A', '240' => 'A', '241' => 'A', '242' => '1', '243' => 'A', '250' => 'A', '251' => 'A', '254' => 'A', '30' => '1', '37' => '1', '400' => 'A', '401' => 'A', '403' => 'A', '420' => 'A', '422' => '124', '424' => '124', '426' => '124', '7240' => 'A', '8002' => 'A', '8004' => 'A'];
        $elements = [];

        foreach ($codes as $code => $value) {
            $elements[] = new Element((string) $code, $value);
        }

        self::assertCount(32, ElementString::of(...$elements)->elements);

        $this->expectException(InvalidOption::class);
        ElementString::of(...[...$elements, new Element('90', 'A')]);
    }

    public function testTheElementsAreAListWhateverTheirNames(): void
    {
        $gtin = new Element('01', '09506000134352');
        $lot = new Element('10', 'A1');

        self::assertSame([$gtin, $lot], ElementString::of(gtin: $gtin, lot: $lot)->elements);
    }

    public function testTheMessagesSayWhatIsWrong(): void
    {
        $messages = [];

        foreach ([
            static fn (): ElementString => ElementString::of(new Element('10', 'A'), new Element('10', 'B')),
            static fn (): ElementString => ElementString::fromData('0109506000134352236X'),
            static fn (): ElementString => ElementString::fromData('10'.str_repeat('A', ElementString::MAX_LENGTH)),
        ] as $build) {
            try {
                $build();
            } catch (InvalidBarcode $invalidBarcode) {
                $messages[] = $invalidBarcode->getMessage();
            }
        }

        self::assertSame([
            'The GS1 elements must be each identifier once; got "(10) twice".',
            'The GS1 data must be elements of known application identifiers; got "236X".',
            'The GS1 text must be at most '.ElementString::MAX_LENGTH.' bytes; got "'.(ElementString::MAX_LENGTH + 2).' bytes".',
        ], $messages);
    }

    public function testTheGtinOfTheTradeItemComesBeforeTheOneOfItsContent(): void
    {
        self::assertSame('09506000134352', ElementString::of(new Element('02', '04006381333931'), new Element('01', '09506000134352'))->gtin()?->value);
    }
}
