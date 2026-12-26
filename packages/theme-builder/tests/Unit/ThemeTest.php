<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit;

use InvalidArgumentException;
use Phil\ThemeBuilder\Exception\InaccessibleTheme;
use Phil\ThemeBuilder\Exception\InvalidDeclaration;
use Phil\ThemeBuilder\Theme;
use Phil\ThemeBuilder\ThemeBuilder;
use Phil\UxCss\Contrast\ContrastRule;
use Phil\UxCss\Contrast\Violation;
use Phil\UxCss\Token\TokenSheet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Theme::class)]
#[CoversClass(ThemeBuilder::class)]
#[CoversClass(InvalidDeclaration::class)]
#[CoversClass(InaccessibleTheme::class)]
final class ThemeTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function plainValues(): iterable
    {
        yield 'a colour' => ['oklch(0.5 0.1 250)'];
        yield 'quoted' => ['"Segoe UI", serif'];
        yield 'single quotes' => ["'Segoe UI', serif"];
        yield 'a parenthesis in quotes' => ['"Segoe (UI", serif'];
        yield 'nested' => ['calc((1rem + 2px) * 2)'];
        yield 'brackets' => ['[full-start] calc(1px)'];
        yield 'the longest' => [str_repeat('a', 1024)];
        yield 'deeply nested' => [str_repeat('(', 500).'1'.str_repeat(')', 500)];
        yield 'the word image outside a function' => ['image'];
    }

    #[DataProvider('plainValues')]
    public function testKeepsAPlainValue(string $value): void
    {
        self::assertSame(['--phil-custom' => $value], PhilUx::builder()->theme(['--phil-custom' => $value])->declarations);
    }

    public function testTrimsAValue(): void
    {
        $theme = PhilUx::builder()->theme(['--phil-custom' => '  1rem  ']);

        self::assertSame(['--phil-custom' => '1rem'], $theme->declarations);
        self::assertSame('1rem', $theme->sheet->value('--phil-custom'));
        self::assertSame(":root {\n    --phil-custom: 1rem;\n}\n", $theme->css());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedValues(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => ['   '];
        yield 'one byte too long' => [str_repeat('a', 1025)];

        foreach ([';', '{', '}', '<', '>', '@', '\\', "\n", "\x00", '/*', '*/', 'url(a)', 'URL (a)', 'image("a")', 'image-set("a")', '-webkit-image-set("a")', 'src("a")', '(', ')', '[', ']', '"', "'", '([)]', '")"("'] as $value) {
            yield 'holding '.addcslashes($value, "\0..\37") => ['1px '.$value];
        }
    }

    #[DataProvider('refusedValues')]
    public function testRefusesWhatIsNotOnePlainValue(string $value): void
    {
        self::assertSame('The value of "--phil-custom" is not one plain CSS value.', Refusal::message(InvalidDeclaration::class, static fn (): mixed => PhilUx::builder()->theme(['--phil-custom' => $value])));
    }

    /**
     * @return iterable<string, array{int|string}>
     */
    public static function refusedNames(): iterable
    {
        yield 'another property' => ['color'];
        yield 'another prefix' => ['--site-color'];
        yield 'the prefix alone' => ['--phil-'];
        yield 'something before' => [' --phil-text'];
        yield 'a line after' => ["--phil-text\n"];
        yield 'too long' => ['--phil-'.str_repeat('a', 101)];
        yield 'a list' => [0];
    }

    #[DataProvider('refusedNames')]
    public function testRefusesAnotherName(int|string $name): void
    {
        self::assertStringContainsString('named "--phil-…" only', Refusal::message(InvalidDeclaration::class, static fn (): mixed => PhilUx::builder()->theme([$name => '1rem'])));
    }

    public function testTakesTwoThousandPropertiesAndNoMore(): void
    {
        $declarations = [];

        foreach (range(1, 2000) as $number) {
            $declarations['--phil-custom-'.$number] = '1rem';
        }

        $builder = new ThemeBuilder(['']);
        self::assertCount(2000, $builder->theme($declarations)->declarations);
        self::assertSame(['--phil-'.str_repeat('a', 100) => '1rem'], $builder->theme(['--phil-'.str_repeat('a', 100) => '1rem'])->declarations);

        self::assertSame('A theme overrides 2000 properties at most.', Refusal::message(InvalidDeclaration::class, static fn (): mixed => $builder->theme([...$declarations, '--phil-custom-2001' => '1rem'])));
    }

    public function testAThemeKeptIsCheckedAgain(): void
    {
        $theme = PhilUx::builder()->theme(['--phil-color-text' => 'var(--phil-color-surface)']);

        self::assertFalse($theme->isAccessible());
        self::assertSame(1.0, $theme->violations[0]->ratio);
        $this->expectException(InaccessibleTheme::class);
        $theme->css();
    }

    public function testAPreviewDeclaresAgainWhatReadsAnOverride(): void
    {
        $sheet = TokenSheet::fromCss('--phil-c: var( --phil-b); --phil-b: light-dark(var(--phil-a), red); --phil-a: blue; --phil-x: var(--phil-y); --phil-y: 1; --phil-ab: var(--phil-a-b);');

        self::assertSame(
            "main .preview {\n    --phil-a: blue;\n    --phil-b: light-dark(var(--phil-a), red);\n    --phil-c: var( --phil-b);\n}\n",
            new Theme(['--phil-a' => 'blue'], [$this->violation()], $sheet)->scopedCss('main .preview'),
        );
    }

    public function testAPreviewOfACycleEnds(): void
    {
        $sheet = TokenSheet::fromCss('--phil-a: var(--phil-b); --phil-b: var(--phil-a);');

        self::assertSame("#x {\n    --phil-a: var(--phil-b);\n    --phil-b: var(--phil-a);\n}\n", new Theme(['--phil-a' => 'var(--phil-b)'], [], $sheet)->scopedCss('#x'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedSelectors(): iterable
    {
        foreach (['', ' ', 'a{', 'a}', 'a;', '</style>', '@media', 'a\\', 'a/**/'] as $selector) {
            yield '"'.$selector.'"' => [$selector];
        }
    }

    #[DataProvider('refusedSelectors')]
    public function testRefusesASelectorThatIsNotOne(string $selector): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Theme([], [], TokenSheet::fromCss(''))->scopedCss($selector);
    }

    public function testTheRuleGivenIsTheOneThatChecks(): void
    {
        self::assertTrue(new Theme([], [], TokenSheet::fromCss(''))->isAccessible());
        self::assertFalse(new Theme([], [$this->violation()], TokenSheet::fromCss(''))->isAccessible());
    }

    private function violation(): Violation
    {
        return new Violation('--phil-a', '--phil-b', null, 1.0, ContrastRule::TEXT, 'too low');
    }
}
