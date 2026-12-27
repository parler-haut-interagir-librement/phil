<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Tests\Unit;

use Phil\SearchQuery\Exception\InvalidClause;
use Phil\SearchQuery\Label;
use Phil\SearchQuery\LabelOperator;
use Phil\SearchQuery\ParserLimits;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNamespace('Phil\SearchQuery')]
final class LabelsTest extends TestCase
{
    /**
     * @param list<string> $clauses
     * @param list<string> $problems
     */
    #[DataProvider('typedLabels')]
    public function testLabels(string $typed, array $clauses, array $problems = []): void
    {
        $box = new SearchBox(labels: true);

        self::assertSame($clauses, $box->clauses($typed));
        self::assertSame($problems, $box->problems($typed));
    }

    /**
     * @return iterable<string, array{0: string, 1: list<string>, 2?: list<string>}>
     */
    public static function typedLabels(): iterable
    {
        yield 'a name' => ['[draft] [à relire]', ['[draft]', '[à relire]']];
        yield 'spaces around each part' => ['[ statut  final = prêt ]', ['[statut final=prêt]']];
        yield 'an excluded label' => ['-[draft]', ['-[draft]']];
        yield 'every comparison' => ['[a=b] [a!=b] [a<5] [a<=5] [a>5] [a>=-5.5] [a~b]', ['[a=b]', '[a!=b]', '[a<5]', '[a<=5]', '[a>5]', '[a>=-5.5]', '[a~b]']];
        yield 'the value of any label' => ['[=prêt] [!=prêt] [~prêt]', ['[=prêt]', '[!=prêt]', '[~prêt]']];
        yield 'a comparison inside a value' => ['[a=b=c] [a==>5] [a~~]', ['[a=b=c]', '[a==>5]', '[a~~]']];
        yield 'labels that touch' => ['[a][b]c', ['[a]', '[b]', 'c']];
        yield 'nothing asked' => ['[] [ ] [=] [a=]', [], ['invalid-label([])', 'invalid-label([ ])', 'invalid-label([=])', 'invalid-label([a=])']];
        yield 'no name to compare' => ['[>5]', [], ['invalid-label([>5])']];
        yield 'no number to compare' => ['[a>b] [a<] [a>1234567890123456]', [], ['invalid-label([a>b])', 'invalid-label([a<])', 'invalid-label([a>1234567890123456])']];
        yield 'an exclamation mark on its own' => ['[a!b] [a!] -[!]', [], ['invalid-label([a!b])', 'invalid-label([a!])', 'invalid-label(-[!])']];
        yield 'a bracket never closed' => ['[a dés', ['a', 'dés'], ['unclosed-bracket([)']];
        yield 'a bracket opened twice' => ['[[a]', ['[a]'], ['unclosed-bracket([)']];
        yield 'two brackets never closed' => ['[[ a', ['a'], ['unclosed-bracket([)', 'unclosed-bracket([)']];
        yield 'an excluded bracket before two spaces' => ['-[  solo jeu', ['-solo', 'jeu'], ['unclosed-bracket([)']];
        yield 'an excluded bracket never closed' => ['-[ solo jeu', ['-solo', 'jeu'], ['unclosed-bracket([)']];
        yield 'an excluded bracket and mark never closed' => ['-[ « solo jeu', ['-solo', 'jeu'], ['unclosed-bracket([)', 'unclosed-quote(«)']];
        yield 'a bracket before a filter' => ['[ tag:a', ['tag:a'], ['unclosed-bracket([)']];
        yield 'marks inside' => ['[a"b] "[a]"', ['[a"b]', '"[a]"']];
        yield 'a bracket inside a word' => ['x[a]', ['"x[a]"']];
    }

    public function testTheLongestLabel(): void
    {
        $box = new SearchBox(labels: true, limits: new ParserLimits(valueCharacters: 3));

        self::assertSame(['[été=thé]'], $box->clauses('[été=thé]'));
        self::assertSame(['value-too-long([étés])', 'value-too-long([a=thés])'], $box->problems('[étés] [a=thés]'));
        self::assertSame([], $box->clauses('[étés] [a=thés]'));
    }

    public function testWhatALabelHolds(): void
    {
        $label = new SearchBox(labels: true)->read('-[niveau>=5]')->clauses[0];

        self::assertInstanceOf(Label::class, $label);
        self::assertSame('niveau', $label->name);
        self::assertSame(LabelOperator::AtLeast, $label->operator);
        self::assertSame('5', $label->value);
        self::assertTrue($label->excluded);
    }

    public function testTheNumberOfALabel(): void
    {
        self::assertSame(5, new Label('a', LabelOperator::More, '5')->number());
        self::assertSame(-5.5, new Label('a', LabelOperator::Equal, '-5.5')->number());
        self::assertNull(new Label('a', LabelOperator::Equal, 'b')->number());
        self::assertNull(new Label('a')->number());
        self::assertFalse(new Label('a')->excluded);
    }

    public function testTheOperatorsThatCompareNumbers(): void
    {
        $ordering = array_filter(LabelOperator::cases(), static fn (LabelOperator $operator): bool => $operator->isOrdering());

        self::assertSame([LabelOperator::Less, LabelOperator::AtMost, LabelOperator::More, LabelOperator::AtLeast], array_values($ordering));
    }

    #[DataProvider('labelsNobodyCouldType')]
    public function testALabelNobodyCouldTypeIsRefused(string $message, ?string $name, ?LabelOperator $operator = null, ?string $value = null): void
    {
        $this->expectException(InvalidClause::class);
        $this->expectExceptionMessageIsOrContains($message);

        new Label($name, $operator, $value);
    }

    /**
     * @return iterable<string, array{0: string, 1: ?string, 2?: ?LabelOperator, 3?: ?string}>
     */
    public static function labelsNobodyCouldType(): iterable
    {
        yield 'nothing' => ['A label has a name, a value, or both.', null];
        yield 'an operator alone' => ['A label has an operator and a value, or neither.', 'a', LabelOperator::Equal];
        yield 'a value alone' => ['A label has an operator and a value, or neither.', 'a', null, 'b'];
        yield 'a bracket in the name' => ['The name of a label is a text without brackets', 'a]'];
        yield 'a comparison in the name' => ['The name of a label is a text without brackets', 'a~'];
        yield 'an empty name' => ['The name of a label is a text without brackets', ''];
        yield 'a bracket in the value' => ['The value of a label is a text without brackets.', 'a', LabelOperator::Equal, '[b'];
        yield 'an empty value' => ['The value of a label is a text without brackets.', 'a', LabelOperator::Equal, ''];
        yield 'an order without a name' => ['A label compared by order has a name.', null, LabelOperator::Less, '5'];
        yield 'an order without a number' => ['A label compared by order has a number as its value.', 'a', LabelOperator::Less, 'b'];
    }
}
