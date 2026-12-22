<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Tests\Unit;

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
final class DateReaderTest extends TestCase
{
    #[DataProvider('french')]
    public function testItReadsFrench(string $text, string $start, string $end, bool $isInterval, Precision $precision, string $question): void
    {
        $this->assertReads($text, Context::of(), $start, $end, $isInterval, $precision, $question);
    }

    /**
     * @return iterable<string, array{string, string, string, bool, Precision, string}>
     */
    public static function french(): iterable
    {
        yield 'jeudi prochain 19 h' => ['jeudi prochain 19 h', '2026-11-19 19:00', '2026-11-19 19:01', false, Precision::Minute, 'Jeudi 19 novembre, 19 h 00 ?'];
        yield 'jeudi prochain à 19 h 30' => ['jeudi prochain à 19 h 30', '2026-11-19 19:30', '2026-11-19 19:31', false, Precision::Minute, 'Jeudi 19 novembre, 19 h 30 ?'];
        yield 'Jeudi Prochain 19H' => ['Jeudi Prochain 19H', '2026-11-19 19:00', '2026-11-19 19:01', false, Precision::Minute, 'Jeudi 19 novembre, 19 h 00 ?'];
        yield 'samedi 14 novembre à 19 h' => ['samedi 14 novembre à 19 h', '2026-11-14 19:00', '2026-11-14 19:01', false, Precision::Minute, 'Samedi 14 novembre, 19 h 00 ?'];
        yield 'demain midi' => ['demain midi', '2026-11-13 12:00', '2026-11-13 12:01', false, Precision::Minute, 'Vendredi 13 novembre, 12 h 00 ?'];
        yield 'ce soir' => ['ce soir', '2026-11-12 17:00', '2026-11-13 00:00', false, Precision::PartOfDay, 'Jeudi 12 novembre, de 17 h 00 à minuit ?'];
        yield 'ce matin' => ['ce matin', '2026-11-12 06:00', '2026-11-12 12:00', false, Precision::PartOfDay, 'Jeudi 12 novembre, de 6 h 00 à 12 h 00 ?'];
        yield 'demain soir' => ['demain soir', '2026-11-13 17:00', '2026-11-14 00:00', false, Precision::PartOfDay, 'Vendredi 13 novembre, de 17 h 00 à minuit ?'];
        yield 'après-demain matin' => ['après-demain matin', '2026-11-14 06:00', '2026-11-14 12:00', false, Precision::PartOfDay, 'Samedi 14 novembre, de 6 h 00 à 12 h 00 ?'];
        yield 'demain matin à 9 h' => ['demain matin à 9 h', '2026-11-13 09:00', '2026-11-13 09:01', false, Precision::Minute, 'Vendredi 13 novembre, 9 h 00 ?'];
        yield 'ce soir à 20 h' => ['ce soir à 20 h', '2026-11-12 20:00', '2026-11-12 20:01', false, Precision::Minute, 'Jeudi 12 novembre, 20 h 00 ?'];
        yield 'la semaine prochaine' => ['la semaine prochaine', '2026-11-16 00:00', '2026-11-23 00:00', false, Precision::Week, 'La semaine du lundi 16 novembre ?'];
        yield 'cette semaine' => ['cette semaine', '2026-11-09 00:00', '2026-11-16 00:00', false, Precision::Week, 'La semaine du lundi 9 novembre ?'];
        yield 'la semaine dernière' => ['la semaine dernière', '2026-11-02 00:00', '2026-11-09 00:00', false, Precision::Week, 'La semaine du lundi 2 novembre ?'];
        yield 'la semaine du 16 novembre' => ['la semaine du 16 novembre', '2026-11-16 00:00', '2026-11-23 00:00', false, Precision::Week, 'La semaine du lundi 16 novembre ?'];
        yield 'dans deux semaines' => ['dans deux semaines', '2026-11-26 00:00', '2026-11-27 00:00', false, Precision::Day, 'Jeudi 26 novembre ?'];
        yield 'dans 3 semaines à 19 h' => ['dans 3 semaines à 19 h', '2026-12-03 19:00', '2026-12-03 19:01', false, Precision::Minute, 'Jeudi 3 décembre, 19 h 00 ?'];
        yield 'il y a trois jours' => ['il y a trois jours', '2026-11-09 00:00', '2026-11-10 00:00', false, Precision::Day, 'Lundi 9 novembre ?'];
        yield 'il y a 2 semaines' => ['il y a 2 semaines', '2026-10-29 00:00', '2026-10-30 00:00', false, Precision::Day, 'Jeudi 29 octobre ?'];
        yield 'dans une heure' => ['dans une heure', '2026-11-12 16:30', '2026-11-12 16:31', false, Precision::Minute, 'Jeudi 12 novembre, 16 h 30 ?'];
        yield 'dans 30 minutes' => ['dans 30 minutes', '2026-11-12 16:00', '2026-11-12 16:01', false, Precision::Minute, 'Jeudi 12 novembre, 16 h 00 ?'];
        yield 'dans 3 heures' => ['dans 3 heures', '2026-11-12 18:30', '2026-11-12 18:31', false, Precision::Minute, 'Jeudi 12 novembre, 18 h 30 ?'];
        yield 'dans un mois' => ['dans un mois', '2026-12-12 00:00', '2026-12-13 00:00', false, Precision::Day, 'Samedi 12 décembre ?'];
        yield 'dans 2 mois' => ['dans 2 mois', '2027-01-12 00:00', '2027-01-13 00:00', false, Precision::Day, 'Mardi 12 janvier 2027 ?'];
        yield 'dans un an' => ['dans un an', '2027-11-12 00:00', '2027-11-13 00:00', false, Precision::Day, 'Vendredi 12 novembre 2027 ?'];
        yield 'il y a un an' => ['il y a un an', '2025-11-12 00:00', '2025-11-13 00:00', false, Precision::Day, 'Mercredi 12 novembre 2025 ?'];
        yield 'dans 3 jours à 19 h' => ['dans 3 jours à 19 h', '2026-11-15 19:00', '2026-11-15 19:01', false, Precision::Minute, 'Dimanche 15 novembre, 19 h 00 ?'];
        yield 'maintenant' => ['maintenant', '2026-11-12 15:30', '2026-11-12 15:31', false, Precision::Minute, 'Jeudi 12 novembre, 15 h 30 ?'];
        yield "aujourd'hui" => ["aujourd'hui", '2026-11-12 00:00', '2026-11-13 00:00', false, Precision::Day, 'Jeudi 12 novembre ?'];
        yield 'hier' => ['hier', '2026-11-11 00:00', '2026-11-12 00:00', false, Precision::Day, 'Mercredi 11 novembre ?'];
        yield 'avant-hier' => ['avant-hier', '2026-11-10 00:00', '2026-11-11 00:00', false, Precision::Day, 'Mardi 10 novembre ?'];
        yield 'jeudi' => ['jeudi', '2026-11-12 00:00', '2026-11-13 00:00', false, Precision::Day, 'Jeudi 12 novembre ?'];
        yield 'ce jeudi' => ['ce jeudi', '2026-11-12 00:00', '2026-11-13 00:00', false, Precision::Day, 'Jeudi 12 novembre ?'];
        yield 'jeudi dernier' => ['jeudi dernier', '2026-11-05 00:00', '2026-11-06 00:00', false, Precision::Day, 'Jeudi 5 novembre ?'];
        yield 'lundi passé' => ['lundi passé', '2026-11-09 00:00', '2026-11-10 00:00', false, Precision::Day, 'Lundi 9 novembre ?'];
        yield 'demain vendredi' => ['demain vendredi', '2026-11-13 00:00', '2026-11-14 00:00', false, Precision::Day, 'Vendredi 13 novembre ?'];
        yield 'le 20' => ['le 20', '2026-11-20 00:00', '2026-11-21 00:00', false, Precision::Day, 'Vendredi 20 novembre ?'];
        yield 'le 10' => ['le 10', '2026-12-10 00:00', '2026-12-11 00:00', false, Precision::Day, 'Jeudi 10 décembre ?'];
        yield '31' => ['31', '2026-12-31 00:00', '2027-01-01 00:00', false, Precision::Day, 'Jeudi 31 décembre ?'];
        yield 'le 1er mars' => ['le 1er mars', '2027-03-01 00:00', '2027-03-02 00:00', false, Precision::Day, 'Lundi 1er mars 2027 ?'];
        yield 'premier mars' => ['premier mars', '2027-03-01 00:00', '2027-03-02 00:00', false, Precision::Day, 'Lundi 1er mars 2027 ?'];
        yield 'mars' => ['mars', '2027-03-01 00:00', '2027-04-01 00:00', false, Precision::Month, 'Mars 2027 ?'];
        yield 'mars 9999' => ['mars 9999', '9999-03-01 00:00', '9999-04-01 00:00', false, Precision::Month, 'Mars 9999 ?'];
        yield 'novembre 2027' => ['novembre 2027', '2027-11-01 00:00', '2027-12-01 00:00', false, Precision::Month, 'Novembre 2027 ?'];
        yield '14 novembre 2027 à 19 h' => ['14 novembre 2027 à 19 h', '2027-11-14 19:00', '2027-11-14 19:01', false, Precision::Minute, 'Dimanche 14 novembre 2027, 19 h 00 ?'];
        yield '2027' => ['2027', '2027-01-01 00:00', '2028-01-01 00:00', false, Precision::Year, "L'année 2027 ?"];
        yield '2026-12-25 18h' => ['2026-12-25 18h', '2026-12-25 18:00', '2026-12-25 18:01', false, Precision::Minute, 'Vendredi 25 décembre, 18 h 00 ?'];
        yield '29 février' => ['29 février', '2028-02-29 00:00', '2028-03-01 00:00', false, Precision::Day, 'Mardi 29 février 2028 ?'];
        yield 'le mois dernier' => ['le mois dernier', '2026-10-01 00:00', '2026-11-01 00:00', false, Precision::Month, 'Octobre 2026 ?'];
        yield 'ce mois-ci' => ['ce mois-ci', '2026-11-01 00:00', '2026-12-01 00:00', false, Precision::Month, 'Novembre 2026 ?'];
        yield 'le mois prochain' => ['le mois prochain', '2026-12-01 00:00', '2027-01-01 00:00', false, Precision::Month, 'Décembre 2026 ?'];
        yield "l'année dernière" => ["l'année dernière", '2025-01-01 00:00', '2026-01-01 00:00', false, Precision::Year, "L'année 2025 ?"];
        yield 'cette année' => ['cette année', '2026-01-01 00:00', '2027-01-01 00:00', false, Precision::Year, "L'année 2026 ?"];
        yield "l'an prochain" => ["l'an prochain", '2027-01-01 00:00', '2028-01-01 00:00', false, Precision::Year, "L'année 2027 ?"];
        yield 'au printemps' => ['au printemps', '2027-03-01 00:00', '2027-06-01 00:00', false, Precision::Season, 'Printemps 2027 ?'];
        yield "l'été 2027" => ["l'été 2027", '2027-06-01 00:00', '2027-09-01 00:00', false, Precision::Season, 'Été 2027 ?'];
        yield 'été' => ['été', '2027-06-01 00:00', '2027-09-01 00:00', false, Precision::Season, 'Été 2027 ?'];
        yield 'automne' => ['automne', '2026-09-01 00:00', '2026-12-01 00:00', false, Precision::Season, 'Automne 2026 ?'];
        yield 'hiver' => ['hiver', '2026-12-01 00:00', '2027-03-01 00:00', false, Precision::Season, 'Hiver 2026-2027 ?'];
        yield 'hiver 2027' => ['hiver 2027', '2026-12-01 00:00', '2027-03-01 00:00', false, Precision::Season, 'Hiver 2026-2027 ?'];
        yield 'fin novembre' => ['fin novembre', '2026-11-21 00:00', '2026-12-01 00:00', false, Precision::Days, 'Du 21 au 30 novembre ?'];
        yield 'début décembre' => ['début décembre', '2026-12-01 00:00', '2026-12-11 00:00', false, Precision::Days, 'Du 1er au 10 décembre ?'];
        yield 'mi-mars' => ['mi-mars', '2027-03-11 00:00', '2027-03-21 00:00', false, Precision::Days, 'Du 11 au 20 mars 2027 ?'];
        yield 'à la mi-mars' => ['à la mi-mars', '2027-03-11 00:00', '2027-03-21 00:00', false, Precision::Days, 'Du 11 au 20 mars 2027 ?'];
        yield 'au milieu de mars' => ['au milieu de mars', '2027-03-11 00:00', '2027-03-21 00:00', false, Precision::Days, 'Du 11 au 20 mars 2027 ?'];
        yield 'en fin de semaine' => ['en fin de semaine', '2026-11-14 00:00', '2026-11-16 00:00', false, Precision::Days, 'Du 14 au 15 novembre ?'];
        yield 'la fin de semaine prochaine' => ['la fin de semaine prochaine', '2026-11-21 00:00', '2026-11-23 00:00', false, Precision::Days, 'Du 21 au 22 novembre ?'];
        yield 'le week-end dernier' => ['le week-end dernier', '2026-11-07 00:00', '2026-11-09 00:00', false, Precision::Days, 'Du 7 au 8 novembre ?'];
        yield 'midi' => ['midi', '2026-11-13 12:00', '2026-11-13 12:01', false, Precision::Minute, 'Vendredi 13 novembre, 12 h 00 ?'];
        yield 'minuit' => ['minuit', '2026-11-13 00:00', '2026-11-13 00:01', false, Precision::Minute, 'Vendredi 13 novembre, minuit ?'];
        yield 'à 7' => ['à 7', '2026-11-13 07:00', '2026-11-13 07:01', false, Precision::Minute, 'Vendredi 13 novembre, 7 h 00 ?'];
        yield 'vers 19 h' => ['vers 19 h', '2026-11-12 19:00', '2026-11-12 19:01', false, Precision::Minute, 'Jeudi 12 novembre, 19 h 00 ?'];
        yield '19 heures' => ['19 heures', '2026-11-12 19:00', '2026-11-12 19:01', false, Precision::Minute, 'Jeudi 12 novembre, 19 h 00 ?'];
        yield 'samedi à' => ['samedi à', '2026-11-14 00:00', '2026-11-15 00:00', false, Precision::Day, 'Samedi 14 novembre ?'];
        yield 'samedi de 13 h à 17 h' => ['samedi de 13 h à 17 h', '2026-11-14 13:00', '2026-11-14 17:00', true, Precision::Minute, 'Samedi 14 novembre, de 13 h 00 à 17 h 00 ?'];
        yield 'entre 13 h et 17 h' => ['entre 13 h et 17 h', '2026-11-13 13:00', '2026-11-13 17:00', true, Precision::Minute, 'Vendredi 13 novembre, de 13 h 00 à 17 h 00 ?'];
        yield 'de 22 h à 2 h' => ['de 22 h à 2 h', '2026-11-12 22:00', '2026-11-13 02:00', true, Precision::Minute, 'Du jeudi 12 novembre, 22 h 00, au vendredi 13 novembre, 2 h 00 ?'];
        yield 'samedi de 22 h à 2 h' => ['samedi de 22 h à 2 h', '2026-11-14 22:00', '2026-11-15 02:00', true, Precision::Minute, 'Du samedi 14 novembre, 22 h 00, au dimanche 15 novembre, 2 h 00 ?'];
        yield 'de samedi 22 h à dimanche' => ['de samedi 22 h à dimanche', '2026-11-14 22:00', '2026-11-16 00:00', true, Precision::Minute, 'Du samedi 14 novembre, 22 h 00, au dimanche 15 novembre, minuit ?'];
        yield 'du 14 au 16 novembre' => ['du 14 au 16 novembre', '2026-11-14 00:00', '2026-11-17 00:00', true, Precision::Day, 'Du 14 au 16 novembre ?'];
        yield 'du 14-16 novembre' => ['du 14-16 novembre', '2026-11-14 00:00', '2026-11-17 00:00', true, Precision::Day, 'Du 14 au 16 novembre ?'];
        yield '14-16 novembre' => ['14-16 novembre', '2026-11-14 00:00', '2026-11-17 00:00', true, Precision::Day, 'Du 14 au 16 novembre ?'];
        yield 'du 14 jusqu’au 16 novembre' => ['du 14 jusqu’au 16 novembre', '2026-11-14 00:00', '2026-11-17 00:00', true, Precision::Day, 'Du 14 au 16 novembre ?'];
        yield 'du 30 novembre au 2 décembre' => ['du 30 novembre au 2 décembre', '2026-11-30 00:00', '2026-12-03 00:00', true, Precision::Day, 'Du 30 novembre au 2 décembre ?'];
        yield 'du 30 décembre au 2 janvier 2027' => ['du 30 décembre au 2 janvier 2027', '2026-12-30 00:00', '2027-01-03 00:00', true, Precision::Day, 'Du 30 décembre 2026 au 2 janvier 2027 ?'];
        yield 'du lundi au vendredi' => ['du lundi au vendredi', '2026-11-16 00:00', '2026-11-21 00:00', true, Precision::Day, 'Du 16 au 20 novembre ?'];
        yield 'de mars à mai' => ['de mars à mai', '2027-03-01 00:00', '2027-06-01 00:00', true, Precision::Month, 'Du 1er mars au 31 mai 2027 ?'];
        yield 'du printemps à l’été' => ['du printemps à l’été', '2027-03-01 00:00', '2027-09-01 00:00', true, Precision::Season, 'Du 1er mars au 31 août 2027 ?'];
        yield 'de demain à demain' => ['de demain à demain', '2026-11-13 00:00', '2026-11-14 00:00', true, Precision::Day, 'Vendredi 13 novembre ?'];
        yield 'demain 19:30' => ['demain 19:30', '2026-11-13 19:30', '2026-11-13 19:31', false, Precision::Minute, 'Vendredi 13 novembre, 19 h 30 ?'];
        yield 'le 1re mars' => ['le 1re mars', '2027-03-01 00:00', '2027-03-02 00:00', false, Precision::Day, 'Lundi 1er mars 2027 ?'];
        yield 'le 2e' => ['le 2e', '2026-12-02 00:00', '2026-12-03 00:00', false, Precision::Day, 'Mercredi 2 décembre ?'];
        yield 'après—demain' => ['après—demain', '2026-11-14 00:00', '2026-11-15 00:00', false, Precision::Day, 'Samedi 14 novembre ?'];
        yield 'mi–mars' => ['mi–mars', '2027-03-11 00:00', '2027-03-21 00:00', false, Precision::Days, 'Du 11 au 20 mars 2027 ?'];
        yield 'demain 19 h' => ['demain 19 h', '2026-11-13 19:00', '2026-11-13 19:01', false, Precision::Minute, 'Vendredi 13 novembre, 19 h 00 ?'];
        yield '(demain), 20h.' => ['(demain), 20h.', '2026-11-13 20:00', '2026-11-13 20:01', false, Precision::Minute, 'Vendredi 13 novembre, 20 h 00 ?'];
        yield 'du 30 novembre au 2 décembre 2027' => ['du 30 novembre au 2 décembre 2027', '2027-11-30 00:00', '2027-12-03 00:00', true, Precision::Day, 'Du 30 novembre au 2 décembre 2027 ?'];
        yield 'la semaine du 15 novembre 2027' => ['la semaine du 15 novembre 2027', '2027-11-15 00:00', '2027-11-22 00:00', false, Precision::Week, 'La semaine du lundi 15 novembre 2027 ?'];
        yield 'dimanche 14 novembre 2027 au soir' => ['dimanche 14 novembre 2027 au soir', '2027-11-14 17:00', '2027-11-15 00:00', false, Precision::PartOfDay, 'Dimanche 14 novembre 2027, de 17 h 00 à minuit ?'];
        yield 'fin décembre' => ['fin décembre', '2026-12-21 00:00', '2027-01-01 00:00', false, Precision::Days, 'Du 21 au 31 décembre ?'];
        yield 'le 1ere janvier' => ['le 1ere janvier', '2027-01-01 00:00', '2027-01-02 00:00', false, Precision::Day, 'Vendredi 1er janvier 2027 ?'];
        yield 'dans sept jours' => ['dans sept jours', '2026-11-19 00:00', '2026-11-20 00:00', false, Precision::Day, 'Jeudi 19 novembre ?'];
        yield 'déc' => ['déc', '2026-12-01 00:00', '2027-01-01 00:00', false, Precision::Month, 'Décembre 2026 ?'];
        yield 'le 3 févr' => ['le 3 févr', '2027-02-03 00:00', '2027-02-04 00:00', false, Precision::Day, 'Mercredi 3 février 2027 ?'];
        yield 'jeudi à 19 h 30' => ['jeudi à 19 h 30', '2026-11-12 19:30', '2026-11-12 19:31', false, Precision::Minute, 'Jeudi 12 novembre, 19 h 30 ?'];
        yield 'samedi  14   novembre' => ['samedi  14   novembre', '2026-11-14 00:00', '2026-11-15 00:00', false, Precision::Day, 'Samedi 14 novembre ?'];
        yield 'le 14 novembre, 2027' => ['le 14 novembre, 2027', '2027-11-14 00:00', '2027-11-15 00:00', false, Precision::Day, 'Dimanche 14 novembre 2027 ?'];
        yield 'narrow no-break space' => ["demain 19\u{202F}h", '2026-11-13 19:00', '2026-11-13 19:01', false, Precision::Minute, 'Vendredi 13 novembre, 19 h 00 ?'];
    }

