<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\NaturalDates\DateReader;
use Phil\NaturalDates\Exception\Problem;
use Phil\NaturalDates\Exception\UnreadableDate;
use Phil\NaturalDates\Internal\Calendar;
use Phil\NaturalDates\Internal\Expression;
use Phil\NaturalDates\Internal\Layout;
use Phil\NaturalDates\Internal\Lexicon;
use Phil\NaturalDates\Internal\Parser;
use Phil\NaturalDates\Internal\Phrase;
use Phil\NaturalDates\Internal\Resolver;
use Phil\NaturalDates\Internal\Span;
use Phil\NaturalDates\Internal\Token;
use Phil\NaturalDates\Internal\Tokenizer;
use Phil\NaturalDates\Language\English;
use Phil\NaturalDates\Language\French;
use Phil\NaturalDates\Precision;
use Phil\NaturalDates\Preference;
use Phil\NaturalDates\Reading;
use Phil\NaturalDates\ReadingContext;
use Phil\NaturalDates\Season;
use Phil\NaturalDates\Word;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The edges of each rule: a time on the bound of a part of the day, a reference on the last minute of a season, each
 * word of each language, two parts named twice.
 */
#[CoversClass(DateReader::class)]
#[CoversClass(Tokenizer::class)]
#[CoversClass(Lexicon::class)]
#[CoversClass(Parser::class)]
#[CoversClass(Phrase::class)]
#[CoversClass(Expression::class)]
#[CoversClass(Resolver::class)]
#[CoversClass(Span::class)]
#[CoversClass(Calendar::class)]
#[CoversClass(Layout::class)]
#[CoversClass(Token::class)]
#[CoversClass(Word::class)]
#[CoversClass(French::class)]
#[CoversClass(English::class)]
#[CoversClass(Reading::class)]
#[CoversClass(ReadingContext::class)]
#[CoversClass(Season::class)]
#[CoversClass(UnreadableDate::class)]
final class BoundariesTest extends TestCase
{
    #[DataProvider('read')]
    public function testItReadsOnTheEdge(string $language, Preference $preference, string $reference, string $text, string $start, string $end, bool $isInterval, Precision $precision, string $question): void
    {
        $reading = new DateReader()->read($text, $this->context($language, $preference, $reference));

        self::assertSame(
            [$start, $end, $isInterval, $precision, Context::question($question)],
            [$reading->start->format('Y-m-d H:i'), $reading->end->format('Y-m-d H:i'), $reading->isInterval, $reading->precision, $reading->question()],
        );
    }

