<?php

declare(strict_types=1);

namespace Phil\ContactSync\Tests\Unit;

use Phil\Contact\ContactCard;
use Phil\Contact\PhoneLine;
use Phil\Contact\PhoneRole;
use Phil\ContactSync\Exception\ContactSyncException;
use Phil\ContactSync\Exception\UnreadableVCard;
use Phil\ContactSync\VCardReader;
use Phil\ContactSync\VCardReading;
use Phil\Phone\PhoneFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(VCardReader::class)]
#[CoversClass(VCardReading::class)]
#[CoversClass(UnreadableVCard::class)]
final class VCardReaderTest extends TestCase
{
    public function testItMapsWhatTheCardHoldsAndKeepsTheRestAsWritten(): void
    {
        $reading = VCardReader::read(self::card(
            'VERSION:3.0',
            'UID:urn:uuid:4fbe8971-0bc3-424c-9c26-36c3e1eff6b1',
            'FN:Ada',
            '  Lovelace',
            'N;LANGUAGE=en-GB:Lovelace;Ada;Augusta,King;Lady;FRS,PhD',
            'ORG:Analytical Engines',
            'TITLE:Countess\, mathematician',
            'item1.EMAIL;VALUE=text:ada@example.com',
            'TEL;TYPE=CELL,voice:tel:+1-514-555-0123',
            'tel;type=fax:+1 514 555 0124',
            'TEL;TYPE="text":+15145550125',
            'TEL;TYPE=pager:+15145550126',
            'TEL;TYPE=home:+15145550127',
            'BDAY:--0415',
            'X-LINK;LABEL="a:b;c":https://example.com/x:y',
            'NOTE:a\, b\nc',
            'KIND:individual',
        ));

        self::assertSame('Ada Lovelace', $reading->card->name);
        self::assertSame('Analytical Engines', $reading->card->organization);
        self::assertSame('Countess, mathematician', $reading->card->title);
        self::assertSame('ada@example.com', $reading->card->emails[0]->value);
        self::assertSame([PhoneRole::Mobile, PhoneRole::Fax, PhoneRole::Text, PhoneRole::Pager, PhoneRole::Voice], array_map(static fn (PhoneLine $line): PhoneRole => $line->role, $reading->card->phones));
        self::assertSame('+15145550123', $reading->card->phones[0]->number->format(PhoneFormat::E164));
        $name = $reading->card->structuredName;
        self::assertNotNull($name);
        self::assertSame('Ada', $name->given);
        self::assertSame('Lovelace', $name->family);
        self::assertSame(['Augusta', 'King'], $name->additional);
        self::assertSame('Lady', $name->honorific);
        self::assertSame('FRS, PhD', $name->credential);
        self::assertSame('en-GB', $name->culture);
        self::assertSame([
            'UID:urn:uuid:4fbe8971-0bc3-424c-9c26-36c3e1eff6b1',
            'BDAY:--0415',
            'X-LINK;LABEL="a:b;c":https://example.com/x:y',
            'NOTE:a\, b\nc',
        ], $reading->kept);
        self::assertSame([], $reading->notices);
    }

    public function testItReadsLineEndingsOfEveryKindAndSkipsBlankLines(): void
    {
        $reading = VCardReader::read("begin:vcard\nFN:Ada\r\n\r\n  \rUID:1\nend:vcard");

        self::assertSame('Ada', $reading->card->name);
        self::assertSame(['UID:1'], $reading->kept);
    }

    public function testItUnfoldsALineContinuedByATab(): void
    {
        self::assertSame('Ada Lovelace', VCardReader::read("BEGIN:VCARD\r\nFN:Ada \r\n\tLovelace\r\nEND:VCARD\r\n")->card->name);
    }

    public function testItKeepsAMappedLineTheCardRefusesWithANotice(): void
    {
        $reading = VCardReader::read(self::card(
            'FN:Ada',
            'FN:Ada King',
            'EMAIL:not-an-address',
            'TEL:5551234',
            'ORG:Engines;R&D',
            'TITLE:',
            'N:;;;;',
            'N:Lovelace;Ada;;;;;;',
        ));

        self::assertSame('Ada', $reading->card->name);
        self::assertNull($reading->card->organization);
        self::assertNull($reading->card->title);
        self::assertNull($reading->card->structuredName);
        self::assertSame([], $reading->card->emails);
        self::assertSame([], $reading->card->phones);
        self::assertSame(['FN:Ada King', 'EMAIL:not-an-address', 'TEL:5551234', 'ORG:Engines;R&D', 'TITLE:', 'N:;;;;', 'N:Lovelace;Ada;;;;;;'], $reading->kept);
        self::assertSame([
            'FN: a value the card does not hold is kept as written.',
            'EMAIL: a value the card does not hold is kept as written.',
            'TEL: a value the card does not hold is kept as written.',
            'ORG: a value the card does not hold is kept as written.',
            'TITLE: a value the card does not hold is kept as written.',
            'N: a value the card does not hold is kept as written.',
            'N: a value the card does not hold is kept as written.',
        ], $reading->notices);
    }

