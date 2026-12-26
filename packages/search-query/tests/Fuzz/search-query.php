<?php

declare(strict_types=1);

/*
 * The parser of search boxes, on input nobody wrote, with and without labels: it throws nothing, keeps within its
 * limits, gives each problem the place of what was typed, reads the same whether accents are composed or not, and writes
 * a query that asks the same once read again.
 *
 * Run by `phil-dev fuzz`, which sets PHIL_DEV_AUTOLOAD and gives this file the fuzzer's `$config`.
 */

use Phil\SearchQuery\Clause;
use Phil\SearchQuery\Field;
use Phil\SearchQuery\ParserLimits;
use Phil\SearchQuery\Problem;
use Phil\SearchQuery\ProblemKind;
use Phil\SearchQuery\Query;
use Phil\SearchQuery\QueryParser;
use Phil\SearchQuery\Syntax;
use Phil\SearchQuery\Text;

$autoload = getenv('PHIL_DEV_AUTOLOAD');

if (!is_string($autoload)) {
    throw new RuntimeException('PHIL_DEV_AUTOLOAD names the autoloader: run this target through phil-dev fuzz.');
}

require $autoload;

$fields = [
    Field::text('tag')->named('étiquette'),
    Field::choice('type', ['page', 'news', '2026', 'a, b']),
    Field::flag('solo'),
    Field::number('price'),
    Field::date('date'),
    Field::path('in'),
    Field::choice('sort', ['date', 'title'])->single(),
];
$limits = new ParserLimits();
$largest = new ParserLimits(ParserLimits::MAX_CHARACTERS, ParserLimits::MAX_CLAUSES, ParserLimits::MAX_VALUES, ParserLimits::MAX_VALUE_CHARACTERS);
$parsers = [];

foreach ([false, true] as $labels) {
    $parsers[] = [new QueryParser(new Syntax($fields, $labels), $limits), new QueryParser(new Syntax($fields, $labels), $largest)];
}

$now = new DateTimeImmutable('2026-12-26T23:00:00-05:00');
// A word written between quotation marks is read as a phrase, which asks the same.
$asked = static fn (Query $query): array => array_map(static fn (Clause $clause): array => [$clause->excluded, $clause instanceof Text ? $clause->text : $clause->write()], $query->clauses);

$composed = static fn (string $text): string => (string) Normalizer::normalize($text, Normalizer::FORM_C);
// What is asked and what is wrong, each with what was typed there, composed.
$found = static function (Query $query, string $typed) use ($composed): array {
    $place = static fn (Clause|Problem $of): string => $composed($of->span?->of($typed) ?? '');

    return [
        array_map(static fn (Clause $clause): array => [$clause->write(), $place($clause)], $query->clauses),
        array_map(static fn (Problem $problem): array => [$problem->kind, $place($problem)], $query->problems),
    ];
};

/** @var PhpFuzzer\Config $config */
$config->setTarget(static function (string $input) use ($parsers, $limits, $now, $asked, $composed, $found): void {
    foreach ($parsers as [$parser, $again]) {
        $query = $parser->parse($input, $now);

        if (count($query->clauses) > $limits->clauses || count($query->problems) > $limits->characters + 1) {
            throw new LogicException('A query is past the limits.');
        }

        foreach ($query->problems as $problem) {
            if (ProblemKind::Unreadable !== $problem->kind && $problem->span->of($input) !== $problem->text) {
                throw new LogicException('The place of a problem is not that of its text.');
            }
        }

        $decomposed = (string) Normalizer::normalize($input, Normalizer::FORM_D);

        // U+0338 makes one sign of "=" and of what precedes it: the operator of a label is the one that was typed.
        if (!str_contains($decomposed, "\u{338}") && mb_strlen($decomposed, 'UTF-8') <= $limits->characters && mb_strlen($composed($input), 'UTF-8') <= $limits->characters) {
            $expected = $found($query, $input);

            foreach ([$decomposed, $composed($input)] as $same) {
                if ($found($parser->parse($same, $now), $same) !== $expected) {
                    throw new LogicException('The same text with its accents written otherwise is not read the same.');
                }
            }
        }

        $written = (string) $query;

        if (mb_strlen($written, 'UTF-8') > ParserLimits::MAX_CHARACTERS) {
            continue;
        }

        $read = $again->parse($written);

        if ([] !== $read->problems || $asked($read) !== $asked($query)) {
            throw new LogicException('A query written back does not ask the same.');
        }
    }
});
$config->setMaxLen(4096);
