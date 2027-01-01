<?php

declare(strict_types=1);

namespace Phil\ContactSync\Tests\Unit;

use Phil\Contact\ContactCard;
use Phil\Contact\Email;
use Phil\Contact\PersonName;
use Phil\Contact\PhoneLine;
use Phil\Contact\PhoneRole;
use Phil\Contact\VCard;
use Phil\ContactSync\Exception\ContactSyncException;
use Phil\ContactSync\Exception\UnreadableVCard;
use Phil\ContactSync\VCardReader;
use Phil\ContactSync\VCardReading;
use Phil\Phone\Exception\InvalidPhoneNumber;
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

    /**
     * @return iterable<string, array{PersonName}>
     */
    public static function namesOfSevenComponents(): iterable
    {
        yield 'a second family name, a generation and a credential' => [PersonName::of('Gabriel', 'García', additional: ['José'], secondFamily: 'Márquez', generation: 'Jr.', credential: 'PhD', culture: 'es')];
        yield 'a second family name only' => [PersonName::of('Gabriel', 'García', secondFamily: 'Márquez', credential: 'PhD')];
        yield 'a generation only' => [PersonName::of('Martin', 'King', generation: 'Jr.')];
        yield 'the same family name twice' => [PersonName::of('Ana', 'García', secondFamily: 'García')];
        yield 'a second family name of two words' => [PersonName::of('Ana', 'García', secondFamily: 'de la Cruz')];
    }

    #[DataProvider('namesOfSevenComponents')]
    public function testANameVCardWritesInSevenComponentsIsReadWhole(PersonName $name): void
    {
        $reading = VCardReader::read(VCard::of(ContactCard::of(structuredName: $name)));

        self::assertNotNull($reading->card->structuredName);
        self::assertEquals($name, $reading->card->structuredName);
        self::assertSame([], $reading->kept);
    }

    /**
     * @return iterable<string, array{string, ?string, ?string, ?string, ?string}>
     */
    public static function namesOfOtherSoftware(): iterable
    {
        yield 'six components' => ['N:García,Márquez;Gabriel;;;;Márquez', 'García', 'Márquez', null, null];
        yield 'one value for both family names' => ['N:García Márquez;Gabriel;;;;Márquez', 'García', 'Márquez', null, null];
        yield 'one value for three family names' => ['N:García López Ruiz;Ana;;;;López,Ruiz', 'García', 'López Ruiz', null, null];
        yield 'a second family name not repeated' => ['N:García;Gabriel;;;;Márquez', 'García', 'Márquez', null, null];
        yield 'a second family name that ends the first' => ['N:Delgado;Ana;;;;gado', 'Delgado', 'gado', null, null];
        yield 'the last of two equal values' => ['N:García,Márquez,García;Ana;;;;García', 'García Márquez', 'García', null, null];
        yield 'the same name in both' => ['N:Márquez;Gabriel;;;;Márquez', 'Márquez', null, null, null];
        yield 'a second family name alone' => ['N:;Gabriel;;;;Márquez', 'Márquez', null, null, null];
        yield 'a generation not repeated' => ['N:King;Martin;;;PhD;;Jr.', 'King', null, 'Jr.', 'PhD'];
        yield 'two values in each' => ['N:García,López,Ruiz;Ana;;;Jr.,II,PhD,FRS;López,Ruiz;Jr.,II', 'García', 'López Ruiz', 'Jr. II', 'PhD, FRS'];
    }

    #[DataProvider('namesOfOtherSoftware')]
    public function testASecondFamilyNameAndAGenerationAreReadOnce(string $line, ?string $family, ?string $second, ?string $generation, ?string $credential): void
    {
        $name = VCardReader::read(self::card($line))->card->structuredName;

        self::assertNotNull($name);
        self::assertSame([$family, $second, $generation, $credential], [$name->family, $name->secondFamily, $name->generation, $name->credential]);
    }

    public function testANumberWithoutItsCountryCodeIsReadInTheCountryGiven(): void
    {
        $vcard = self::card('TEL;TYPE=cell:514 555-0123', 'TEL:+33 1 42 68 53 00', 'TEL:011 33 1 42 68 53 00', 'TEL:tel:514-555-0124');
        $reading = VCardReader::read($vcard, 'ca');

        self::assertSame(['+15145550123', '+33142685300', '+33142685300', '+15145550124'], array_map(static fn (PhoneLine $line): string => $line->number->format(PhoneFormat::E164), $reading->card->phones));
        self::assertSame(PhoneRole::Mobile, $reading->card->phones[0]->role);
        self::assertSame([[], []], [$reading->kept, $reading->notices]);
        self::assertSame(['TEL;TYPE=cell:514 555-0123', 'TEL:011 33 1 42 68 53 00', 'TEL:tel:514-555-0124'], VCardReader::read($vcard)->kept);
    }

    public function testANumberOutsideThePlanOfTheCountryIsKept(): void
    {
        $reading = VCardReader::read(self::card('TEL:555-0123', 'TEL:call me'), 'CA');

        self::assertSame([], $reading->card->phones);
        self::assertSame(['TEL:555-0123', 'TEL:call me'], $reading->kept);
        self::assertCount(2, $reading->notices);
    }

    public function testACountryWithoutAPlanIsRefusedBeforeTheReading(): void
    {
        $this->expectException(InvalidPhoneNumber::class);

        VCardReader::read('not a card', 'ZZ');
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
     * @return iterable<string, array{list<string>, string, list<string>, list<string>}>
     */
    public static function organisations(): iterable
    {
        $kept = ': a value the card does not hold is kept as written.';

        yield 'the same FN and ORG' => [['KIND:org', 'FN:Analytical Engines', 'ORG:Analytical Engines'], 'Analytical Engines', [], []];
        yield 'KIND after FN, in capitals' => [['FN:Engines', 'kind: ORG '], 'Engines', [], []];
        yield 'the first KIND' => [['KIND:org', 'KIND:individual', 'FN:Engines'], 'Engines', [], []];
        yield 'ORG alone' => [['KIND:org', 'ORG:Engines'], 'Engines', [], []];
        yield 'ORG with units' => [['KIND:org', 'FN:Engines', 'ORG:Engines;R&D'], 'Engines', ['ORG:Engines;R&D'], ['ORG'.$kept]];
        yield 'another ORG' => [['UID:1', 'ORG:Engines Ltd', 'NOTE:a', 'KIND:org', 'FN:Engines'], 'Engines', ['UID:1', 'ORG:Engines Ltd', 'NOTE:a'], ['ORG'.$kept]];
        yield 'another ORG with a parameter' => [['KIND:org', 'EMAIL;PREF=1:a@example.com', 'ORG;LANGUAGE=en:Engines Ltd', 'TITLE;LANGUAGE=en:Makers', 'FN:Engines'], 'Engines', ['ORG;LANGUAGE=en:Engines Ltd'], ['EMAIL: the parameters of the line are not kept.', 'ORG'.$kept, 'TITLE: the parameters of the line are not kept.']];
        yield 'another ORG before a line with a parameter' => [['KIND:org', 'ORG:Engines Ltd', 'TITLE;LANGUAGE=en:Makers', 'FN:Engines'], 'Engines', ['ORG:Engines Ltd'], ['ORG'.$kept, 'TITLE: the parameters of the line are not kept.']];
        yield 'a structured name' => [['KIND:org', 'N:Club;;;;', 'UID:1', 'FN:Club'], 'Club', ['N:Club;;;;', 'UID:1'], ['N'.$kept]];
        yield 'a structured name with ORG alone' => [['KIND:org', 'N:Club;;;;', 'ORG:Club'], 'Club', ['N:Club;;;;'], ['N'.$kept]];
        yield 'two structured names' => [['KIND:org', 'FN:Club', 'N:Club;;;;', 'N:Club;The;;;'], 'Club', ['N:Club;;;;', 'N:Club;The;;;'], ['N'.$kept, 'N'.$kept]];
    }

    /**
     * @param list<string> $lines
     * @param list<string> $kept
     * @param list<string> $notices
     */
    #[DataProvider('organisations')]
    public function testACardOfAnOrganisationStaysOne(array $lines, string $organization, array $kept, array $notices): void
    {
        $reading = VCardReader::read(self::card(...$lines));

        self::assertFalse($reading->card->isPerson());
        self::assertSame($organization, $reading->card->organization);
        self::assertNull($reading->card->structuredName);
        self::assertSame($kept, $reading->kept);
        self::assertSame($notices, $reading->notices);

        $vcard = $reading->toVCard();
        $again = VCardReader::read($vcard);

        self::assertStringContainsString("KIND:org\r\n", $vcard);
        self::assertEquals($reading->card, $again->card);
        self::assertSame($kept, $again->kept);
    }

    public function testACardOfAnOrganisationWithoutItsNameIsReadAsBefore(): void
    {
        $reading = VCardReader::read(self::card('KIND:org', 'N:Lovelace;Ada', 'ORG:Engines;R&D'));

        self::assertSame('Ada Lovelace', $reading->card->name);
        self::assertSame(['ORG:Engines;R&D'], $reading->kept);
    }

    #[DataProvider('persons')]
    public function testAPersonKeepsItsNameAndItsOrganisation(string ...$kind): void
    {
        $reading = VCardReader::read(self::card(...$kind, ...['FN:Ada', 'ORG:Engines', 'N:Lovelace;Ada']));

        self::assertSame(['Ada', 'Engines'], [$reading->card->name, $reading->card->organization]);
        self::assertNotNull($reading->card->structuredName);
        self::assertSame([], $reading->kept);
    }

    /**
     * @return iterable<string, list<string>>
     */
    public static function persons(): iterable
    {
        yield 'no KIND' => [];
        yield 'an individual' => ['KIND:individual'];
        yield 'an individual first' => ['KIND:individual', 'KIND:org'];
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

    public function testACardWrittenBackKeepsTheGroupsThatNameItsLabels(): void
    {
        $reading = VCardReader::read(self::card(
            'item3.FN:Ada',
            'item4.N:Lovelace;Ada;;;',
            'item5.ORG:Engines',
            'item6.TITLE:Countess',
            'item1.EMAIL;TYPE=home:ada@example.com',
            'item1.X-ABLabel:Maman',
            'EMAIL:work@example.com',
            'Item2.TEL;TYPE=cell:+1 514 555 0123',
            'Item2.X-ABLabel:Chalet',
        ));

        self::assertSame([
            'FN' => 'item3',
            'N' => 'item4',
            'ORG' => 'item5',
            'TITLE' => 'item6',
            'EMAIL:ada@example.com' => 'item1',
            'TEL;VALUE=uri;TYPE=cell:tel:+1-514-555-0123' => 'Item2',
        ], $reading->groups);

        $vcard = $reading->toVCard();

        foreach (['item3.FN:Ada', 'item4.N:Lovelace;Ada;;;', 'item5.ORG:Engines', 'item6.TITLE:Countess', 'item1.EMAIL:ada@example.com', 'EMAIL:work@example.com', 'Item2.TEL;VALUE=uri;TYPE=cell:tel:+1-514-555-0123', 'item1.X-ABLabel:Maman', 'Item2.X-ABLabel:Chalet'] as $line) {
            self::assertStringContainsString("\r\n".$line."\r\n", $vcard);
        }

        self::assertEquals($reading->groups, VCardReader::read($vcard)->groups);
    }

    public function testAGroupDoesNotFollowAnAddressTheApplicationChanged(): void
    {
        $reading = VCardReader::read(self::card('FN:Ada', 'item1.EMAIL:old@example.com', 'item1.X-ABLabel:Maman', 'item2.EMAIL:ada@example.com', 'item2.X-ABLabel:École'));
        $vcard = $reading->toVCard(ContactCard::of('Ada', emails: [Email::of('new@example.com'), Email::of('ada@example.com')]));

        self::assertStringContainsString("\r\nEMAIL:new@example.com\r\nitem2.EMAIL:ada@example.com\r\n", $vcard);
        self::assertStringContainsString("\r\nitem1.X-ABLabel:Maman\r\n", $vcard);
    }

    public function testTheFirstGroupOfAnAddressWrittenTwiceIsKept(): void
    {
        self::assertSame(['EMAIL:ada@example.com' => 'a'], VCardReader::read(self::card('a.EMAIL:ada@example.com', 'b.EMAIL:ada@example.com'))->groups);
    }

    public function testEachNumberHasItsOwnGroup(): void
    {
        self::assertSame(
            ['TEL;VALUE=uri;TYPE=voice:tel:+1-514-555-0123' => 'a', 'TEL;VALUE=uri;TYPE=voice:tel:+1-514-555-0124' => 'b'],
            VCardReader::read(self::card('a.TEL:+1 514 555 0123', 'b.TEL:+1 514 555 0124'))->groups,
        );
    }

    public function testTheGroupOfALineThatIsKeptStaysOnThatLine(): void
    {
        $same = VCardReader::read(self::card('KIND:org', 'a.FN:Club', 'b.ORG:Club', 'c.N:Club;;;;'));
        self::assertSame(['FN' => 'a', 'ORG' => 'b'], $same->groups);
        self::assertSame(['c.N:Club;;;;'], $same->kept);

        $other = VCardReader::read(self::card('KIND:org', 'a.FN:Club', 'b.ORG:Club inc.', 'c.EMAIL:not-an-address'));
        self::assertSame(['FN' => 'a'], $other->groups);
        self::assertStringContainsString("\r\na.FN:Club\r\nORG:Club\r\nb.ORG:Club inc.\r\nc.EMAIL:not-an-address\r\n", $other->toVCard());
    }

    public function testALineWithItsGroupIsFoldedWithinItsCharacters(): void
    {
        $title = str_repeat('é', 60);
        $reading = VCardReader::read(self::card('FN:Ada', 'item1.TITLE:'.$title));
        $vcard = $reading->toVCard();

        foreach (explode("\r\n", $vcard) as $part) {
            self::assertLessThanOrEqual(75, \strlen($part));
            self::assertTrue(mb_check_encoding($part, 'UTF-8'));
        }

        self::assertStringContainsString('item1.TITLE:', $vcard);
        self::assertSame($title, VCardReader::read($vcard)->card->title);
    }

    public function testACardWithoutGroupsIsWrittenAsVCardWritesIt(): void
    {
        $card = ContactCard::of('Ada '.str_repeat('é', 60), emails: [Email::of('ada@example.com')]);

        self::assertSame(VCard::of($card), new VCardReading($card, [], [])->toVCard());
    }

    private static function card(string ...$lines): string
    {
        return "BEGIN:VCARD\r\n".implode("\r\n", $lines)."\r\nEND:VCARD\r\n";
    }
}
