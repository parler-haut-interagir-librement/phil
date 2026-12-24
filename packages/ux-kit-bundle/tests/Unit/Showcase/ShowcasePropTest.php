<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit\Showcase;

use Phil\UxKitBundle\Application\Showcase\ShowcaseControl;
use Phil\UxKitBundle\Application\Showcase\ShowcaseProp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ShowcaseProp::class)]
#[CoversClass(ShowcaseControl::class)]
final class ShowcasePropTest extends TestCase
{
    /**
     * @return iterable<string, array{ShowcaseProp, list<string|int|bool|null>}>
     */
    public static function props(): iterable
    {
        yield 'a closed list' => [new ShowcaseProp('p', 'string', '', 'a', values: ['a', 'b']), ['a', 'b']];
        yield 'a boolean' => [new ShowcaseProp('p', 'bool', '', false), [false, true]];
        yield 'null by default' => [new ShowcaseProp('p', 'int|null', '', null, values: [2, 3]), [null, 2, 3]];
        yield 'null by default, beside an empty text' => [new ShowcaseProp('p', 'string|null', '', null, values: ['', 'a']), ['', 'a']];
        yield 'required' => [new ShowcaseProp('p', 'string', '', isRequired: true, values: ['a', 'b']), ['a', 'b']];
        yield 'an open type' => [new ShowcaseProp('p', 'string|null', ''), []];
        yield 'one that opens the example' => [new ShowcaseProp('p', 'bool', '', false, isClosed: true), []];
    }

    /**
     * @param list<string|int|bool|null> $choices
     */
    #[DataProvider('props')]
    public function testItsChoices(ShowcaseProp $prop, array $choices): void
    {
        self::assertSame($choices, $prop->choices());
        self::assertSame('bool' === $prop->type, $prop->isBoolean());
    }

    public function testATextOfAFormSetsTheControlOnItsChoice(): void
    {
        $columns = new ShowcaseProp('columns', 'int|null', '', null, values: [2, 3]);
        self::assertSame(3, $columns->control('3')?->value);
        self::assertInstanceOf(ShowcaseControl::class, $columns->control(''));
        self::assertNull($columns->control('')->value);
        self::assertNull($columns->control('4'));

        $loading = new ShowcaseProp('loading', 'bool', '', false);
        self::assertTrue($loading->control('1')?->value);
        self::assertFalse($loading->control('0')?->value);
        self::assertNull($loading->control('yes'));
        self::assertNull($loading->control(''));
    }

    public function testASingleChoiceIsNone(): void
    {
        self::assertNull(new ShowcaseProp('p', 'string', '', 'a', values: ['a'])->control('a'));
    }

    public function testTheDefaultIsWrittenAsInATemplate(): void
    {
        self::assertSame("'a/é'", new ShowcaseProp('p', 'string', '', 'a/é')->defaultLabel());
        self::assertSame('null', new ShowcaseProp('p', 'string|null', '')->defaultLabel());
        self::assertSame('false', new ShowcaseProp('p', 'bool', '', false)->defaultLabel());
        self::assertSame('{"a":"b/é"}', new ShowcaseProp('p', 'array', '', ['a' => 'b/é'])->defaultLabel());
    }

    public function testAControlIsWrittenAsAnAttribute(): void
    {
        $variant = new ShowcaseProp('variant', 'string', '', 'primary', values: ['primary', 'danger']);
        self::assertSame('variant="danger"', new ShowcaseControl($variant, 'danger')->attribute());
        self::assertSame('variant="danger"', new ShowcaseControl($variant, 'danger')->shortAttribute());
        self::assertSame('variant="primary"', new ShowcaseControl($variant, 'primary')->attribute());
        self::assertSame('', new ShowcaseControl($variant, 'primary')->shortAttribute());

        $columns = new ShowcaseProp('columns', 'int|null', '', null, values: [2]);
        self::assertSame(':columns="2"', new ShowcaseControl($columns, 2)->attribute());
        self::assertSame(':columns="null"', new ShowcaseControl($columns, null)->attribute());
        self::assertSame(':loading="false"', new ShowcaseControl(new ShowcaseProp('loading', 'bool', '', true), false)->shortAttribute());
    }

    public function testAControlOfThePlayground(): void
    {
        $columns = new ShowcaseProp('columns', 'int|null', '', null, values: [2, 3]);
        self::assertSame(['name' => 'columns', 'type' => 'choice', 'values' => ['', '2', '3'], 'value' => '3'], new ShowcaseControl($columns, 3)->toPlayground());

        $loading = new ShowcaseProp('loading', 'bool', '', false);
        self::assertSame(['name' => 'loading', 'type' => 'bool', 'values' => ['0', '1'], 'value' => true], new ShowcaseControl($loading, true)->toPlayground());
    }
}
