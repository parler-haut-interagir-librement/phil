<?php

declare(strict_types=1);

namespace Phil\EnumsBundle\Tests\Unit\Infrastructure;

use Phil\Enums\Attribute\Group;
use Phil\EnumsBundle\Application\Presentation\Color;
use Phil\EnumsBundle\Infrastructure\ExpressionLanguage\EnumsExpressionProvider;
use Phil\EnumsBundle\Tests\Unit\Fixture\Delivery;
use Phil\EnumsBundle\Tests\Unit\Fixture\Shape;
use Phil\EnumsBundle\Tests\Unit\Outside\Untouched;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\ExpressionLanguage\ConstantFunctionProvider;
use Symfony\Component\ExpressionLanguage\Exception\InvalidArgumentException;
use Symfony\Component\ExpressionLanguage\Exception\RuntimeException;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;

#[CoversClass(EnumsExpressionProvider::class)]
final class EnumsExpressionProviderTest extends TestCase
{
    private const string FIXTURES = 'Phil\EnumsBundle\Tests\Unit\Fixture\*';

    /** Named by `::class`, which loads nothing: only a failed refusal would load it. */
    private const string UNTOUCHED = Untouched::class;

    public function testTheFunctionsAreEvaluated(): void
    {
        $language = $this->language([self::FIXTURES]);
        $values = ['delivery' => Delivery::Ordered, 'color' => Color::class, 'enum' => Delivery::class];

        self::assertSame('grey', $language->evaluate('enum_meta(delivery, color)', $values));
        self::assertTrue($language->evaluate("enum_in_group(delivery, 'open')", $values));
        self::assertTrue($language->evaluate("enum_in_group(delivery, 'closed', 'open')", $values));
        self::assertFalse($language->evaluate("enum_in_group(delivery, 'closed')", $values));
        self::assertSame(Delivery::Shipped, $language->evaluate("enum_from('shipped', enum)", $values));
        self::assertSame(Shape::Circle, $language->evaluate("enum_from('Circle', enum)", ['enum' => Shape::class]));
        self::assertNull($language->evaluate("enum_from('circle', enum)", ['enum' => Shape::class]));
        self::assertNull($language->evaluate('enum_from(value, enum)', ['value' => ['shipped'], 'enum' => Delivery::class]));
        self::assertTrue($language->evaluate("enum_in_group(enum_from('shipped', enum), 'open')", $values));
        self::assertFalse($language->evaluate("enum_in_group(enum_from('unknown', enum), 'open')", $values));
    }

    public function testTheFunctionsCompileToPhpThatCarriesTheList(): void
    {
        $language = $this->language(['App\Enum\*']);
        $enums = var_export('{^\\\\?(?:App\\\\Enum\\\\[^:]+)$}D', true);
        $metaProperties = var_export('{^\\\\?(?:App\\\\Enum\\\\[^:]+|Phil\\\\Enums\\\\Attribute\\\\[^:]+|Phil\\\\EnumsBundle\\\\Application\\\\Presentation\\\\[^:]+)$}D', true);

        self::assertSame('\\'.EnumsExpressionProvider::class.'::inGroup($delivery, "open")', $language->compile("enum_in_group(delivery, 'open')", ['delivery']));
        self::assertSame('\\'.EnumsExpressionProvider::class.'::inGroup($delivery, "open", "closed")', $language->compile("enum_in_group(delivery, 'open', 'closed')", ['delivery']));
        self::assertSame('\\'.EnumsExpressionProvider::class.'::from($value, $enum, '.$enums.')', $language->compile('enum_from(value, enum)', ['value', 'enum']));
        self::assertSame('\\'.EnumsExpressionProvider::class.'::meta($case, $color, '.$metaProperties.')', $language->compile('enum_meta(case, color)', ['case', 'color']));
    }