    /**
     * @return iterable<string, array{string, Preference, string, string, string, string, bool, Precision, string}>
     */
    public static function read(): iterable
    {
        yield 'fr 1000-01-01' => ['fr', Preference::Future, '2026-11-12 15:30', '1000-01-01', '1000-01-01 00:00', '1000-01-02 00:00', false, Precision::Day, 'Mercredi 1er janvier 1000 ?'];
        yield 'fr 1000' => ['fr', Preference::Future, '2026-11-12 15:30', '1000', '1000-01-01 00:00', '1001-01-01 00:00', false, Precision::Year, "L'année 1000 ?"];
        yield 'fr 9999-12-30' => ['fr', Preference::Future, '2026-11-12 15:30', '9999-12-30', '9999-12-30 00:00', '9999-12-31 00:00', false, Precision::Day, 'Jeudi 30 décembre 9999 ?'];
        yield 'fr ce vendredi 13 novembre' => ['fr', Preference::Future, '2026-11-12 15:30', 'ce vendredi 13 novembre', '2026-11-13 00:00', '2026-11-14 00:00', false, Precision::Day, 'Vendredi 13 novembre ?'];
        yield 'fr ce matin à 6 h' => ['fr', Preference::Future, '2026-11-12 15:30', 'ce matin à 6 h', '2026-11-12 06:00', '2026-11-12 06:01', false, Precision::Minute, 'Jeudi 12 novembre, 6 h 00 ?'];
        yield 'fr ce matin à 11 h 59' => ['fr', Preference::Future, '2026-11-12 15:30', 'ce matin à 11 h 59', '2026-11-12 11:59', '2026-11-12 12:00', false, Precision::Minute, 'Jeudi 12 novembre, 11 h 59 ?'];
        yield 'fr à 15 h 29' => ['fr', Preference::Future, '2026-11-12 15:30', 'à 15 h 29', '2026-11-13 15:29', '2026-11-13 15:30', false, Precision::Minute, 'Vendredi 13 novembre, 15 h 29 ?'];
        yield 'fr le 12' => ['fr', Preference::Future, '2026-11-12 15:30', 'le 12', '2026-11-12 00:00', '2026-11-13 00:00', false, Precision::Day, 'Jeudi 12 novembre ?'];
        yield 'fr 12 novembre' => ['fr', Preference::Future, '2026-11-12 15:30', '12 novembre', '2026-11-12 00:00', '2026-11-13 00:00', false, Precision::Day, 'Jeudi 12 novembre ?'];
        yield 'fr de 16 h à demain 17 h' => ['fr', Preference::Future, '2026-11-12 15:30', 'de 16 h à demain 17 h', '2026-11-13 16:00', '2026-11-13 17:00', true, Precision::Minute, 'Vendredi 13 novembre, de 16 h 00 à 17 h 00 ?'];
        yield 'fr de 16 h à 2026-11-20 17 h' => ['fr', Preference::Future, '2026-11-12 15:30', 'de 16 h à 2026-11-20 17 h', '2026-11-20 16:00', '2026-11-20 17:00', true, Precision::Minute, 'Vendredi 20 novembre, de 16 h 00 à 17 h 00 ?'];
        yield 'fr de 16 h au 20 novembre 17 h' => ['fr', Preference::Future, '2026-11-12 15:30', 'de 16 h au 20 novembre 17 h', '2026-11-20 16:00', '2026-11-20 17:00', true, Precision::Minute, 'Vendredi 20 novembre, de 16 h 00 à 17 h 00 ?'];
        yield 'fr de 16 h à vendredi 17 h' => ['fr', Preference::Future, '2026-11-12 15:30', 'de 16 h à vendredi 17 h', '2026-11-13 16:00', '2026-11-13 17:00', true, Precision::Minute, 'Vendredi 13 novembre, de 16 h 00 à 17 h 00 ?'];
        yield 'fr de novembre à vendredi' => ['fr', Preference::Future, '2026-11-12 15:30', 'de novembre à vendredi', '2026-11-01 00:00', '2026-11-07 00:00', true, Precision::Month, 'Du 1er au 6 novembre ?'];
        yield 'fr de 2027 à 2028' => ['fr', Preference::Future, '2026-11-12 15:30', 'de 2027 à 2028', '2027-01-01 00:00', '2029-01-01 00:00', true, Precision::Year, 'Du 1er janvier 2027 au 31 décembre 2028 ?'];
        yield 'fr du 30 décembre 2026 au 2 janvier' => ['fr', Preference::Future, '2026-11-12 15:30', 'du 30 décembre 2026 au 2 janvier', '2026-12-30 00:00', '2027-01-03 00:00', true, Precision::Day, 'Du 30 décembre 2026 au 2 janvier 2027 ?'];
        yield 'fr du 14 décembre 2026 au 16 décembre' => ['fr', Preference::Future, '2026-11-12 15:30', 'du 14 décembre 2026 au 16 décembre', '2026-12-14 00:00', '2026-12-17 00:00', true, Precision::Day, 'Du 14 au 16 décembre ?'];
        yield 'fr du 14 décembre au 16 décembre 2027' => ['fr', Preference::Future, '2026-11-12 15:30', 'du 14 décembre au 16 décembre 2027', '2027-12-14 00:00', '2027-12-17 00:00', true, Precision::Day, 'Du 14 au 16 décembre 2027 ?'];
        yield 'fr du 30 décembre au 2 janvier' => ['fr', Preference::Future, '2026-11-12 15:30', 'du 30 décembre au 2 janvier', '2026-12-30 00:00', '2027-01-03 00:00', true, Precision::Day, 'Du 30 décembre 2026 au 2 janvier 2027 ?'];
        yield 'fr du 30 décembre au 1er janvier' => ['fr', Preference::Future, '2026-11-12 15:30', 'du 30 décembre au 1er janvier', '2026-12-30 00:00', '2027-01-02 00:00', true, Precision::Day, 'Du 30 décembre 2026 au 1er janvier 2027 ?'];
        yield 'fr du 15 novembre minuit au 14 novembre' => ['fr', Preference::Future, '2026-11-12 15:30', 'du 15 novembre minuit au 14 novembre', '2026-11-15 00:00', '2027-11-15 00:00', true, Precision::Minute, 'Du 15 novembre 2026 au 14 novembre 2027 ?'];
        yield 'fr du 2025-01-01 à mars' => ['fr', Preference::Future, '2026-11-12 15:30', 'du 2025-01-01 à mars', '2025-01-01 00:00', '2025-04-01 00:00', true, Precision::Day, 'Du 1er janvier au 31 mars 2025 ?'];
        yield 'fr de 13 h à 13 h' => ['fr', Preference::Future, '2026-11-12 15:30', 'de 13 h à 13 h', '2026-11-13 13:00', '2026-11-14 13:00', true, Precision::Minute, 'Du vendredi 13 novembre, 13 h 00, au samedi 14 novembre, 13 h 00 ?'];
        yield 'fr dans 2 jours de 13 h à 17 h' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans 2 jours de 13 h à 17 h', '2026-11-14 13:00', '2026-11-14 17:00', true, Precision::Minute, 'Samedi 14 novembre, de 13 h 00 à 17 h 00 ?'];
        yield 'fr de cette semaine au mois prochain' => ['fr', Preference::Future, '2026-11-12 15:30', 'de cette semaine au mois prochain', '2026-11-09 00:00', '2027-01-01 00:00', true, Precision::Week, 'Du 9 novembre au 31 décembre ?'];
        yield 'fr de 13 h à 17 h' => ['fr', Preference::Future, '2026-11-12 15:30', 'de 13 h à 17 h', '2026-11-13 13:00', '2026-11-13 17:00', true, Precision::Minute, 'Vendredi 13 novembre, de 13 h 00 à 17 h 00 ?'];
        yield 'fr à 1000' => ['fr', Preference::Future, '2026-11-12 15:30', 'à 1000', '1000-01-01 00:00', '1001-01-01 00:00', false, Precision::Year, "L'année 1000 ?"];
        yield 'fr à 19 demain' => ['fr', Preference::Future, '2026-11-12 15:30', 'à 19 demain', '2026-11-13 19:00', '2026-11-13 19:01', false, Precision::Minute, 'Vendredi 13 novembre, 19 h 00 ?'];
        yield 'fr à 23' => ['fr', Preference::Future, '2026-11-12 15:30', 'à 23', '2026-11-12 23:00', '2026-11-12 23:01', false, Precision::Minute, 'Jeudi 12 novembre, 23 h 00 ?'];
        yield 'fr à 2027' => ['fr', Preference::Future, '2026-11-12 15:30', 'à 2027', '2027-01-01 00:00', '2028-01-01 00:00', false, Precision::Year, "L'année 2027 ?"];
        yield 'fr 19 heures demain' => ['fr', Preference::Future, '2026-11-12 15:30', '19 heures demain', '2026-11-13 19:00', '2026-11-13 19:01', false, Precision::Minute, 'Vendredi 13 novembre, 19 h 00 ?'];
        yield 'fr 19 h demain' => ['fr', Preference::Future, '2026-11-12 15:30', '19 h demain', '2026-11-13 19:00', '2026-11-13 19:01', false, Precision::Minute, 'Vendredi 13 novembre, 19 h 00 ?'];
        yield 'fr 2027 novembre' => ['fr', Preference::Future, '2026-11-12 15:30', '2027 novembre', '2027-11-01 00:00', '2027-12-01 00:00', false, Precision::Month, 'Novembre 2027 ?'];
        yield 'fr 23:59' => ['fr', Preference::Future, '2026-11-12 15:30', '23:59', '2026-11-12 23:59', '2026-11-13 00:00', false, Precision::Minute, 'Jeudi 12 novembre, 23 h 59 ?'];
        yield 'fr 12:59' => ['fr', Preference::Future, '2026-11-12 15:30', '12:59', '2026-11-13 12:59', '2026-11-13 13:00', false, Precision::Minute, 'Vendredi 13 novembre, 12 h 59 ?'];
        yield 'fr  demain ' => ['fr', Preference::Future, '2026-11-12 15:30', ' demain ', '2026-11-13 00:00', '2026-11-14 00:00', false, Precision::Day, 'Vendredi 13 novembre ?'];
        yield 'fr fin novembre' => ['fr', Preference::Future, '2026-11-12 15:30', 'fin novembre', '2026-11-21 00:00', '2026-12-01 00:00', false, Precision::Days, 'Du 21 au 30 novembre ?'];
        yield 'fr mi-novembre' => ['fr', Preference::Future, '2026-11-12 15:30', 'mi-novembre', '2026-11-11 00:00', '2026-11-21 00:00', false, Precision::Days, 'Du 11 au 20 novembre ?'];
        yield 'fr début novembre' => ['fr', Preference::Future, '2026-11-12 15:30', 'début novembre', '2026-11-01 00:00', '2026-11-11 00:00', false, Precision::Days, 'Du 1er au 10 novembre ?'];
        yield 'en in 2027' => ['en', Preference::Future, '2026-11-12 15:30', 'in 2027', '2027-01-01 00:00', '2028-01-01 00:00', false, Precision::Year, '2027?'];
        yield 'en next Friday 7 pm' => ['en', Preference::Future, '2026-11-12 15:30', 'next Friday 7 pm', '2026-11-13 19:00', '2026-11-13 19:01', false, Precision::Minute, 'Friday, November 13, 7:00 PM?'];
        yield 'en 3 days ago 7 pm' => ['en', Preference::Future, '2026-11-12 15:30', '3 days ago 7 pm', '2026-11-09 19:00', '2026-11-09 19:01', false, Precision::Minute, 'Monday, November 9, 7:00 PM?'];
        yield 'en 3 days ago' => ['en', Preference::Future, '2026-11-12 15:30', '3 days ago', '2026-11-09 00:00', '2026-11-10 00:00', false, Precision::Day, 'Monday, November 9?'];
        yield 'en 2027 November' => ['en', Preference::Future, '2026-11-12 15:30', '2027 November', '2027-11-01 00:00', '2027-12-01 00:00', false, Precision::Month, 'November 2027?'];
        yield 'en the 31st' => ['en', Preference::Future, '2026-11-12 15:30', 'the 31st', '2026-12-31 00:00', '2027-01-01 00:00', false, Precision::Day, 'Thursday, December 31?'];
        yield 'en November 14th' => ['en', Preference::Future, '2026-11-12 15:30', 'November 14th', '2026-11-14 00:00', '2026-11-15 00:00', false, Precision::Day, 'Saturday, November 14?'];
        yield 'en November 14 2027' => ['en', Preference::Future, '2026-11-12 15:30', 'November 14 2027', '2027-11-14 00:00', '2027-11-15 00:00', false, Precision::Day, 'Sunday, November 14, 2027?'];
        yield 'en spring 2027' => ['en', Preference::Future, '2026-11-12 15:30', 'spring 2027', '2027-03-01 00:00', '2027-06-01 00:00', false, Precision::Season, 'Spring 2027?'];
        yield 'en next weekend' => ['en', Preference::Future, '2026-11-12 15:30', 'next weekend', '2026-11-21 00:00', '2026-11-23 00:00', false, Precision::Days, 'November 21 to 22?'];
        yield 'en this weekend' => ['en', Preference::Future, '2026-11-12 15:30', 'this weekend', '2026-11-14 00:00', '2026-11-16 00:00', false, Precision::Days, 'November 14 to 15?'];
        yield 'en from December 30 to January 1' => ['en', Preference::Future, '2026-11-12 15:30', 'from December 30 to January 1', '2026-12-30 00:00', '2027-01-02 00:00', true, Precision::Day, 'December 30, 2026 to January 1, 2027?'];
        yield 'en December 30 to January 1' => ['en', Preference::Future, '2026-11-12 15:30', 'December 30 to January 1', '2026-12-30 00:00', '2027-01-02 00:00', true, Precision::Day, 'December 30, 2026 to January 1, 2027?'];
        yield 'en from 9 am till noon' => ['en', Preference::Future, '2026-11-12 15:30', 'from 9 am till noon', '2026-11-13 09:00', '2026-11-13 12:00', true, Precision::Minute, 'Friday, November 13, from 9:00 AM to 12:00 PM?'];
        yield 'en from 9 am through noon' => ['en', Preference::Future, '2026-11-12 15:30', 'from 9 am through noon', '2026-11-13 09:00', '2026-11-13 12:00', true, Precision::Minute, 'Friday, November 13, from 9:00 AM to 12:00 PM?'];
        yield 'en Friday through Sunday' => ['en', Preference::Future, '2026-11-12 15:30', 'Friday through Sunday', '2026-11-13 00:00', '2026-11-16 00:00', true, Precision::Day, 'November 13 to 15?'];
        yield 'en Monday till Wednesday' => ['en', Preference::Future, '2026-11-12 15:30', 'Monday till Wednesday', '2026-11-16 00:00', '2026-11-19 00:00', true, Precision::Day, 'November 16 to 18?'];
        yield 'en today' => ['en', Preference::Future, '2026-11-12 15:30', 'today', '2026-11-12 00:00', '2026-11-13 00:00', false, Precision::Day, 'Thursday, November 12?'];
        yield 'en yesterday' => ['en', Preference::Future, '2026-11-12 15:30', 'yesterday', '2026-11-11 00:00', '2026-11-12 00:00', false, Precision::Day, 'Wednesday, November 11?'];
        yield 'en the day before yesterday' => ['en', Preference::Future, '2026-11-12 15:30', 'the day before yesterday', '2026-11-10 00:00', '2026-11-11 00:00', false, Precision::Day, 'Tuesday, November 10?'];
        yield 'en tomorrow afternoon' => ['en', Preference::Future, '2026-11-12 15:30', 'tomorrow afternoon', '2026-11-13 12:00', '2026-11-13 17:00', false, Precision::PartOfDay, 'Friday, November 13, from 12:00 PM to 5:00 PM?'];
        yield 'en this afternoon at 12 pm' => ['en', Preference::Future, '2026-11-12 15:30', 'this afternoon at 12 pm', '2026-11-12 12:00', '2026-11-12 12:01', false, Precision::Minute, 'Thursday, November 12, 12:00 PM?'];
        yield 'en this afternoon at 4:59 pm' => ['en', Preference::Future, '2026-11-12 15:30', 'this afternoon at 4:59 pm', '2026-11-12 16:59', '2026-11-12 17:00', false, Precision::Minute, 'Thursday, November 12, 4:59 PM?'];
        yield 'en midday' => ['en', Preference::Future, '2026-11-12 15:30', 'midday', '2026-11-13 12:00', '2026-11-13 12:01', false, Precision::Minute, 'Friday, November 13, 12:00 PM?'];
        yield 'en at midday tomorrow' => ['en', Preference::Future, '2026-11-12 15:30', 'at midday tomorrow', '2026-11-13 12:00', '2026-11-13 12:01', false, Precision::Minute, 'Friday, November 13, 12:00 PM?'];
        yield 'en mon' => ['en', Preference::Future, '2026-11-12 15:30', 'mon', '2026-11-16 00:00', '2026-11-17 00:00', false, Precision::Day, 'Monday, November 16?'];
        yield 'en tue' => ['en', Preference::Future, '2026-11-12 15:30', 'tue', '2026-11-17 00:00', '2026-11-18 00:00', false, Precision::Day, 'Tuesday, November 17?'];
        yield 'en wed' => ['en', Preference::Future, '2026-11-12 15:30', 'wed', '2026-11-18 00:00', '2026-11-19 00:00', false, Precision::Day, 'Wednesday, November 18?'];
        yield 'en thu' => ['en', Preference::Future, '2026-11-12 15:30', 'thu', '2026-11-12 00:00', '2026-11-13 00:00', false, Precision::Day, 'Thursday, November 12?'];
        yield 'en fri' => ['en', Preference::Future, '2026-11-12 15:30', 'fri', '2026-11-13 00:00', '2026-11-14 00:00', false, Precision::Day, 'Friday, November 13?'];
        yield 'en sat' => ['en', Preference::Future, '2026-11-12 15:30', 'sat', '2026-11-14 00:00', '2026-11-15 00:00', false, Precision::Day, 'Saturday, November 14?'];
        yield 'en sun' => ['en', Preference::Future, '2026-11-12 15:30', 'sun', '2026-11-15 00:00', '2026-11-16 00:00', false, Precision::Day, 'Sunday, November 15?'];
        yield 'en jan 5' => ['en', Preference::Future, '2026-11-12 15:30', 'jan 5', '2027-01-05 00:00', '2027-01-06 00:00', false, Precision::Day, 'Tuesday, January 5, 2027?'];
        yield 'en feb 5' => ['en', Preference::Future, '2026-11-12 15:30', 'feb 5', '2027-02-05 00:00', '2027-02-06 00:00', false, Precision::Day, 'Friday, February 5, 2027?'];
        yield 'en mar 5' => ['en', Preference::Future, '2026-11-12 15:30', 'mar 5', '2027-03-05 00:00', '2027-03-06 00:00', false, Precision::Day, 'Friday, March 5, 2027?'];
        yield 'en apr 5' => ['en', Preference::Future, '2026-11-12 15:30', 'apr 5', '2027-04-05 00:00', '2027-04-06 00:00', false, Precision::Day, 'Monday, April 5, 2027?'];
        yield 'en jun 5' => ['en', Preference::Future, '2026-11-12 15:30', 'jun 5', '2027-06-05 00:00', '2027-06-06 00:00', false, Precision::Day, 'Saturday, June 5, 2027?'];
        yield 'en jul 5' => ['en', Preference::Future, '2026-11-12 15:30', 'jul 5', '2027-07-05 00:00', '2027-07-06 00:00', false, Precision::Day, 'Monday, July 5, 2027?'];
        yield 'en aug 5' => ['en', Preference::Future, '2026-11-12 15:30', 'aug 5', '2027-08-05 00:00', '2027-08-06 00:00', false, Precision::Day, 'Thursday, August 5, 2027?'];
        yield 'en sep 5' => ['en', Preference::Future, '2026-11-12 15:30', 'sep 5', '2027-09-05 00:00', '2027-09-06 00:00', false, Precision::Day, 'Sunday, September 5, 2027?'];
        yield 'en sept 5' => ['en', Preference::Future, '2026-11-12 15:30', 'sept 5', '2027-09-05 00:00', '2027-09-06 00:00', false, Precision::Day, 'Sunday, September 5, 2027?'];
        yield 'en oct 5' => ['en', Preference::Future, '2026-11-12 15:30', 'oct 5', '2027-10-05 00:00', '2027-10-06 00:00', false, Precision::Day, 'Tuesday, October 5, 2027?'];
        yield 'en nov 5' => ['en', Preference::Future, '2026-11-12 15:30', 'nov 5', '2027-11-05 00:00', '2027-11-06 00:00', false, Precision::Day, 'Friday, November 5, 2027?'];
        yield 'en dec 5' => ['en', Preference::Future, '2026-11-12 15:30', 'dec 5', '2026-12-05 00:00', '2026-12-06 00:00', false, Precision::Day, 'Saturday, December 5?'];
        yield 'en in an hour' => ['en', Preference::Future, '2026-11-12 15:30', 'in an hour', '2026-11-12 16:30', '2026-11-12 16:31', false, Precision::Minute, 'Thursday, November 12, 4:30 PM?'];
        yield 'en in a week' => ['en', Preference::Future, '2026-11-12 15:30', 'in a week', '2026-11-19 00:00', '2026-11-20 00:00', false, Precision::Day, 'Thursday, November 19?'];
        yield 'en in seven days' => ['en', Preference::Future, '2026-11-12 15:30', 'in seven days', '2026-11-19 00:00', '2026-11-20 00:00', false, Precision::Day, 'Thursday, November 19?'];
        yield 'en in eight days' => ['en', Preference::Future, '2026-11-12 15:30', 'in eight days', '2026-11-20 00:00', '2026-11-21 00:00', false, Precision::Day, 'Friday, November 20?'];
        yield 'en in nine days' => ['en', Preference::Future, '2026-11-12 15:30', 'in nine days', '2026-11-21 00:00', '2026-11-22 00:00', false, Precision::Day, 'Saturday, November 21?'];
        yield 'en in ten days' => ['en', Preference::Future, '2026-11-12 15:30', 'in ten days', '2026-11-22 00:00', '2026-11-23 00:00', false, Precision::Day, 'Sunday, November 22?'];
        yield 'en in eleven days' => ['en', Preference::Future, '2026-11-12 15:30', 'in eleven days', '2026-11-23 00:00', '2026-11-24 00:00', false, Precision::Day, 'Monday, November 23?'];
        yield 'en in twelve days' => ['en', Preference::Future, '2026-11-12 15:30', 'in twelve days', '2026-11-24 00:00', '2026-11-25 00:00', false, Precision::Day, 'Tuesday, November 24?'];
        yield 'en in fifteen days' => ['en', Preference::Future, '2026-11-12 15:30', 'in fifteen days', '2026-11-27 00:00', '2026-11-28 00:00', false, Precision::Day, 'Friday, November 27?'];
        yield 'en in twenty days' => ['en', Preference::Future, '2026-11-12 15:30', 'in twenty days', '2026-12-02 00:00', '2026-12-03 00:00', false, Precision::Day, 'Wednesday, December 2?'];
        yield 'en in thirty days' => ['en', Preference::Future, '2026-11-12 15:30', 'in thirty days', '2026-12-12 00:00', '2026-12-13 00:00', false, Precision::Day, 'Saturday, December 12?'];
        yield 'en in thirty minutes' => ['en', Preference::Future, '2026-11-12 15:30', 'in thirty minutes', '2026-11-12 16:00', '2026-11-12 16:01', false, Precision::Minute, 'Thursday, November 12, 4:00 PM?'];
        yield 'en in two days' => ['en', Preference::Future, '2026-11-12 15:30', 'in two days', '2026-11-14 00:00', '2026-11-15 00:00', false, Precision::Day, 'Saturday, November 14?'];
        yield 'en in three days' => ['en', Preference::Future, '2026-11-12 15:30', 'in three days', '2026-11-15 00:00', '2026-11-16 00:00', false, Precision::Day, 'Sunday, November 15?'];
        yield 'en in four days' => ['en', Preference::Future, '2026-11-12 15:30', 'in four days', '2026-11-16 00:00', '2026-11-17 00:00', false, Precision::Day, 'Monday, November 16?'];
        yield 'en in five days' => ['en', Preference::Future, '2026-11-12 15:30', 'in five days', '2026-11-17 00:00', '2026-11-18 00:00', false, Precision::Day, 'Tuesday, November 17?'];
        yield 'en in six days' => ['en', Preference::Future, '2026-11-12 15:30', 'in six days', '2026-11-18 00:00', '2026-11-19 00:00', false, Precision::Day, 'Wednesday, November 18?'];
        yield 'en in 1 minute' => ['en', Preference::Future, '2026-11-12 15:30', 'in 1 minute', '2026-11-12 15:31', '2026-11-12 15:32', false, Precision::Minute, 'Thursday, November 12, 3:31 PM?'];
        yield 'fr à 15 h 30 (Past, 2026-11-12 15:30)' => ['fr', Preference::Past, '2026-11-12 15:30', 'à 15 h 30', '2026-11-12 15:30', '2026-11-12 15:31', false, Precision::Minute, 'Jeudi 12 novembre, 15 h 30 ?'];
        yield 'fr le 31 (Past, 2026-12-12 12:00)' => ['fr', Preference::Past, '2026-12-12 12:00', 'le 31', '2026-10-31 00:00', '2026-11-01 00:00', false, Precision::Day, 'Samedi 31 octobre ?'];
        yield 'fr 29 février (Past, 2027-03-01 12:00)' => ['fr', Preference::Past, '2027-03-01 12:00', '29 février', '2024-02-29 00:00', '2024-03-01 00:00', false, Precision::Day, 'Jeudi 29 février 2024 ?'];
        yield 'fr 29 février (Future, 2097-03-01 12:00)' => ['fr', Preference::Future, '2097-03-01 12:00', '29 février', '2104-02-29 00:00', '2104-03-01 00:00', false, Precision::Day, 'Vendredi 29 février 2104 ?'];
        yield 'fr novembre (Past, 2026-11-12 15:30)' => ['fr', Preference::Past, '2026-11-12 15:30', 'novembre', '2026-11-01 00:00', '2026-12-01 00:00', false, Precision::Month, 'Novembre 2026 ?'];
        yield 'fr décembre (Past, 2026-11-12 15:30)' => ['fr', Preference::Past, '2026-11-12 15:30', 'décembre', '2025-12-01 00:00', '2026-01-01 00:00', false, Precision::Month, 'Décembre 2025 ?'];
        yield "fr l'automne (Future, 2026-12-01 00:00)" => ['fr', Preference::Future, '2026-12-01 00:00', "l'automne", '2027-09-01 00:00', '2027-12-01 00:00', false, Precision::Season, 'Automne 2027 ?'];
        yield "fr l'automne (Future, 2026-11-30 23:59)" => ['fr', Preference::Future, '2026-11-30 23:59', "l'automne", '2026-09-01 00:00', '2026-12-01 00:00', false, Precision::Season, 'Automne 2026 ?'];
        yield "fr l'hiver (Past, 2026-12-15 12:00)" => ['fr', Preference::Past, '2026-12-15 12:00', "l'hiver", '2026-12-01 00:00', '2027-03-01 00:00', false, Precision::Season, 'Hiver 2026-2027 ?'];
        yield "fr l'hiver (Past, 2026-12-01 00:00)" => ['fr', Preference::Past, '2026-12-01 00:00', "l'hiver", '2026-12-01 00:00', '2027-03-01 00:00', false, Precision::Season, 'Hiver 2026-2027 ?'];
        yield "fr l'hiver (Past, 2026-11-30 23:59)" => ['fr', Preference::Past, '2026-11-30 23:59', "l'hiver", '2025-12-01 00:00', '2026-03-01 00:00', false, Precision::Season, 'Hiver 2025-2026 ?'];
        yield 'fr le 5 novembre 13 h - 17 h (Past, 2026-11-12 15:30)' => ['fr', Preference::Past, '2026-11-12 15:30', 'le 5 novembre 13 h - 17 h', '2026-11-05 13:00', '2026-11-05 17:00', true, Precision::Minute, 'Jeudi 5 novembre, de 13 h 00 à 17 h 00 ?'];
        yield 'fr du 1 octobre au 3 (Past, 2026-11-12 15:30)' => ['fr', Preference::Past, '2026-11-12 15:30', 'du 1 octobre au 3', '2026-10-01 00:00', '2026-10-04 00:00', true, Precision::Day, 'Du 1er au 3 octobre ?'];
        yield "fr 14 novembre jusqu'au 16" => ['fr', Preference::Future, '2026-11-12 15:30', "14 novembre jusqu'au 16", '2026-11-14 00:00', '2026-11-17 00:00', true, Precision::Day, 'Du 14 au 16 novembre ?'];
        yield 'fr après-midi' => ['fr', Preference::Future, '2026-11-12 15:30', 'après-midi', '2026-11-12 12:00', '2026-11-12 17:00', false, Precision::PartOfDay, 'Jeudi 12 novembre, de 12 h 00 à 17 h 00 ?'];
        yield 'fr avant-midi' => ['fr', Preference::Future, '2026-11-12 15:30', 'avant-midi', '2026-11-13 06:00', '2026-11-13 12:00', false, Precision::PartOfDay, 'Vendredi 13 novembre, de 6 h 00 à 12 h 00 ?'];
        yield 'fr soirée' => ['fr', Preference::Future, '2026-11-12 15:30', 'soirée', '2026-11-12 17:00', '2026-11-13 00:00', false, Precision::PartOfDay, 'Jeudi 12 novembre, de 17 h 00 à minuit ?'];
        yield 'fr dans 1 minute' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans 1 minute', '2026-11-12 15:31', '2026-11-12 15:32', false, Precision::Minute, 'Jeudi 12 novembre, 15 h 31 ?'];
        yield 'fr janv' => ['fr', Preference::Future, '2026-11-12 15:30', 'janv', '2027-01-01 00:00', '2027-02-01 00:00', false, Precision::Month, 'Janvier 2027 ?'];
        yield 'fr févr' => ['fr', Preference::Future, '2026-11-12 15:30', 'févr', '2027-02-01 00:00', '2027-03-01 00:00', false, Precision::Month, 'Février 2027 ?'];
        yield 'fr avr' => ['fr', Preference::Future, '2026-11-12 15:30', 'avr', '2027-04-01 00:00', '2027-05-01 00:00', false, Precision::Month, 'Avril 2027 ?'];
        yield 'fr juil' => ['fr', Preference::Future, '2026-11-12 15:30', 'juil', '2027-07-01 00:00', '2027-08-01 00:00', false, Precision::Month, 'Juillet 2027 ?'];
        yield 'fr oct' => ['fr', Preference::Future, '2026-11-12 15:30', 'oct', '2027-10-01 00:00', '2027-11-01 00:00', false, Precision::Month, 'Octobre 2027 ?'];
        yield 'fr nov' => ['fr', Preference::Future, '2026-11-12 15:30', 'nov', '2026-11-01 00:00', '2026-12-01 00:00', false, Precision::Month, 'Novembre 2026 ?'];
        yield 'fr déc' => ['fr', Preference::Future, '2026-11-12 15:30', 'déc', '2026-12-01 00:00', '2027-01-01 00:00', false, Precision::Month, 'Décembre 2026 ?'];
        yield 'fr dans un jour' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans un jour', '2026-11-13 00:00', '2026-11-14 00:00', false, Precision::Day, 'Vendredi 13 novembre ?'];
        yield 'fr dans une semaine' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans une semaine', '2026-11-19 00:00', '2026-11-20 00:00', false, Precision::Day, 'Jeudi 19 novembre ?'];
        yield 'fr dans deux jours' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans deux jours', '2026-11-14 00:00', '2026-11-15 00:00', false, Precision::Day, 'Samedi 14 novembre ?'];
        yield 'fr dans trois jours' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans trois jours', '2026-11-15 00:00', '2026-11-16 00:00', false, Precision::Day, 'Dimanche 15 novembre ?'];
        yield 'fr dans quatre jours' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans quatre jours', '2026-11-16 00:00', '2026-11-17 00:00', false, Precision::Day, 'Lundi 16 novembre ?'];
        yield 'fr dans cinq jours' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans cinq jours', '2026-11-17 00:00', '2026-11-18 00:00', false, Precision::Day, 'Mardi 17 novembre ?'];
        yield 'fr dans six jours' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans six jours', '2026-11-18 00:00', '2026-11-19 00:00', false, Precision::Day, 'Mercredi 18 novembre ?'];
        yield 'fr dans sept jours' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans sept jours', '2026-11-19 00:00', '2026-11-20 00:00', false, Precision::Day, 'Jeudi 19 novembre ?'];
        yield 'fr dans huit jours' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans huit jours', '2026-11-20 00:00', '2026-11-21 00:00', false, Precision::Day, 'Vendredi 20 novembre ?'];
        yield 'fr dans neuf jours' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans neuf jours', '2026-11-21 00:00', '2026-11-22 00:00', false, Precision::Day, 'Samedi 21 novembre ?'];
        yield 'fr dans dix jours' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans dix jours', '2026-11-22 00:00', '2026-11-23 00:00', false, Precision::Day, 'Dimanche 22 novembre ?'];
        yield 'fr dans onze jours' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans onze jours', '2026-11-23 00:00', '2026-11-24 00:00', false, Precision::Day, 'Lundi 23 novembre ?'];
        yield 'fr dans douze jours' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans douze jours', '2026-11-24 00:00', '2026-11-25 00:00', false, Precision::Day, 'Mardi 24 novembre ?'];
        yield 'fr dans quinze jours' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans quinze jours', '2026-11-27 00:00', '2026-11-28 00:00', false, Precision::Day, 'Vendredi 27 novembre ?'];
        yield 'fr dans vingt jours' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans vingt jours', '2026-12-02 00:00', '2026-12-03 00:00', false, Precision::Day, 'Mercredi 2 décembre ?'];
        yield 'fr dans trente jours' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans trente jours', '2026-12-12 00:00', '2026-12-13 00:00', false, Precision::Day, 'Samedi 12 décembre ?'];
        yield 'fr le 31' => ['fr', Preference::Future, '2026-11-12 15:30', 'le 31', '2026-12-31 00:00', '2027-01-01 00:00', false, Precision::Day, 'Jeudi 31 décembre ?'];
        yield 'en 9 am till noon' => ['en', Preference::Future, '2026-11-12 15:30', '9 am till noon', '2026-11-13 09:00', '2026-11-13 12:00', true, Precision::Minute, 'Friday, November 13, from 9:00 AM to 12:00 PM?'];
        yield 'en 9 am through noon' => ['en', Preference::Future, '2026-11-12 15:30', '9 am through noon', '2026-11-13 09:00', '2026-11-13 12:00', true, Precision::Minute, 'Friday, November 13, from 9:00 AM to 12:00 PM?'];
        yield 'en 9 am until noon' => ['en', Preference::Future, '2026-11-12 15:30', '9 am until noon', '2026-11-13 09:00', '2026-11-13 12:00', true, Precision::Minute, 'Friday, November 13, from 9:00 AM to 12:00 PM?'];
        yield 'en 9 am to noon' => ['en', Preference::Future, '2026-11-12 15:30', '9 am to noon', '2026-11-13 09:00', '2026-11-13 12:00', true, Precision::Minute, 'Friday, November 13, from 9:00 AM to 12:00 PM?'];
        yield "fr 13 h jusqu'au 17 h" => ['fr', Preference::Future, '2026-11-12 15:30', "13 h jusqu'au 17 h", '2026-11-13 13:00', '2026-11-13 17:00', true, Precision::Minute, 'Vendredi 13 novembre, de 13 h 00 à 17 h 00 ?'];
        yield 'fr de demain à 17 h' => ['fr', Preference::Future, '2026-11-12 15:30', 'de demain à 17 h', '2026-11-13 00:00', '2026-11-13 17:00', true, Precision::Minute, 'Vendredi 13 novembre, de minuit à 17 h 00 ?'];
        yield 'fr de 2027 à vendredi' => ['fr', Preference::Future, '2026-11-12 15:30', 'de 2027 à vendredi', '2027-01-01 00:00', '2027-01-02 00:00', true, Precision::Year, 'Vendredi 1er janvier 2027 ?'];
        yield 'fr du printemps au 14 juin' => ['fr', Preference::Future, '2026-11-12 15:30', 'du printemps au 14 juin', '2027-03-01 00:00', '2027-06-15 00:00', true, Precision::Season, 'Du 1er mars au 14 juin 2027 ?'];
        yield 'fr de la semaine prochaine à vendredi' => ['fr', Preference::Future, '2026-11-12 15:30', 'de la semaine prochaine à vendredi', '2026-11-16 00:00', '2026-11-21 00:00', true, Precision::Week, 'Du 16 au 20 novembre ?'];
        yield "fr dans 2 jours jusqu'au 20 novembre" => ['fr', Preference::Future, '2026-11-12 15:30', "dans 2 jours jusqu'au 20 novembre", '2026-11-14 00:00', '2026-11-21 00:00', true, Precision::Day, 'Du 14 au 20 novembre ?'];
        yield 'fr du 2025-01-01 à maintenant' => ['fr', Preference::Future, '2026-11-12 15:30', 'du 2025-01-01 à maintenant', '2025-01-01 00:00', '2026-11-12 15:30', true, Precision::Minute, 'Du mercredi 1er janvier 2025, minuit, au jeudi 12 novembre 2026, 15 h 30 ?'];
        yield 'fr 2025-01-01 - dans 3 jours' => ['fr', Preference::Future, '2026-11-12 15:30', '2025-01-01 - dans 3 jours', '2025-01-01 00:00', '2026-11-16 00:00', true, Precision::Day, 'Du 1er janvier 2025 au 15 novembre 2026 ?'];
        yield 'fr du 2027-01-04 à ce vendredi' => ['fr', Preference::Future, '2026-11-12 15:30', 'du 2027-01-04 à ce vendredi', '2027-01-04 00:00', '2027-01-09 00:00', true, Precision::Day, 'Du 4 au 8 janvier 2027 ?'];
        yield 'fr du 2025-01-01 à vendredi dernier' => ['fr', Preference::Future, '2026-11-12 15:30', 'du 2025-01-01 à vendredi dernier', '2025-01-01 00:00', '2026-11-07 00:00', true, Precision::Day, 'Du 1er janvier 2025 au 6 novembre 2026 ?'];
        yield 'fr la semaine du 28 décembre' => ['fr', Preference::Future, '2026-11-12 15:30', 'la semaine du 28 décembre', '2026-12-28 00:00', '2027-01-04 00:00', false, Precision::Week, 'La semaine du lundi 28 décembre 2026 ?'];
        yield 'fr la semaine prochaine (Future, 2022-12-20 12:00)' => ['fr', Preference::Future, '2022-12-20 12:00', 'la semaine prochaine', '2022-12-26 00:00', '2023-01-02 00:00', false, Precision::Week, 'La semaine du lundi 26 décembre 2022 ?'];
        yield 'fr 12 novembre (Past, 2026-11-12 15:30)' => ['fr', Preference::Past, '2026-11-12 15:30', '12 novembre', '2026-11-12 00:00', '2026-11-13 00:00', false, Precision::Day, 'Jeudi 12 novembre ?'];
        yield 'en tues' => ['en', Preference::Future, '2026-11-12 15:30', 'tues', '2026-11-17 00:00', '2026-11-18 00:00', false, Precision::Day, 'Tuesday, November 17?'];
        yield 'en thur' => ['en', Preference::Future, '2026-11-12 15:30', 'thur', '2026-11-12 00:00', '2026-11-13 00:00', false, Precision::Day, 'Thursday, November 12?'];
        yield 'en thurs' => ['en', Preference::Future, '2026-11-12 15:30', 'thurs', '2026-11-12 00:00', '2026-11-13 00:00', false, Precision::Day, 'Thursday, November 12?'];
        yield 'fr de 16 h à novembre 2027' => ['fr', Preference::Future, '2026-11-12 15:30', 'de 16 h à novembre 2027', '2026-11-12 16:00', '2027-12-01 00:00', true, Precision::Minute, 'Du jeudi 12 novembre 2026, 16 h 00, au mardi 30 novembre 2027, minuit ?'];
    }

