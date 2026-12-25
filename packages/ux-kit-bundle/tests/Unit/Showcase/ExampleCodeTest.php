<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit\Showcase;

use Phil\UxKitBundle\Application\Showcase\ExampleCode;
use Phil\UxKitBundle\Application\Showcase\ShowcaseProp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ExampleCode::class)]
final class ExampleCodeTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string|int|null}>
     */
    public static function texts(): iterable
    {
        yield 'its text' => ['<twig:Box size="lg">x</twig:Box>', 'lg'];
        yield 'in single quotes' => ["<twig:Box size='lg' />", 'lg'];
        yield 'bound to a text' => ['<twig:Box :size="\'lg\'" />', 'lg'];
        yield 'bound to a number' => ['<twig:Box :size="3" />', 3];
        yield 'on a line of its own' => ["<twig:Box\n    label=\"a > b\"\n    size=\"lg\"\n/>", 'lg'];
        yield 'not given' => ['<twig:Box />', 'sm'];
        yield 'named in the text of another' => ['<twig:Box label="a size=\'lg\' size " data-size="lg" sizes="lg" />', 'sm'];
        yield 'given to a component of a longer name first' => ['<twig:Boxes size="lg" /><twig:Box:Title size="lg" /><twig:Box/>', 'sm'];
        yield 'the first of two' => ['<twig:Box size="lg"><twig:Box size="sm" /></twig:Box>', 'lg'];
    }

    #[DataProvider('texts')]
    public function testAControlStartsFromTheValueOfTheExample(string $code, string|int|null $value): void
    {
        self::assertSame($value, new ExampleCode($code, 'Box')->control(new ShowcaseProp('size', 'string', '', 'sm', values: ['sm', 'lg', 3]))?->value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function withoutControl(): iterable
    {
        yield 'an expression' => ['<twig:Box :size="size" />'];
        yield 'an expression of texts' => ['<twig:Box :size="\'s\' ~ \'m\'" />'];
        yield 'a number in an expression' => ['<twig:Box :size="3 + 1" />'];
        yield 'an expression that ends in a number' => ['<twig:Box :size="n3" />'];
        yield 'a value out of the list' => ['<twig:Box size="xl" />'];
        yield 'no value' => ['<twig:Box size />'];
        yield 'another component' => ['<twig:Card size="lg" />'];
        yield 'a null that is no choice' => ['<twig:Box :size="null" />'];
    }

    #[DataProvider('withoutControl')]
    public function testWhatNoFormCanSendHasNoControl(string $code): void
    {
        self::assertNull(new ExampleCode($code, 'Box')->control(new ShowcaseProp('size', 'string', '', 'sm', values: ['sm', 'lg', 3])));
    }

    public function testANullIsAChoiceWhereItIsTheDefault(): void
    {
        $control = new ExampleCode('<twig:Box :size="null" />', 'Box')->control(new ShowcaseProp('size', 'string|null', '', null, values: ['lg']));

        self::assertNotNull($control);
        self::assertNull($control->value);
        self::assertNull(new ExampleCode('<twig:Box />', 'Box')->control(new ShowcaseProp('size', 'string|null', '', null, values: ['lg']))?->value);
    }

    public function testABooleanIsWrittenBoundOrAlone(): void
    {
        $prop = new ShowcaseProp('loading', 'bool', '', false);
        $on = new ShowcaseProp('loading', 'bool', '', true);

        self::assertTrue(new ExampleCode('<twig:Box :loading="true" />', 'Box')->control($prop)?->value);
        self::assertTrue(new ExampleCode('<twig:Box loading/>', 'Box')->control($prop)?->value);
        self::assertFalse(new ExampleCode('<twig:Box :loading="false" />', 'Box')->control($on)?->value);
        self::assertFalse(new ExampleCode('<twig:Box />', 'Box')->control($prop)?->value);
        self::assertTrue(new ExampleCode('<twig:Box />', 'Box')->control($on)?->value);
        // A text is true for Twig whatever it says: neither is a value of a form.
        self::assertNull(new ExampleCode('<twig:Box loading="false" />', 'Box')->control($prop));
        self::assertNull(new ExampleCode('<twig:Box loading="true" />', 'Box')->control($prop));
        self::assertNull(new ExampleCode('<twig:Box :loading="busy" />', 'Box')->control($prop));
    }

    public function testARequiredPropLeftOutAndADefaultThatIsNoTextHaveNoControl(): void
    {
        $code = new ExampleCode('<twig:Box />', 'Box');

        self::assertNull($code->control(new ShowcaseProp('size', 'string', '', isRequired: true, values: ['', 'lg'])));
        self::assertNull($code->control(new ShowcaseProp('size', 'array', '', [], values: ['', 'lg'])));
    }

    public function testAnAttributeTakesThePlaceOfThatOfTheExample(): void
    {
        $code = new ExampleCode("<twig:Box\n    label=\"the size\"\n    size=\"sm\"\n    loading\n/><twig:Box size=\"sm\">x</twig:Box>", 'Box');

        self::assertSame(
            "<twig:Box\n    label=\"the size\" size=\"lg\"\n/><twig:Box size=\"sm\">x</twig:Box>",
            $code->with(['size' => 'size="lg"', 'loading' => ''])->code,
        );
        self::assertSame(
            "<twig:Box\n    label=\"the size\"\n    loading\n/><twig:Box>x</twig:Box>",
            $code->with(['size' => ''], true)->code,
        );
        self::assertSame('<twig:Box a="$1" b="b"/>', new ExampleCode('<twig:Box/>', 'Box')->with(['a' => 'a="$1"', 'b' => 'b="b"'])->with([])->code);
    }

    public function testANameIsReadAsItself(): void
    {
        self::assertNull(new ExampleCode('<twig:Boxes size="lg"/>', 'Box..')->control(new ShowcaseProp('size', 'string', '', 'sm', values: ['sm', 'lg'])));
        self::assertFalse(new ExampleCode('<twig:Box size="lg"/>', 'Box')->writes('s.ze'));
    }

    public function testAnAttributeIsWrittenOrNot(): void
    {
        $code = new ExampleCode('<twig:Box id="a" label="size"/>', 'Box');

        self::assertTrue($code->writes('id'));
        self::assertFalse($code->writes('size'));
    }
}
