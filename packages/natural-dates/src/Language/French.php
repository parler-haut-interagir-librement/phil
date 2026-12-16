<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Language;

use DateTimeImmutable;
use Phil\NaturalDates\Internal\Calendar;
use Phil\NaturalDates\Internal\Layout;
use Phil\NaturalDates\Language;
use Phil\NaturalDates\Reading;
use Phil\NaturalDates\Season;
use Phil\NaturalDates\Unit;
use Phil\NaturalDates\Word;

/**
 * French, as written in Quebec and in France: "jeudi prochain 19 h", "en fin de semaine", "l'avant-midi", "mi-mars".
 */
final class French implements Language
{
    private const array WEEKDAYS = [1 => 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

    private const array MONTHS = [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août',
        'septembre', 'octobre', 'novembre', 'décembre'];

    private const array SEASONS = ['spring' => 'printemps', 'summer' => 'été', 'autumn' => 'automne', 'winter' => 'hiver'];

    public function code(): string
    {
        return 'fr';
    }

    public function words(): array
    {
        $words = [];

        foreach (self::WEEKDAYS as $day => $name) {
            $words[$name] = Word::weekday($day);
        }

        foreach (self::MONTHS as $month => $name) {
            $words[$name] = Word::month($month);
        }

        // "sept" is seven, never September.
        foreach (['janv' => 1, 'févr' => 2, 'avr' => 4, 'juil' => 7, 'oct' => 10, 'nov' => 11, 'déc' => 12] as $short => $month) {
            $words[$short] = Word::month($month);
        }

        foreach (['un' => 1, 'une' => 1, 'deux' => 2, 'trois' => 3, 'quatre' => 4, 'cinq' => 5, 'six' => 6, 'sept' => 7,
            'huit' => 8, 'neuf' => 9, 'dix' => 10, 'onze' => 11, 'douze' => 12, 'quinze' => 15, 'vingt' => 20, 'trente' => 30] as $name => $number) {
            $words[$name] = Word::number($number);
        }

        foreach (['minute' => Unit::Minute, 'minutes' => Unit::Minute, 'heure' => Unit::Hour, 'heures' => Unit::Hour,
            'jour' => Unit::Day, 'jours' => Unit::Day, 'semaine' => Unit::Week, 'semaines' => Unit::Week,
            'mois' => Unit::Month, 'mois-ci' => Unit::Month, 'an' => Unit::Year, 'ans' => Unit::Year, 'année' => Unit::Year,
            'années' => Unit::Year, 'fin de semaine' => Unit::Weekend, 'week-end' => Unit::Weekend, 'weekend' => Unit::Weekend] as $name => $unit) {
            $words[$name] = Word::unit($unit);
        }

        foreach (Season::cases() as $season) {
            $words[self::SEASONS[$season->value]] = Word::season($season);
        }

        return $words + [
            'premier' => Word::ordinal(1),
            "aujourd'hui" => Word::dayOffset(0),
            'demain' => Word::dayOffset(1),
            'après-demain' => Word::dayOffset(2),
            'hier' => Word::dayOffset(-1),
            'avant-hier' => Word::dayOffset(-2),
            'maintenant' => Word::now(),
            'prochain' => Word::next(),
            'prochaine' => Word::next(),
            'dernier' => Word::last(),
            'dernière' => Word::last(),
            'passé' => Word::last(),
            'passée' => Word::last(),
            'ce' => Word::this(),
            'cet' => Word::this(),
            'cette' => Word::this(),
            'dans' => Word::in(),
            'il y a' => Word::agoBefore(),
            'matin' => Word::partOfDay(6, 12),
            'avant-midi' => Word::partOfDay(6, 12),
            'après-midi' => Word::partOfDay(12, 17),
            'soir' => Word::partOfDay(17, 24),
            'soirée' => Word::partOfDay(17, 24),
            'midi' => Word::time(12),
            'minuit' => Word::time(0),
            'début' => Word::early(),
            'mi' => Word::mid(),
            'milieu' => Word::mid(),
            'fin' => Word::late(),
            'semaine du' => Word::weekOf(),
            'de' => Word::opener(closedByAt: true),
            'du' => Word::opener(closedByAt: true),
            'entre' => Word::opener(),
            'au' => Word::closer(fillerAlone: true),
            'et' => Word::closer(),
            "jusqu'au" => Word::closer(separatesAlone: true),
            "jusqu'à" => Word::closer(),
            'à' => Word::at(),
            'vers' => Word::at(),
            'le' => Word::filler(),
            'la' => Word::filler(),
            'les' => Word::filler(),
            "l'" => Word::filler(),
            'en' => Word::filler(),
            'mois de' => Word::filler(),
        ];
    }

    public function describe(Reading $reading): string
    {
        $layout = Layout::of($reading);
        $from = $layout->from;
        $to = $layout->to;

        return match ($layout->shape) {
            Layout::MOMENT => \sprintf('%s, %s', $this->day($from, $layout->showsYear), $this->time($from)),
            Layout::DAY => $this->day($from, $layout->showsYear),
            Layout::DAY_PART => \sprintf('%s, de %s à %s', $this->day($from, $layout->showsYear), $this->time($from), $this->time($to)),
            Layout::DAYS => $this->days($from, $to, $layout->showsYear),
            Layout::MOMENTS => \sprintf('du %s, %s, au %s, %s', $this->day($from, $layout->showsYear), $this->time($from), $this->day(Layout::isMidnight($to) ? Calendar::addDays($to, -1) : $to, $layout->showsYear), $this->time($to)),
            Layout::WEEK => 'la semaine du '.$this->day($from, $layout->showsYear),
            Layout::MONTH => \sprintf('%s %s', self::MONTHS[Calendar::month($from)], $from->format('Y')),
            Layout::SEASON => \sprintf('%s %s', self::SEASONS[$layout->season->value], Season::Winter === $layout->season ? \sprintf('%s-%d', $from->format('Y'), Calendar::year($from) + 1) : $from->format('Y')),
            default => "l'année ".$from->format('Y'),
        };
    }

    public function question(Reading $reading): string
    {
        // A narrow no-break space before the question mark, as French typography sets it.
        return mb_ucfirst($this->describe($reading))."\u{202F}?";
    }

    private function day(DateTimeImmutable $day, bool $withYear): string
    {
        return \sprintf('%s %s', self::WEEKDAYS[Calendar::weekday($day)], $this->dayOfMonth($day, $withYear));
    }

    private function dayOfMonth(DateTimeImmutable $day, bool $withYear): string
    {
        return \sprintf('%s %s', $this->number($day), self::MONTHS[Calendar::month($day)]).($withYear ? ' '.$day->format('Y') : '');
    }

    private function number(DateTimeImmutable $day): string
    {
        return '1' === $day->format('j') ? '1er' : $day->format('j');
    }

    private function days(DateTimeImmutable $first, DateTimeImmutable $last, bool $withYear): string
    {
        if ($first->format('Y') !== $last->format('Y')) {
            return \sprintf('du %s au %s', $this->dayOfMonth($first, true), $this->dayOfMonth($last, true));
        }

        if ($first->format('n') !== $last->format('n')) {
            return \sprintf('du %s %s au %s', $this->number($first), self::MONTHS[Calendar::month($first)], $this->dayOfMonth($last, $withYear));
        }

        return \sprintf('du %s au %s', $this->number($first), $this->dayOfMonth($last, $withYear));
    }

    private function time(DateTimeImmutable $moment): string
    {
        return Layout::isMidnight($moment) ? 'minuit' : \sprintf('%s h %s', $moment->format('G'), $moment->format('i'));
    }
}