    #[DataProvider('english')]
    public function testItReadsEnglish(string $text, string $start, string $end, bool $isInterval, Precision $precision, string $question): void
    {
        $this->assertReads($text, Context::of('en-CA'), $start, $end, $isInterval, $precision, $question);
    }

    /**
     * @return iterable<string, array{string, string, string, bool, Precision, string}>
     */
    public static function english(): iterable
    {
        yield 'next Thursday at 7 pm' => ['next Thursday at 7 pm', '2026-11-19 19:00', '2026-11-19 19:01', false, Precision::Minute, 'Thursday, November 19, 7:00 PM?'];
        yield 'November 14th at 7:30pm' => ['November 14th at 7:30pm', '2026-11-14 19:30', '2026-11-14 19:31', false, Precision::Minute, 'Saturday, November 14, 7:30 PM?'];
        yield 'Saturday, November 14, 2026, at 7 a.m.' => ['Saturday, November 14, 2026, at 7 a.m.', '2026-11-14 07:00', '2026-11-14 07:01', false, Precision::Minute, 'Saturday, November 14, 7:00 AM?'];
        yield 'Nov 14' => ['Nov 14', '2026-11-14 00:00', '2026-11-15 00:00', false, Precision::Day, 'Saturday, November 14?'];
        yield 'sept 9' => ['sept 9', '2027-09-09 00:00', '2027-09-10 00:00', false, Precision::Day, 'Thursday, September 9, 2027?'];
        yield 'the 14th of March' => ['the 14th of March', '2027-03-14 00:00', '2027-03-15 00:00', false, Precision::Day, 'Sunday, March 14, 2027?'];
        yield 'the first of May' => ['the first of May', '2027-05-01 00:00', '2027-05-02 00:00', false, Precision::Day, 'Saturday, May 1, 2027?'];
        yield 'around 7 pm' => ['around 7 pm', '2026-11-12 19:00', '2026-11-12 19:01', false, Precision::Minute, 'Thursday, November 12, 7:00 PM?'];
        yield "7 o'clock" => ["7 o'clock", '2026-11-13 07:00', '2026-11-13 07:01', false, Precision::Minute, 'Friday, November 13, 7:00 AM?'];
        yield '12 am' => ['12 am', '2026-11-13 00:00', '2026-11-13 00:01', false, Precision::Minute, 'Friday, November 13, midnight?'];
        yield '12 pm' => ['12 pm', '2026-11-13 12:00', '2026-11-13 12:01', false, Precision::Minute, 'Friday, November 13, 12:00 PM?'];
        yield 'midnight' => ['midnight', '2026-11-13 00:00', '2026-11-13 00:01', false, Precision::Minute, 'Friday, November 13, midnight?'];
        yield 'tomorrow at noon' => ['tomorrow at noon', '2026-11-13 12:00', '2026-11-13 12:01', false, Precision::Minute, 'Friday, November 13, 12:00 PM?'];
        yield 'this morning' => ['this morning', '2026-11-12 06:00', '2026-11-12 12:00', false, Precision::PartOfDay, 'Thursday, November 12, from 6:00 AM to 12:00 PM?'];
        yield 'tonight' => ['tonight', '2026-11-12 17:00', '2026-11-13 00:00', false, Precision::PartOfDay, 'Thursday, November 12, from 5:00 PM to midnight?'];
        yield 'in the evening' => ['in the evening', '2026-11-12 17:00', '2026-11-13 00:00', false, Precision::PartOfDay, 'Thursday, November 12, from 5:00 PM to midnight?'];
        yield 'next week' => ['next week', '2026-11-16 00:00', '2026-11-23 00:00', false, Precision::Week, 'The week of Monday, November 16?'];
        yield 'the week of November 16' => ['the week of November 16', '2026-11-16 00:00', '2026-11-23 00:00', false, Precision::Week, 'The week of Monday, November 16?'];
        yield 'in 2 weeks' => ['in 2 weeks', '2026-11-26 00:00', '2026-11-27 00:00', false, Precision::Day, 'Thursday, November 26?'];
        yield '3 days ago' => ['3 days ago', '2026-11-09 00:00', '2026-11-10 00:00', false, Precision::Day, 'Monday, November 9?'];
        yield 'a week ago' => ['a week ago', '2026-11-05 00:00', '2026-11-06 00:00', false, Precision::Day, 'Thursday, November 5?'];
        yield '2 hours ago' => ['2 hours ago', '2026-11-12 13:30', '2026-11-12 13:31', false, Precision::Minute, 'Thursday, November 12, 1:30 PM?'];
        yield 'the day after tomorrow' => ['the day after tomorrow', '2026-11-14 00:00', '2026-11-15 00:00', false, Precision::Day, 'Saturday, November 14?'];
        yield 'last Friday' => ['last Friday', '2026-11-06 00:00', '2026-11-07 00:00', false, Precision::Day, 'Friday, November 6?'];
        yield 'last month' => ['last month', '2026-10-01 00:00', '2026-11-01 00:00', false, Precision::Month, 'October 2026?'];
        yield 'next year' => ['next year', '2027-01-01 00:00', '2028-01-01 00:00', false, Precision::Year, '2027?'];
        yield 'November 2027' => ['November 2027', '2027-11-01 00:00', '2027-12-01 00:00', false, Precision::Month, 'November 2027?'];
        yield 'in spring' => ['in spring', '2027-03-01 00:00', '2027-06-01 00:00', false, Precision::Season, 'Spring 2027?'];
        yield 'winter' => ['winter', '2026-12-01 00:00', '2027-03-01 00:00', false, Precision::Season, 'Winter 2026–2027?'];
        yield 'fall 2027' => ['fall 2027', '2027-09-01 00:00', '2027-12-01 00:00', false, Precision::Season, 'Autumn 2027?'];
        yield 'mid-March' => ['mid-March', '2027-03-11 00:00', '2027-03-21 00:00', false, Precision::Days, 'March 11 to 20, 2027?'];
        yield 'early April' => ['early April', '2027-04-01 00:00', '2027-04-11 00:00', false, Precision::Days, 'April 1 to 10, 2027?'];
        yield 'the end of March' => ['the end of March', '2027-03-21 00:00', '2027-04-01 00:00', false, Precision::Days, 'March 21 to 31, 2027?'];
        yield 'this weekend' => ['this weekend', '2026-11-14 00:00', '2026-11-16 00:00', false, Precision::Days, 'November 14 to 15?'];
        yield 'Saturday from 1 pm to 5 pm' => ['Saturday from 1 pm to 5 pm', '2026-11-14 13:00', '2026-11-14 17:00', true, Precision::Minute, 'Saturday, November 14, from 1:00 PM to 5:00 PM?'];
        yield 'from Saturday 10 pm to Sunday 2 am' => ['from Saturday 10 pm to Sunday 2 am', '2026-11-14 22:00', '2026-11-15 02:00', true, Precision::Minute, 'From Saturday, November 14, 10:00 PM to Sunday, November 15, 2:00 AM?'];
        yield 'from Saturday 10 pm to Sunday' => ['from Saturday 10 pm to Sunday', '2026-11-14 22:00', '2026-11-16 00:00', true, Precision::Minute, 'From Saturday, November 14, 10:00 PM to Sunday, November 15, midnight?'];
        yield 'from November 14 to 16' => ['from November 14 to 16', '2026-11-14 00:00', '2026-11-17 00:00', true, Precision::Day, 'November 14 to 16?'];
        yield 'November 30 - December 2' => ['November 30 - December 2', '2026-11-30 00:00', '2026-12-03 00:00', true, Precision::Day, 'November 30 to December 2?'];
        yield 'December 30 to January 2' => ['December 30 to January 2', '2026-12-30 00:00', '2027-01-03 00:00', true, Precision::Day, 'December 30, 2026 to January 2, 2027?'];
        yield 'Monday until Friday' => ['Monday until Friday', '2026-11-16 00:00', '2026-11-21 00:00', true, Precision::Day, 'November 16 to 20?'];
        yield 'between 2027-01-04 and 2027-01-06' => ['between 2027-01-04 and 2027-01-06', '2027-01-04 00:00', '2027-01-07 00:00', true, Precision::Day, 'January 4 to 6, 2027?'];
        yield 'the 3rd' => ['the 3rd', '2026-12-03 00:00', '2026-12-04 00:00', false, Precision::Day, 'Thursday, December 3?'];
        yield 'the 22nd' => ['the 22nd', '2026-11-22 00:00', '2026-11-23 00:00', false, Precision::Day, 'Sunday, November 22?'];
        yield 'Nov 21st' => ['Nov 21st', '2026-11-21 00:00', '2026-11-22 00:00', false, Precision::Day, 'Saturday, November 21?'];
        yield 'from November 30, 2027 to December 2' => ['from November 30, 2027 to December 2', '2027-11-30 00:00', '2027-12-03 00:00', true, Precision::Day, 'November 30 to December 2, 2027?'];
        yield 'the week of November 15, 2027' => ['the week of November 15, 2027', '2027-11-15 00:00', '2027-11-22 00:00', false, Precision::Week, 'The week of Monday, November 15, 2027?'];
        yield 'Sunday, November 14, 2027 at 10 pm' => ['Sunday, November 14, 2027 at 10 pm', '2027-11-14 22:00', '2027-11-14 22:01', false, Precision::Minute, 'Sunday, November 14, 2027, 10:00 PM?'];
        yield 'from Sunday, November 14, 2027 at 10 pm to Monday 2 am' => ['from Sunday, November 14, 2027 at 10 pm to Monday 2 am', '2027-11-14 22:00', '2027-11-15 02:00', true, Precision::Minute, 'From Sunday, November 14, 2027, 10:00 PM to Monday, November 15, 2027, 2:00 AM?'];
        yield 'tomorrow at 7:30 p.m.' => ['tomorrow at 7:30 p.m.', '2026-11-13 19:30', '2026-11-13 19:31', false, Precision::Minute, 'Friday, November 13, 7:30 PM?'];
        yield 'tomorrow evening' => ['tomorrow evening', '2026-11-13 17:00', '2026-11-14 00:00', false, Precision::PartOfDay, 'Friday, November 13, from 5:00 PM to midnight?'];
        yield 'from 2027-12-30 to 2028-01-02' => ['from 2027-12-30 to 2028-01-02', '2027-12-30 00:00', '2028-01-03 00:00', true, Precision::Day, 'December 30, 2027 to January 2, 2028?'];
        yield 'in one hour' => ['in one hour', '2026-11-12 16:30', '2026-11-12 16:31', false, Precision::Minute, 'Thursday, November 12, 4:30 PM?'];
        yield 'twelve days ago' => ['twelve days ago', '2026-10-31 00:00', '2026-11-01 00:00', false, Precision::Day, 'Saturday, October 31?'];
    }