    public function testASecondStructuredNameIsKept(): void
    {
        $reading = VCardReader::read(self::card('N:Lovelace;Ada', 'N:King;Augusta'));

        self::assertSame('Lovelace', $reading->card->structuredName?->family);
        self::assertSame(['N:King;Augusta'], $reading->kept);
    }

    public function testAnOrganisationWithAnEscapedSemicolonIsOneName(): void
    {
        $reading = VCardReader::read(self::card('ORG:R\;D\\\\', 'TITLE:a\\\;b'));

        self::assertSame('R;D\\', $reading->card->organization);
        self::assertSame('a\;b', $reading->card->title);
    }

    public function testAnOrganisationAfterAnEscapedBackslashHasUnits(): void
    {
        self::assertNull(VCardReader::read(self::card('ORG:R\\\;D'))->card->organization);
    }

    public function testItNamesTheParametersOfAMappedLineItDoesNotKeep(): void
    {
        $reading = VCardReader::read(self::card('EMAIL;TYPE=work;PREF=1:ada@example.com', 'N;SORT-AS="Lovelace":Lovelace;Ada', 'TEL;TYPE=cell;PREF=1:+15145550123', 'FN;LANGUAGE=en:Ada'));

        self::assertSame([
            'EMAIL: the parameters of the line are not kept.',
            'N: the parameters of the line are not kept.',
            'TEL: the parameters of the line are not kept.',
            'FN: the parameters of the line are not kept.',
        ], $reading->notices);
    }

    public function testTheFirstTypeThatNamesARoleGivesIt(): void
    {
        $phones = VCardReader::read(self::card('TEL;TYPE=cell;TYPE=home:+15145550123', 'TEL;TYPE=home;TYPE=fax:+15145550124', 'TEL;type="PAGER,cell":+15145550125'))->card->phones;

        self::assertSame([PhoneRole::Mobile, PhoneRole::Fax, PhoneRole::Pager], array_map(static fn (PhoneLine $line): PhoneRole => $line->role, $phones));
    }

    public function testAStructuredValueIsUnescapedAndItsEmptyValuesDropped(): void
    {
        $name = VCardReader::read(self::card('N:O\\,Brien,;Ada;;;FRS, ,PhD,'))->card->structuredName;

        self::assertNotNull($name);
        self::assertSame('O,Brien', $name->family);
        self::assertSame('FRS, PhD', $name->credential);
    }

    public function testAnEmptyCardIsRead(): void
    {
        self::assertTrue(VCardReader::read("BEGIN:VCARD\r\nEND:VCARD")->card->isEmpty());
        self::assertSame('Ada', VCardReader::read("BEGIN:VCARD \r\nFN:Ada\r\nEND:VCARD \r\n")->card->name);
    }

    public function testATitleOfSpacesIsKept(): void
    {
        self::assertSame(['TITLE:   '], VCardReader::read(self::card('TITLE:   '))->kept);
    }

    public function testAKeptLineIsFoldedWithinItsCharacters(): void
    {
        foreach (['NOTE:a'.str_repeat('é', 80), 'NOTE:'.str_repeat('é', 35).'a'.str_repeat('é', 50)] as $line) {
            $vcard = VCardReader::read(self::card('FN:Ada', $line))->toVCard();
            $physical = explode("\r\n", substr($vcard, (int) strpos($vcard, 'NOTE:'), -\strlen("\r\nEND:VCARD\r\n")));

            self::assertGreaterThan(1, \count($physical));

            foreach ($physical as $part) {
                self::assertLessThanOrEqual(75, \strlen($part));
                self::assertTrue(mb_check_encoding($part, 'UTF-8'));
            }

            self::assertSame($line, implode('', array_map(static fn (string $part): string => ltrim($part, ' '), $physical)));
        }
    }

    public function testAnEmptyQuotedParameterIsRead(): void
    {
        $reading = VCardReader::read(self::card('TEL;TYPE="",cell,"":+15145550123', 'X-A;B="":c'));

        self::assertSame(PhoneRole::Mobile, $reading->card->phones[0]->role);
        self::assertSame(['X-A;B="":c'], $reading->kept);
    }