    #[DataProvider('refused')]
    public function testItRefusesOnTheEdge(string $language, Preference $preference, string $reference, string $text, Problem $problem, string $fragment): void
    {
        try {
            new DateReader()->read($text, $this->context($language, $preference, $reference));
            self::fail(\sprintf('"%s" was read.', $text));
        } catch (UnreadableDate $unreadableDate) {
            self::assertSame([$problem, $fragment], [$unreadableDate->problem, $unreadableDate->fragment]);
        }
    }

    /**
     * @return iterable<string, array{string, Preference, string, string, Problem, string}>
     */
    public static function refused(): iterable
    {
        yield 'fr la semaine prochaine le 14 novembre' => ['fr', Preference::Future, '2026-11-12 15:30', 'la semaine prochaine le 14 novembre', Problem::Contradiction, ''];
        yield 'fr la semaine prochaine 2026-11-14' => ['fr', Preference::Future, '2026-11-12 15:30', 'la semaine prochaine 2026-11-14', Problem::Contradiction, ''];
        yield 'fr la semaine prochaine vendredi' => ['fr', Preference::Future, '2026-11-12 15:30', 'la semaine prochaine vendredi', Problem::Contradiction, ''];
        yield 'fr au printemps à 19 h' => ['fr', Preference::Future, '2026-11-12 15:30', 'au printemps à 19 h', Problem::TimeWithoutDay, ''];
        yield "fr l'été 2027 à 19 h" => ['fr', Preference::Future, '2026-11-12 15:30', "l'été 2027 à 19 h", Problem::TimeWithoutDay, ''];
        yield 'fr 2027 à 19 h' => ['fr', Preference::Future, '2026-11-12 15:30', '2027 à 19 h', Problem::TimeWithoutDay, ''];
        yield 'fr la semaine du 2027' => ['fr', Preference::Future, '2026-11-12 15:30', 'la semaine du 2027', Problem::Contradiction, ''];
        yield 'fr semaine du 14 novembre à 19 h' => ['fr', Preference::Future, '2026-11-12 15:30', 'semaine du 14 novembre à 19 h', Problem::TimeWithoutDay, ''];
        yield 'fr 0999-12-31' => ['fr', Preference::Future, '2026-11-12 15:30', '0999-12-31', Problem::OutOfRange, ''];
        yield 'fr 9999-12-31' => ['fr', Preference::Future, '2026-11-12 15:30', '9999-12-31', Problem::OutOfRange, ''];
        yield 'fr demain 2026-11-14' => ['fr', Preference::Future, '2026-11-12 15:30', 'demain 2026-11-14', Problem::Contradiction, ''];
        yield 'fr ce matin à 5 h 59' => ['fr', Preference::Future, '2026-11-12 15:30', 'ce matin à 5 h 59', Problem::Contradiction, ''];
        yield 'fr ce matin à 12 h' => ['fr', Preference::Future, '2026-11-12 15:30', 'ce matin à 12 h', Problem::Contradiction, ''];
        yield 'fr du 2026-11-14 au 2026-11-13' => ['fr', Preference::Future, '2026-11-12 15:30', 'du 2026-11-14 au 2026-11-13', Problem::EndBeforeStart, ''];
        yield 'fr à 24' => ['fr', Preference::Future, '2026-11-12 15:30', 'à 24', Problem::NoSuchTime, '24'];
        yield 'fr novembre 2027 2028' => ['fr', Preference::Future, '2026-11-12 15:30', 'novembre 2027 2028', Problem::Contradiction, '2028'];
        yield 'fr matin soir' => ['fr', Preference::Future, '2026-11-12 15:30', 'matin soir', Problem::Contradiction, 'soir'];
        yield 'fr début novembre fin novembre' => ['fr', Preference::Future, '2026-11-12 15:30', 'début novembre fin novembre', Problem::Contradiction, 'fin'];
        yield 'fr dans 3 jours dans 2 jours' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans 3 jours dans 2 jours', Problem::Contradiction, 'jours'];
        yield 'fr demain ce matin' => ['fr', Preference::Future, '2026-11-12 15:30', 'demain ce matin', Problem::Contradiction, 'ce'];
        yield 'fr la semaine prochaine le mois prochain' => ['fr', Preference::Future, '2026-11-12 15:30', 'la semaine prochaine le mois prochain', Problem::Contradiction, 'mois'];
        yield 'fr la semaine prochaine demain' => ['fr', Preference::Future, '2026-11-12 15:30', 'la semaine prochaine demain', Problem::Contradiction, ''];
        yield 'fr fin de semaine demain' => ['fr', Preference::Future, '2026-11-12 15:30', 'fin de semaine demain', Problem::Contradiction, ''];
        yield 'fr la fin de semaine demain' => ['fr', Preference::Future, '2026-11-12 15:30', 'la fin de semaine demain', Problem::Contradiction, ''];
        yield 'fr 24:00' => ['fr', Preference::Future, '2026-11-12 15:30', '24:00', Problem::NoSuchTime, '24:00'];
        yield 'fr 12:60' => ['fr', Preference::Future, '2026-11-12 15:30', '12:60', Problem::NoSuchTime, '12:60'];
        yield "fr qu'demain" => ['fr', Preference::Future, '2026-11-12 15:30', "qu'demain", Problem::UnknownWord, "qu'"];
        yield 'en next week tomorrow' => ['en', Preference::Future, '2026-11-12 15:30', 'next week tomorrow', Problem::Contradiction, ''];
        yield 'en the 32nd' => ['en', Preference::Future, '2026-11-12 15:30', 'the 32nd', Problem::NoSuchDate, '32nd'];
        yield 'en the weekend tomorrow' => ['en', Preference::Future, '2026-11-12 15:30', 'the weekend tomorrow', Problem::Contradiction, ''];
        yield 'en this afternoon at 5 pm' => ['en', Preference::Future, '2026-11-12 15:30', 'this afternoon at 5 pm', Problem::Contradiction, ''];
        yield 'fr le 30 février' => ['fr', Preference::Future, '2026-11-12 15:30', 'le 30 février', Problem::NoSuchDate, '02-30'];
        yield 'fr du 2027-01-04 à la semaine prochaine' => ['fr', Preference::Future, '2026-11-12 15:30', 'du 2027-01-04 à la semaine prochaine', Problem::EndBeforeStart, ''];
        yield 'fr vendredi de samedi à dimanche' => ['fr', Preference::Future, '2026-11-12 15:30', 'vendredi de samedi à dimanche', Problem::Contradiction, 'a'];
        yield 'fr dans 2 jours de dans 3 jours à 17 h' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans 2 jours de dans 3 jours à 17 h', Problem::Contradiction, 'a'];
        yield 'fr samedi de 13 h à dimanche 17 h' => ['fr', Preference::Future, '2026-11-12 15:30', 'samedi de 13 h à dimanche 17 h', Problem::Contradiction, 'a'];
        yield 'fr dans 2 week-end' => ['fr', Preference::Future, '2026-11-12 15:30', 'dans 2 week-end', Problem::Misplaced, 'week-end'];
        yield 'en 2 weekend ago' => ['en', Preference::Future, '2026-11-12 15:30', '2 weekend ago', Problem::Misplaced, 'weekend'];
        yield 'fr 200 characters' => ['fr', Preference::Future, '2026-11-12 15:30', str_repeat('é', 200), Problem::UnknownWord, str_repeat('e', 200)];
    }

    public function testTheTextKeptIsTrimmed(): void
    {
        $reader = new DateReader();

        self::assertSame('demain', $reader->read(' demain ', Context::of())->text);
        self::assertSame('de 13 h à 17 h', $reader->read(" de 13 h à 17 h\n", Context::of())->text);
    }

    private function context(string $language, Preference $preference, string $reference): ReadingContext
    {
        $timezone = new DateTimeZone(Context::TIMEZONE);

        return new ReadingContext(new DateTimeImmutable($reference, $timezone), $timezone, $language, $preference);
    }
}
