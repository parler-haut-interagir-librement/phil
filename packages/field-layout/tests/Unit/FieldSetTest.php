<?php

declare(strict_types=1);

namespace Phil\FieldLayout\Tests\Unit;

use Phil\FieldLayout\Exception\InvalidLayout;
use Phil\FieldLayout\FieldSet;
use Phil\FieldLayout\Names;
use Phil\FieldLayout\Placement;
use Phil\FormLogic\JsonLogic\JsonLogicReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A field set, imported under prefixes.
 */
#[CoversClass(FieldSet::class)]
#[CoversClass(Names::class)]
final class FieldSetTest extends TestCase
{
    public function testItIsImportedUnderAPrefix(): void
    {
        $set = new FieldSet('address', [new Placement('street'), new Placement('city', visibleWhen: new JsonLogicReader()->parse(['and' => [['var' => 'street'], ['var' => 'country']]]))]);

        self::assertSame('address', $set->name);
        self::assertCount(2, $set->placements);
        self::assertSame([0, 1], array_keys($set->placements));

        $imported = $set->import('billing_');

        self::assertSame([0, 1], array_keys($imported));
        self::assertSame(['billing_street', 'billing_city'], [$imported[0]->handle, $imported[1]->handle]);
        self::assertSame(['and' => [['var' => 'billing_street'], ['var' => 'country']]], $imported[1]->visibleWhen?->jsonLogic());
    }

    public function testItPlacesAtLeastOneField(): void
    {
        $this->expectExceptionObject(InvalidLayout::because('The field set "address" places at least one field.'));

        new FieldSet('address', []);
    }

    public function testItIsNamedByAName(): void
    {
        $this->expectException(InvalidLayout::class);
        $this->expectExceptionMessageIsOrContains('A field set is named by');

        new FieldSet('', [new Placement('a')]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badPrefixes(): iterable
    {
        yield 'empty' => [''];
        yield 'a digit first' => ['1_'];
        yield 'a dash' => ['a-'];
        yield 'a dot' => ['a.'];
        yield 'a line after' => ["a\n"];
        yield 'too long' => [str_repeat('p', 33)];
    }

    #[DataProvider('badPrefixes')]
    public function testThePrefixIsANameOfAtMost32Characters(string $prefix): void
    {
        $this->expectExceptionObject(InvalidLayout::because(\sprintf('The field set "address" is imported under a prefix of a letter or "_", then up to 31 letters, digits or "_"; "%s" is not.', $prefix)));

        new FieldSet('address', [new Placement('a')])->import($prefix);
    }

    public function testALongPrefixIsQuotedByItsFirstEightyCharacters(): void
    {
        $this->expectExceptionObject(InvalidLayout::because(\sprintf('The field set "s" is imported under a prefix of a letter or "_", then up to 31 letters, digits or "_"; "%s" is not.', str_repeat('é', 80))));

        new FieldSet('s', [new Placement('a')])->import(str_repeat('é', 100));
    }

    public function testAOneLetterPrefixIsAccepted(): void
    {
        self::assertSame('pa', new FieldSet('s', [new Placement('a')])->import('p')[0]->handle);
    }

    public function testTheLongestPrefixIsAccepted(): void
    {
        $prefix = '_'.str_repeat('p', 30).'9';

        self::assertSame($prefix.'a', new FieldSet('s', [new Placement('a')])->import($prefix)[0]->handle);
    }
}
