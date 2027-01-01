<?php

declare(strict_types=1);

namespace Phil\Citations\Tests\Unit\Internal;

use Phil\Citations\CslJson;
use Phil\Citations\Import\BibTeXReader;
use Phil\Citations\Import\RisReader;
use Phil\Citations\Internal\DateText;
use Phil\Citations\Model\CslDate;
use Phil\Citations\Model\DateVariable;
use Phil\Citations\Model\PartialDate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DateText::class)]
#[CoversClass(CslJson::class)]
#[CoversClass(BibTeXReader::class)]
#[CoversClass(RisReader::class)]
final class DateTextTest extends TestCase
{
    #[DataProvider('texts')]
    public function testATextIsReadAsADate(string $text, CslDate $date): void
    {
        self::assertEquals($date, DateText::parse($text));
    }

    /**
     * @return iterable<string, array{string, CslDate}>
     */
    public static function texts(): iterable
    {
        $year = new PartialDate(1985);

        yield 'a year' => ['1985', new CslDate($year)];
        yield 'a closed range' => ['1985/1990', new CslDate($year, new PartialDate(1990))];
        yield 'a range left open' => ['1985/', new CslDate($year, literal: '1985/')];
        yield 'a range left open, as EDTF writes it' => ['1985/..', new CslDate($year, literal: '1985/..')];
        yield 'a range left open, with spaces' => [' 1985 / .. ', new CslDate($year, literal: '1985 / ..')];
        yield 'a range left open from a month' => ['1985-05/', new CslDate(new PartialDate(1985, 5), literal: '1985-05/')];
        yield 'a range left open from a day' => ['1985-05-02/', new CslDate(new PartialDate(1985, 5, 2), literal: '1985-05-02/')];
        yield 'a range without a start' => ['/1985', new CslDate(literal: '/1985')];
        yield 'an open range from a date that does not exist' => ['1985-02-30/', new CslDate(literal: '1985-02-30/')];
        yield 'the empty parts of RIS' => ['1985///', new CslDate($year)];
        yield 'the day of RIS' => ['2020/05/01/', new CslDate(new PartialDate(2020, 5, 1))];
    }

    public function testAnOpenRangeKeepsItsApproximation(): void
    {
        self::assertEquals(new CslDate(new PartialDate(1985), circa: true, literal: '1985/'), DateText::parse('1985/', true));
    }

    public function testAnOpenRangeIsKeptByTheFormatsThatHaveRanges(): void
    {
        $open = new CslDate(new PartialDate(1985), literal: '1985/');
        $json = new CslJson();

        $biblatex = new BibTeXReader()->read('@book{a, title = {T}, date = {1985/}}')[0];
        self::assertEquals($open, $biblatex->date(DateVariable::Issued));

        $csl = $json->decode('[{"id": "a", "type": "book", "issued": {"raw": "1985/"}}]');
        self::assertEquals($open, $csl[0]->date(DateVariable::Issued));
        self::assertEquals($open, $json->decode($json->encode($csl))[0]->date(DateVariable::Issued));
    }

    /**
     * In RIS, the bar after a year only announces a month that is not given.
     */
    public function testTheBarOfARisYearIsNoRange(): void
    {
        $reference = new RisReader()->read("TY  - BOOK\nTI  - T\nPY  - 1985/\nER  - \n")[0];

        self::assertEquals(CslDate::year(1985), $reference->date(DateVariable::Issued));
    }
}