    public function testAStructuredNameKeepsItsCultureOnlyFromLanguage(): void
    {
        self::assertNull(VCardReader::read(self::card('N:Lovelace;Ada'))->card->structuredName?->culture);
        self::assertSame(['Augusta'], VCardReader::read(self::card('N:Lovelace;Ada;, Augusta ,'))->card->structuredName?->additional);
    }

    public function testATextValueUnescapesANewline(): void
    {
        self::assertSame("Head\nof \\ R&D", VCardReader::read(self::card('TITLE:Head\Nof \\\\ R&D'))->card->title);
    }

    public function testItRefusesACardTheContactRefusesWhole(): void
    {
        $this->expectException(UnreadableVCard::class);
        $this->expectExceptionMessageMatches('/^The vCard cannot be read: .+/');

        VCardReader::read(self::card('FN:'.str_repeat('a', 2000)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unreadable(): iterable
    {
        yield 'too large' => [self::card('NOTE:'.str_repeat('a', VCardReader::MAX_BYTES)), 'it is larger than 1 MiB.'];
        yield 'not UTF-8' => [self::card("FN:\xC3"), 'it is not UTF-8.'];
        yield 'too many lines' => [self::card(...array_fill(0, VCardReader::MAX_LINES - 1, 'X-A:b')), 'it has more than 5000 lines.'];
        yield 'empty' => ['', 'it is not one vCard, from BEGIN:VCARD to END:VCARD.'];
        yield 'one line' => ['BEGIN:VCARD', 'it is not one vCard, from BEGIN:VCARD to END:VCARD.'];
        yield 'no begin' => ["FN:Ada\r\nEND:VCARD\r\n", 'it is not one vCard, from BEGIN:VCARD to END:VCARD.'];
        yield 'no end' => ["BEGIN:VCARD\r\nFN:Ada\r\n", 'it is not one vCard, from BEGIN:VCARD to END:VCARD.'];
        yield 'nested' => [self::card('BEGIN:VCARD', 'FN:Ada', 'END:VCARD'), 'it holds more than one vCard.'];
        yield 'two cards' => [self::card('FN:Ada', 'END:VCARD', 'BEGIN:VCARD', 'FN:Bob'), 'it holds more than one vCard.'];
        yield 'no value' => [self::card('FN Ada'), 'a line has no value.'];
        yield 'a colon only in quotes' => [self::card('X-A;B="c:d"'), 'a line has no value.'];
        yield 'a bad name' => [self::card('F N:Ada'), 'a line has no value.'];
    }

    #[DataProvider('unreadable')]
    public function testItRefusesWhatIsNotOneReadableCard(string $vcard, string $why): void
    {
        $this->expectException(ContactSyncException::class);
        $this->expectExceptionMessageIs('The vCard cannot be read: '.$why);

        VCardReader::read($vcard);
    }

    public function testACardOfOneMebibyteIsRead(): void
    {
        $head = "BEGIN:VCARD\r\nNOTE:";
        $tail = "\r\nEND:VCARD\r\n";

        self::assertCount(1, VCardReader::read($head.str_repeat('a', VCardReader::MAX_BYTES - \strlen($head.$tail)).$tail)->kept);
        self::assertCount(VCardReader::MAX_LINES - 2, VCardReader::read(self::card(...array_fill(0, VCardReader::MAX_LINES - 2, 'X-A:b')))->kept);
    }

    public function testItWritesTheCardBackWithTheKeptLinesFolded(): void
    {
        $reading = VCardReader::read(self::card('FN:Ada', 'UID:1', 'NOTE:'.str_repeat('é', 50)));
        $vcard = $reading->toVCard();

        self::assertStringStartsWith("BEGIN:VCARD\r\nVERSION:4.0\r\n", $vcard);
        self::assertStringEndsWith("UID:1\r\nNOTE:".str_repeat('é', 35)."\r\n ".str_repeat('é', 15)."\r\nEND:VCARD\r\n", $vcard);
        self::assertSame($reading->kept, VCardReader::read($vcard)->kept);
        self::assertStringContainsString("FN:Ada King\r\n", $reading->toVCard(ContactCard::of('Ada King')));
    }

    public function testALongKeptLineIsFoldedEverySeventyFourOctets(): void
    {
        $vcard = VCardReader::read(self::card('FN:Ada', 'NOTE:'.str_repeat('a', 200)))->toVCard();

        self::assertStringContainsString('NOTE:'.str_repeat('a', 70)."\r\n ".str_repeat('a', 74)."\r\n ".str_repeat('a', 56)."\r\nEND:VCARD\r\n", $vcard);
    }

    private static function card(string ...$lines): string
    {
        return "BEGIN:VCARD\r\n".implode("\r\n", $lines)."\r\nEND:VCARD\r\n";
    }
}