    public function testTheCompiledCallsRefuseAndAllowAsTheEvaluation(): void
    {
        $allowed = '{^\\\\?(?:Phil\\\\EnumsBundle\\\\Tests\\\\Unit\\\\Fixture\\\\[^:]+)$}D';

        self::assertSame(Delivery::Shipped, EnumsExpressionProvider::from('shipped', Delivery::class, $allowed));
        self::assertSame('grey', EnumsExpressionProvider::meta(Delivery::Ordered, Color::class, '{^\\\\?(?:Phil\\\\EnumsBundle\\\\Application\\\\Presentation\\\\[^:]+)$}D'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Enum "'.self::UNTOUCHED.'" is not allowed.');

        EnumsExpressionProvider::from('secret', self::UNTOUCHED, $allowed);
    }

    public function testAnEnumOutsideTheListIsRefusedBeforeItIsLoaded(): void
    {
        self::assertFalse(enum_exists(self::UNTOUCHED, false));

        try {
            $this->language(['App\Enum\*'])->evaluate("enum_from('secret', enum)", ['enum' => self::UNTOUCHED]);
            self::fail('The enum was not refused.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('Enum "'.self::UNTOUCHED.'" is not allowed.', $runtimeException->getMessage());
        }

        self::assertFalse(enum_exists(self::UNTOUCHED, false));
    }

    public function testTheDefaultListIsTheEnumsOfTheApplication(): void
    {
        $language = new ExpressionLanguage(null, [new EnumsExpressionProvider()]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Enum "'.Delivery::class.'" is not allowed.');

        $language->evaluate("enum_from('shipped', enum)", ['enum' => Delivery::class]);
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function refusedEnums(): iterable
    {
        yield 'no list' => [[], Delivery::class];
        yield 'the namespace itself' => [['Phil\EnumsBundle\Tests\Unit\*'], 'Phil\EnumsBundle\Tests\Unit\\'];
        yield 'another namespace' => [['Phil\EnumsBundle\Tests\Unit\Ambiguous\*'], Delivery::class];
        yield 'a prefix of the name' => [['Phil\EnumsBundle\Tests\Unit\Fixture\Deliv'], Delivery::class];
        yield 'the name followed by more' => [[Delivery::class], Delivery::class.'s'];
        yield 'a case written as a class' => [[self::FIXTURES], Delivery::class.'::Shipped'];
        yield 'the scope of the expression' => [['*'], 'self::Shipped'];
        yield 'another case of letters' => [[strtolower(Delivery::class)], Delivery::class];
        yield 'a dot for any character' => [['Phil.EnumsBundle.Tests.Unit.Fixture.Delivery'], Delivery::class];
        yield 'a line after the name' => [[Delivery::class], Delivery::class."\n"];
        yield 'two backslashes' => [[Delivery::class], '\\\\'.Delivery::class];
    }

    /**
     * @param list<string> $allowed
     */
    #[DataProvider('refusedEnums')]
    public function testAnEnumIsRefused(array $allowed, string $enum): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Enum "'.$enum.'" is not allowed.');

        $this->language($allowed)->evaluate("enum_from('shipped', enum)", ['enum' => $enum]);
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function allowedEnums(): iterable
    {
        yield 'the class' => [[Delivery::class], Delivery::class];
        yield 'the class with its backslash' => [['\\'.Delivery::class], '\\'.Delivery::class];
        yield 'the namespace' => [[self::FIXTURES], Delivery::class];
        yield 'a namespace above' => [['Phil\EnumsBundle\Tests\*'], Delivery::class];
        yield 'a part of the name' => [['Phil\EnumsBundle\Tests\Unit\Fixture\Deli*'], Delivery::class];
        yield 'a star inside the name' => [['Phil\EnumsBundle\Tests\Unit\Fixture\D*y'], Delivery::class];
        yield 'the list of ConstantFunctionProvider' => [[self::FIXTURES.'::*'], Delivery::class];
        yield 'one of several' => [['App\Enum\*', Delivery::class], Delivery::class];
    }

    /**
     * @param list<string> $allowed
     */
    #[DataProvider('allowedEnums')]
    public function testAnEnumIsAllowed(array $allowed, string $enum): void
    {
        self::assertSame(Delivery::Shipped, $this->language($allowed)->evaluate("enum_from('shipped', enum)", ['enum' => $enum]));
    }

    public function testAnAllowedClassMustBeAnEnum(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('"stdClass" is not an enum.');

        $this->language(['stdClass'])->evaluate("enum_from('shipped', enum)", ['enum' => stdClass::class]);
    }

    public function testAMetaPropertyOutsideTheListIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Meta property "'.self::UNTOUCHED.'" is not allowed.');

        $this->language([self::FIXTURES])->evaluate('enum_meta(delivery, meta)', ['delivery' => Delivery::Ordered, 'meta' => self::UNTOUCHED]);
    }

    public function testTheMetaPropertiesOfThePackagesAreAlwaysAllowed(): void
    {
        $language = $this->language([]);

        self::assertSame('grey', $language->evaluate('enum_meta(delivery, meta)', ['delivery' => Delivery::Ordered, 'meta' => Color::class]));
        self::assertSame('open', $language->evaluate('enum_meta(delivery, meta)', ['delivery' => Delivery::Ordered, 'meta' => Group::class]));
    }

    public function testAnAllowedClassMustBeAMetaProperty(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('"'.Delivery::class.'" is not a meta property.');

        $this->language([self::FIXTURES])->evaluate('enum_meta(delivery, meta)', ['delivery' => Delivery::Ordered, 'meta' => Delivery::class]);
    }

    public function testAnEntryThatNamesAConstantIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('"App\Enum\Status::Open" names a constant, not a class: allow its class.');

        new EnumsExpressionProvider(['\App\Enum\Status::Open']);
    }

    public function testTheEnumFunctionOfSymfonyReadsACaseBesideThem(): void
    {
        $language = new ExpressionLanguage(null, [new ConstantFunctionProvider([self::FIXTURES.'::*']), new EnumsExpressionProvider([self::FIXTURES.'::*'])]);

        self::assertTrue($language->evaluate("enum_from('shipped', enum) === enum('Phil\\\\EnumsBundle\\\\Tests\\\\Unit\\\\Fixture\\\\Delivery::Shipped')", ['enum' => Delivery::class]));
    }

    public function testInGroupNeedsACase(): void
    {
        self::assertFalse(EnumsExpressionProvider::inGroup(null, 'open'));
        self::assertTrue(EnumsExpressionProvider::inGroup(Delivery::Shipped, 'open'));
    }

    /**
     * @param list<string> $allowed
     */
    private function language(array $allowed): ExpressionLanguage
    {
        return new ExpressionLanguage(null, [new EnumsExpressionProvider($allowed)]);
    }
}