    #[DataProvider('past')]
    public function testAnIncompleteDateLeansToThePastWhenAsked(string $text, string $start, string $end, bool $isInterval, Precision $precision, string $question): void
    {
        $this->assertReads($text, Context::of(preference: Preference::Past), $start, $end, $isInterval, $precision, $question);
    }

    /**
     * @return iterable<string, array{string, string, string, bool, Precision, string}>
     */
    public static function past(): iterable
    {
        yield 'jeudi' => ['jeudi', '2026-11-12 00:00', '2026-11-13 00:00', false, Precision::Day, 'Jeudi 12 novembre ?'];
        yield 'samedi' => ['samedi', '2026-11-07 00:00', '2026-11-08 00:00', false, Precision::Day, 'Samedi 7 novembre ?'];
        yield '14 novembre' => ['14 novembre', '2025-11-14 00:00', '2025-11-15 00:00', false, Precision::Day, 'Vendredi 14 novembre 2025 ?'];
        yield 'mars' => ['mars', '2026-03-01 00:00', '2026-04-01 00:00', false, Precision::Month, 'Mars 2026 ?'];
        yield 'le 20' => ['le 20', '2026-10-20 00:00', '2026-10-21 00:00', false, Precision::Day, 'Mardi 20 octobre ?'];
        yield 'le 12' => ['le 12', '2026-11-12 00:00', '2026-11-13 00:00', false, Precision::Day, 'Jeudi 12 novembre ?'];
        yield '31' => ['31', '2026-10-31 00:00', '2026-11-01 00:00', false, Precision::Day, 'Samedi 31 octobre ?'];
        yield '29 février' => ['29 février', '2024-02-29 00:00', '2024-03-01 00:00', false, Precision::Day, 'Jeudi 29 février 2024 ?'];
        yield 'été' => ['été', '2026-06-01 00:00', '2026-09-01 00:00', false, Precision::Season, 'Été 2026 ?'];
        yield 'automne' => ['automne', '2026-09-01 00:00', '2026-12-01 00:00', false, Precision::Season, 'Automne 2026 ?'];
        yield 'hiver' => ['hiver', '2025-12-01 00:00', '2026-03-01 00:00', false, Precision::Season, 'Hiver 2025-2026 ?'];
        yield '19 h' => ['19 h', '2026-11-11 19:00', '2026-11-11 19:01', false, Precision::Minute, 'Mercredi 11 novembre, 19 h 00 ?'];
        yield '10 h' => ['10 h', '2026-11-12 10:00', '2026-11-12 10:01', false, Precision::Minute, 'Jeudi 12 novembre, 10 h 00 ?'];
        yield 'matin' => ['matin', '2026-11-12 06:00', '2026-11-12 12:00', false, Precision::PartOfDay, 'Jeudi 12 novembre, de 6 h 00 à 12 h 00 ?'];
        yield 'soir' => ['soir', '2026-11-11 17:00', '2026-11-12 00:00', false, Precision::PartOfDay, 'Mercredi 11 novembre, de 17 h 00 à minuit ?'];
        yield 'du 14 au 16 novembre' => ['du 14 au 16 novembre', '2025-11-14 00:00', '2025-11-17 00:00', true, Precision::Day, 'Du 14 au 16 novembre 2025 ?'];
        yield 'du 10 au 14 novembre' => ['du 10 au 14 novembre', '2026-11-10 00:00', '2026-11-15 00:00', true, Precision::Day, 'Du 10 au 14 novembre ?'];
    }

