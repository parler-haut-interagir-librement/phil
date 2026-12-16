<?php

declare(strict_types=1);

namespace Phil\NaturalDates;

use DateTimeImmutable;
use Phil\NaturalDates\Exception\InvalidLanguage;
use Phil\NaturalDates\Exception\Problem;
use Phil\NaturalDates\Exception\UnreadableDate;
use Phil\NaturalDates\Exception\UnsupportedLanguage;
use Phil\NaturalDates\Internal\Expression;
use Phil\NaturalDates\Internal\Lexicon;
use Phil\NaturalDates\Internal\Parser;
use Phil\NaturalDates\Internal\Resolver;
use Phil\NaturalDates\Internal\Span;
use Phil\NaturalDates\Internal\Tokenizer;
use Phil\NaturalDates\Language\English;
use Phil\NaturalDates\Language\French;

/**
 * Reads a date typed in words, in the language of its context: "jeudi prochain 19 h", "next Thursday at 7 pm".
 * An imprecise date stays a period, an interval keeps both ends, and a text it cannot read is refused with its
 * reason, never guessed.
 */
final readonly class DateReader
{
    /** @var array<string, Language> */
    private array $languages;

    /** @var array<string, Lexicon> */
    private array $lexicons;

    /**
     * @param Language ...$languages French and English when none is given
     */
    public function __construct(Language ...$languages)
    {
        $byCode = [];
        $lexicons = [];

        foreach ([] === $languages ? [new French(), new English()] : $languages as $language) {
            $code = $language->code();

            if (1 !== preg_match('/^[a-z]{2,3}$/', $code) || isset($byCode[$code])) {
                throw new InvalidLanguage(\sprintf('The language code "%s" is not two or three lowercase letters given once.', $code));
            }

            $byCode[$code] = $language;
            $lexicons[$code] = Lexicon::of($language);
        }

        $this->languages = $byCode;
        $this->lexicons = $lexicons;
    }

    /**
     * The codes of the languages read, such as "fr" and "en".
     *
     * @return list<string>
     */
    public function languages(): array
    {
        return array_keys($this->languages);
    }

    /**
     * The language that reads a BCP 47 tag: "fr" for "fr-CA".
     */
    public function language(string $tag): Language
    {
        $code = strtolower(explode('-', str_replace('_', '-', $tag))[0]);

        return $this->languages[$code] ?? throw new UnsupportedLanguage($tag);
    }

    public function read(string $text, ReadingContext $context): Reading
    {
        $language = $this->language($context->language);
        $phrase = Parser::parse(Tokenizer::tokenize($text, $this->lexicons[$language->code()]));
        $start = Resolver::resolve($phrase->start, $context);

        if (!$phrase->end instanceof Expression) {
            return new Reading(trim($text), $start->start, $start->end, $start->precision, false, $language, $context->reference);
        }

        // The end follows the start, "du 30 décembre au 2 janvier", unless it is named from today, "jusqu'à demain".
        $end = $this->until(Resolver::resolve($phrase->end, $phrase->end->isRelative()
            ? $context
            : $context->at($start->start, Preference::Future)));

        // "samedi de 22 h à 2 h" ends the next day.
        if ($end <= $start->start && $phrase->endSharesDay) {
            $end = $end->modify('+1 day');
        }

        if ($end <= $start->start) {
            throw new UnreadableDate(Problem::EndBeforeStart);
        }

        $precision = Precision::Minute === $start->precision || '00:00' !== $end->format('H:i') ? Precision::Minute : $start->precision;

        return new Reading(trim($text), $start->start, $end, $precision, true, $language, $context->reference);
    }

    /**
     * Where the second side of an interval ends it: at its time, "à 17 h", or at the end of its day, "au 16 novembre".
     */
    private function until(Span $side): DateTimeImmutable
    {
        return Precision::Minute === $side->precision ? $side->start : $side->end;
    }
}
