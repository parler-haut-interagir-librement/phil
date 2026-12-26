<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use MessageFormatter;
use Phil\SearchQuery\Field;
use Phil\SearchQuery\Problem;
use Phil\SearchQuery\ProblemKind;
use Phil\SearchQuery\QueryParser;
use Phil\SearchQuery\Span;
use Phil\SearchQuery\Syntax;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\SearchQuery')]
final class ProblemsTest extends TestCase
{
    #[DataProvider('kinds')]
    public function testEachKindIsSaidInEnglishAndInFrench(ProblemKind $kind, string $typed): void
    {
        $query = new SearchBox(labels: true)->read($typed);
        $problem = array_find($query->problems, static fn (Problem $problem): bool => $problem->kind === $kind);

        self::assertInstanceOf(Problem::class, $problem);

        foreach (['en', 'fr'] as $language) {
            /** @var array<string, string> $messages */
            $messages = require \dirname(__DIR__, 2).'/translations/phil_search_query+intl-icu.'.$language.'.php';

            self::assertSame(array_column(ProblemKind::cases(), 'value'), array_keys($messages));

            $message = MessageFormatter::formatMessage($language, $messages[$kind->value], $problem->parameters);

            self::assertIsString($message);
            self::assertStringNotContainsString('{', $message);

            if ('en' === $language) {
                self::assertSame($message, $problem->message());
            }

            preg_match_all('/\{\w+\}/', $kind->english(), $english);
            preg_match_all('/\{\w+\}/', $messages[$kind->value], $names);

            self::assertEqualsCanonicalizing($english[0], $names[0]);
        }
    }

    /**
     * @return iterable<string, array{ProblemKind, string}>
     */
    public static function kinds(): iterable
    {
        foreach (ProblemKind::cases() as $kind) {
            yield $kind->value => [$kind, match ($kind) {
                ProblemKind::Unreadable => "\xFF",
                ProblemKind::TooLong => str_repeat('a ', 300),
                ProblemKind::TooManyClauses => str_repeat('a ', 21),
                ProblemKind::ValueTooLong => str_repeat('a', 101),
                ProblemKind::TooManyValues => 'solo:yes,no',
                ProblemKind::UnclosedQuote => '"dés',
                ProblemKind::UnclosedBracket => '[dés',
                ProblemKind::MisspelledField => 'tyqe:page',
                ProblemKind::MissingValue => 'type:',
                ProblemKind::NotAChoice => 'type:x',
                ProblemKind::NotAFlag => 'solo:x',
                ProblemKind::NotANumber => 'price:x',
                ProblemKind::NotADate => 'date:x',
                ProblemKind::NotAPath => 'in:..',
                ProblemKind::ReversedRange => 'price:2..1',
                ProblemKind::RepeatedOption => 'sort:date sort:date',
                ProblemKind::ExcludedOption => '-sort:date',
                ProblemKind::InvalidLabel => '[]',
            }];
        }
    }

    public function testAMessageNamesWhatWasTypedAsItIs(): void
    {
        $problem = new Problem(ProblemKind::NotAChoice, new Span(0, 7, 0, 7), '{field}', ['field' => 'type', 'choices' => 'page']);

        self::assertSame('“{field}” is not a value of “type”. Choose from: page.', $problem->message());
        self::assertSame('', new Problem(ProblemKind::UnclosedQuote, new Span(0, 1, 0, 1))->text);
    }

    public function testAMessageNamesTenChoicesAtMost(): void
    {
        $choices = static fn (int $count): string => new QueryParser(new Syntax([Field::choice('n', array_map(strval(...), range(1, $count)))]))->parse('n:x')->problems[0]->parameters['choices'];

        self::assertSame('1, 2, 3, 4, 5, 6, 7, 8, 9, 10', $choices(10));
        self::assertSame('1, 2, 3, 4, 5, 6, 7, 8, 9, 10…', $choices(11));
    }

    public function testTheRemarksLeaveNothingOut(): void
    {
        $remarks = array_filter(ProblemKind::cases(), static fn (ProblemKind $kind): bool => !$kind->leavesOut());

        self::assertSame([ProblemKind::UnclosedQuote, ProblemKind::UnclosedBracket, ProblemKind::MisspelledField], array_values($remarks));
    }
}