    #[DataProvider('unreadable')]
    public function testItRefusesWhatItCannotReadWithItsReason(string $text, Problem $problem, string $fragment): void
    {
        try {
            new DateReader()->read($text, Context::of());
            self::fail(\sprintf('"%s" was read.', $text));
        } catch (UnreadableDate $unreadableDate) {
            self::assertSame([$problem, $fragment], [$unreadableDate->problem, $unreadableDate->fragment]);
            self::assertSame('' === $fragment
                ? \sprintf('The text is not read as a date: %s.', $problem->value)
                : \sprintf('The text is not read as a date: %s at "%s".', $problem->value, $fragment), $unreadableDate->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string, Problem, string}>
     */
    public static function unreadable(): iterable
    {
        yield 'empty' => ['', Problem::Empty, ''];
        yield 'blank' => ['   ', Problem::Empty, ''];
        yield 'not UTF-8' => ["\xff", Problem::InvalidText, ''];
        yield 'longer than 200 characters' => [str_repeat('a', 201), Problem::TooLong, ''];
        yield 'bientôt' => ['bientôt', Problem::UnknownWord, 'bientot'];
        yield '€' => ['€', Problem::UnknownWord, '€'];
        yield "'" => ["'", Problem::UnknownWord, "'"];
        yield 'prochain' => ['prochain', Problem::Misplaced, 'prochain'];
        yield "jusqu'à 17 h" => ["jusqu'à 17 h", Problem::Misplaced, "jusqu'a"];
        yield '3 jours' => ['3 jours', Problem::Misplaced, 'jours'];
        yield 'mars 3 jours' => ['mars 3 jours', Problem::Misplaced, 'jours'];
        yield 'il y a' => ['il y a', Problem::Misplaced, 'il y a'];
        yield 'mi' => ['mi', Problem::Misplaced, 'mi'];
        yield 'fin' => ['fin', Problem::Misplaced, 'fin'];
        yield 'fin début mars' => ['fin début mars', Problem::Misplaced, 'fin'];
        yield 'la semaine' => ['la semaine', Problem::Misplaced, 'semaine'];
        yield 'le jour' => ['le jour', Problem::Misplaced, 'jour'];
        yield 'prochain matin' => ['prochain matin', Problem::Misplaced, 'prochain'];
        yield 'samedi 14 novembre prochain' => ['samedi 14 novembre prochain', Problem::Misplaced, 'prochain'];
        yield 'dans 2 fins de semaine' => ['dans 2 fins de semaine', Problem::UnknownWord, 'fins'];
        yield '- demain' => ['- demain', Problem::Misplaced, '-'];
        yield 'jeudi - ' => ['jeudi - ', Problem::Misplaced, '-'];
        yield 'de à' => ['de à', Problem::Misplaced, 'a'];
        yield 'demain et' => ['demain et', Problem::Misplaced, 'et'];
        yield "l'année 10000" => ["l'année 10000", Problem::Misplaced, 'annee'];
        yield 'de' => ['de', Problem::NoDate, ''];
        yield 'le' => ['le', Problem::NoDate, ''];
        yield "l'" => ["l'", Problem::NoDate, ''];
        yield 'semaine du' => ['semaine du', Problem::NoDate, ''];
        yield 'demain demain' => ['demain demain', Problem::Contradiction, 'demain'];
        yield 'mars mars' => ['mars mars', Problem::Contradiction, 'mars'];
        yield 'samedi samedi' => ['samedi samedi', Problem::Contradiction, 'samedi'];
        yield 'été hiver' => ['été hiver', Problem::Contradiction, 'hiver'];
        yield 'maintenant maintenant' => ['maintenant maintenant', Problem::Contradiction, 'maintenant'];
        yield 'semaine du semaine du 16 novembre' => ['semaine du semaine du 16 novembre', Problem::Contradiction, 'semaine du'];
        yield '2026-01-01 2026-01-02' => ['2026-01-01 2026-01-02', Problem::Contradiction, '2026-01-02'];
        yield '14 novembre 15' => ['14 novembre 15', Problem::Contradiction, '15'];
        yield 'à 19 h à 20 h' => ['à 19 h à 20 h', Problem::Contradiction, '20 h'];
        yield 'ce matin demain' => ['ce matin demain', Problem::Contradiction, 'demain'];
        yield 'du lundi au vendredi de 9 h à 17 h' => ['du lundi au vendredi de 9 h à 17 h', Problem::Contradiction, '17 h'];
        yield 'samedi en mars' => ['samedi en mars', Problem::Contradiction, ''];
        yield 'printemps 2027 samedi' => ['printemps 2027 samedi', Problem::Contradiction, ''];
        yield 'le 14 2027' => ['le 14 2027', Problem::Contradiction, ''];
        yield 'demain dans 3 jours' => ['demain dans 3 jours', Problem::Contradiction, ''];
        yield 'hier il y a 3 jours' => ['hier il y a 3 jours', Problem::Contradiction, ''];
        yield 'maintenant demain' => ['maintenant demain', Problem::Contradiction, ''];
        yield 'dans 3 heures à 19 h' => ['dans 3 heures à 19 h', Problem::Contradiction, ''];
        yield 'demain matin à 19 h' => ['demain matin à 19 h', Problem::Contradiction, ''];
        yield 'samedi prochain 14 novembre' => ['samedi prochain 14 novembre', Problem::Contradiction, ''];
        yield 'la semaine du mars' => ['la semaine du mars', Problem::Contradiction, ''];
        yield 'dans un mois du 31' => ['dans un mois du 31', Problem::Contradiction, ''];
        yield 'demain jeudi' => ['demain jeudi', Problem::WeekdayMismatch, ''];
        yield 'samedi 15 novembre' => ['samedi 15 novembre', Problem::WeekdayMismatch, ''];
        yield 'la semaine prochaine à 19 h' => ['la semaine prochaine à 19 h', Problem::TimeWithoutDay, ''];
        yield 'mars à 19 h' => ['mars à 19 h', Problem::TimeWithoutDay, ''];
        yield '2027 à 19 h' => ['2027 à 19 h', Problem::TimeWithoutDay, ''];
        yield '25 h' => ['25 h', Problem::NoSuchTime, '25 h'];
        yield '13 pm' => ['13 pm', Problem::NoSuchTime, '13 pm'];
        yield '19 h 75' => ['19 h 75', Problem::NoSuchTime, '19 h 75'];
        yield '0e' => ['0e', Problem::NoSuchDate, '0e'];
        yield '32 mars' => ['32 mars', Problem::NoSuchDate, '32'];
        yield '45' => ['45', Problem::NoSuchDate, '45'];
        yield '31 février' => ['31 février', Problem::NoSuchDate, '02-31'];
        yield '2026-02-30' => ['2026-02-30', Problem::NoSuchDate, '2026-02-30'];
        yield '2026-13-01' => ['2026-13-01', Problem::NoSuchDate, '2026-13-01'];
        yield 'printemps 0999' => ['printemps 0999', Problem::NoSuchDate, '0999'];
        yield '1234567' => ['1234567', Problem::OutOfRange, '1234567'];
        yield 'mars 12000' => ['mars 12000', Problem::OutOfRange, '12000'];
        yield 'dans 999999 ans' => ['dans 999999 ans', Problem::OutOfRange, ''];
        yield 'du 31 décembre 9999 au 1er janvier' => ['du 31 décembre 9999 au 1er janvier', Problem::OutOfRange, ''];
        yield 'du 16 au 14 novembre 2026' => ['du 16 au 14 novembre 2026', Problem::EndBeforeStart, ''];
        yield 'de demain à hier' => ['de demain à hier', Problem::EndBeforeStart, ''];
        yield 'le 2e jour' => ['le 2e jour', Problem::Misplaced, 'jour'];
        yield 'sept jours' => ['sept jours', Problem::Misplaced, 'jours'];
    }

    private function assertReads(string $text, ReadingContext $context, string $start, string $end, bool $isInterval, Precision $precision, string $question): void
    {
        $reading = new DateReader()->read($text, $context);

        self::assertSame(
            [trim($text), $start, $end, $isInterval, $precision, Context::question($question), Context::TIMEZONE, Context::TIMEZONE],
            [$reading->text, $reading->start->format('Y-m-d H:i'), $reading->end->format('Y-m-d H:i'), $reading->isInterval, $reading->precision, $reading->question(), $reading->start->getTimezone()->getName(), $reading->end->getTimezone()->getName()],
        );
        self::assertSame($context->reference, $reading->reference);
    }

    public function testATimeIsAMinuteLongWhenTheClocksGoBack(): void
    {
        $reading = new DateReader()->read('dans 60 minutes', Context::of(reference: '2026-11-01 00:59'));

        self::assertSame('2026-11-01T01:59:00-04:00', $reading->start->format(\DATE_ATOM));
        self::assertSame('2026-11-01T01:00:00-05:00', $reading->end->format(\DATE_ATOM));
    }
}
