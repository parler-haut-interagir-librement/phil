<?php

declare(strict_types=1);

namespace Phil\CustomFields\Tests\Unit;

use Phil\CustomFields\Condition;
use Phil\CustomFields\Exception\InvalidDefinition;
use Phil\CustomFields\Exception\InvalidEncoding;
use Phil\CustomFields\Exception\InvalidInput;
use Phil\CustomFields\Field;
use Phil\CustomFields\FieldSet;
use Phil\CustomFields\FieldType;
use Phil\CustomFields\JsonCodec;
use Phil\CustomFields\Kit;
use Phil\CustomFields\Kits;
use Phil\CustomFields\Relation;
use Phil\CustomFields\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(JsonCodec::class)]
#[CoversClass(InvalidEncoding::class)]
final class JsonCodecTest extends TestCase
{
    private const string FIELD = '{"key":"a","type":"text","label":"A","required":false,"default":null,"choices":[],"min":null,"max":null,"scale":2,"formula":null,"visibility":"public","permission":null,"section":null}';

    public function testAFieldSetEncodesEveryMember(): void
    {
        $set = new FieldSet([
            new Field('size', FieldType::Choice, 'Taille', true, 'M', ['S', 'M'], visibility: Visibility::Restricted, permission: 'p', section: 'Détails'),
            new Field('price', FieldType::Decimal, 'Price', min: 0.0, max: 100, scale: 3),
            new Field('total', FieldType::Formula, 'Total', formula: 'price * 2 + sum(lines.qty)'),
        ], [new Relation('lines', new FieldSet([new Field('qty', FieldType::Integer, 'Qty')]))]);

        self::assertSame(
            '{"v":1,"fields":['
            .'{"key":"size","type":"choice","label":"Taille","required":true,"default":"M","choices":["S","M"],"min":null,"max":null,"scale":2,"formula":null,"visibility":"restricted","permission":"p","section":"Détails"},'
            .'{"key":"price","type":"decimal","label":"Price","required":false,"default":null,"choices":[],"min":0.0,"max":100,"scale":3,"formula":null,"visibility":"public","permission":null,"section":null},'
            .'{"key":"total","type":"formula","label":"Total","required":false,"default":null,"choices":[],"min":null,"max":null,"scale":2,"formula":"price * 2 + sum(lines.qty)","visibility":"public","permission":null,"section":null}'
            .'],"relations":[{"name":"lines","fields":{"fields":[{"key":"qty","type":"integer","label":"Qty","required":false,"default":null,"choices":[],"min":null,"max":null,"scale":2,"formula":null,"visibility":"public","permission":null,"section":null}],"relations":[]}}]}',
            new JsonCodec()->encodeFieldSet($set),
        );
    }

    public function testAFieldSetReadsBack(): void
    {
        $codec = new JsonCodec();
        $set = new FieldSet([
            new Field('tags', FieldType::MultiChoice, 'Tags', false, ['b'], ['a', 'b'], 1, 2),
            new Field('start', FieldType::Date, 'Start', min: '2026-01-01', max: '2026-12-31', visibility: Visibility::Internal),
            new Field('ratio', FieldType::Decimal, 'Ratio', default: '0.5', min: -1.5, max: 1.5),
            new Field('t', FieldType::Formula, 'T', formula: 'ratio', visibility: Visibility::Public),
        ], [new Relation('a', new FieldSet([], [new Relation('b', new FieldSet([], [new Relation('c', new FieldSet())]))]))]);

        $decoded = $codec->decodeFieldSet($codec->encodeFieldSet($set));

        self::assertEquals($set, $decoded);
        self::assertSame($codec->encodeFieldSet($set), $codec->encodeFieldSet($decoded));
    }

    public function testKitsReadBack(): void
    {
        $codec = new JsonCodec();
        $kits = new Kits([
            new Kit('safety', 'Sécurité', [new Field('hours', FieldType::Integer, 'Hours', default: 3)], ['health', 'safety']),
            new Kit('extra', 'Extra', [new Field('note', FieldType::LongText, 'Note', max: 500)]),
        ]);
        $json = $codec->encodeKits($kits);

        self::assertStringStartsWith('{"v":1,"kits":[{"name":"safety","label":"Sécurité","categories":["health","safety"],"fields":[{"key":"hours",', $json);
        self::assertEquals($kits, $codec->decodeKits($json));
        self::assertSame($json, $codec->encodeKits($codec->decodeKits($json)));
        self::assertSame('{"v":1,"kits":[]}', $codec->encodeKits(new Kits()));
        self::assertEquals(new Kits(), $codec->decodeKits('{"v":1,"kits":[]}'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInvalidFieldSets(): iterable
    {
        $field = self::FIELD;

        yield 'not JSON' => ['{', 'The definition is not JSON'];
        yield 'not an object' => ['[1]', 'The field set is not an object'];
        yield 'a scalar' => ['1', 'The field set is not an object'];
        yield 'empty object' => ['{}', 'The field set has the members v, fields, relations'];
        yield 'unknown member' => ['{"v":1,"fields":[],"relations":[],"x":1}', 'has the members'];
        yield 'missing member' => ['{"v":1,"fields":[]}', 'has the members'];
        yield 'other version' => ['{"v":2,"fields":[],"relations":[]}', 'reads version 1'];
        yield 'version as text' => ['{"v":"1","fields":[],"relations":[]}', 'reads version 1'];
        yield 'fields not a list' => ['{"v":1,"fields":{"a":1},"relations":[]}', '"fields" is not a list'];
        yield 'fields as text' => ['{"v":1,"fields":"a","relations":[]}', '"fields" is not a list'];
        yield 'relations not a list' => ['{"v":1,"fields":[],"relations":1}', '"relations" is not a list'];
        yield 'field not an object' => ['{"v":1,"fields":[1],"relations":[]}', 'A field is not an object'];
        yield 'field as a list' => ['{"v":1,"fields":[[1]],"relations":[]}', 'A field is not an object'];
        yield 'field missing a member' => ['{"v":1,"fields":[{"key":"a"}],"relations":[]}', 'A field has the members'];
        yield 'unknown type' => ['{"v":1,"fields":['.str_replace('"text"', '"url"', $field).'],"relations":[]}', 'A field type is unknown'];
        yield 'type not a string' => ['{"v":1,"fields":['.str_replace('"text"', '1', $field).'],"relations":[]}', 'A field type is not a string'];
        yield 'unknown visibility' => ['{"v":1,"fields":['.str_replace('"public"', '"open"', $field).'],"relations":[]}', 'A visibility is unknown'];
        yield 'required not a boolean' => ['{"v":1,"fields":['.str_replace('"required":false', '"required":0', $field).'],"relations":[]}', 'boolean "required"'];
        yield 'scale not whole' => ['{"v":1,"fields":['.str_replace('"scale":2', '"scale":2.0', $field).'],"relations":[]}', 'whole "scale"'];
        yield 'choices not a list' => ['{"v":1,"fields":['.str_replace('"choices":[]', '"choices":"a"', $field).'],"relations":[]}', '"choices" is not a list'];
        yield 'choice not a string' => ['{"v":1,"fields":['.str_replace('"choices":[]', '"choices":[1]', $field).'],"relations":[]}', 'A choice is not a string'];
        yield 'key not a string' => ['{"v":1,"fields":['.str_replace('"key":"a"', '"key":1', $field).'],"relations":[]}', 'A key is not a string'];
        yield 'label not a string' => ['{"v":1,"fields":['.str_replace('"label":"A"', '"label":null', $field).'],"relations":[]}', 'A label is not a string'];
        yield 'bound not a value' => ['{"v":1,"fields":['.str_replace('"min":null', '"min":true', $field).'],"relations":[]}', 'A bound is a number'];
        yield 'maximum not a value' => ['{"v":1,"fields":['.str_replace('"max":null', '"max":[]', $field).'],"relations":[]}', 'A bound is a number'];
        yield 'default an object' => ['{"v":1,"fields":['.str_replace('"default":null', '"default":{"a":1}', $field).'],"relations":[]}', '"A default" is not a list'];
        yield 'formula not a string' => ['{"v":1,"fields":['.str_replace('"formula":null', '"formula":1', $field).'],"relations":[]}', 'A formula is not a string'];
        yield 'permission not a string' => ['{"v":1,"fields":['.str_replace('"permission":null', '"permission":1', $field).'],"relations":[]}', 'A permission is not a string'];
        yield 'section not a string' => ['{"v":1,"fields":['.str_replace('"section":null', '"section":1', $field).'],"relations":[]}', 'A section is not a string'];
        yield 'field refused' => ['{"v":1,"fields":['.str_replace('"key":"a"', '"key":"A"', $field).'],"relations":[]}', 'The definition is refused: A key is'];
        yield 'field set refused' => ['{"v":1,"fields":['.$field.','.$field.'],"relations":[]}', 'The definition is refused: The key "a" is given twice'];
        yield 'relation not an object' => ['{"v":1,"fields":[],"relations":[1]}', 'A relation is not an object'];
        yield 'relation fields not an object' => ['{"v":1,"fields":[],"relations":[{"name":"r","fields":[]}]}', 'A related field set has the members'];
        yield 'relation name not a string' => ['{"v":1,"fields":[],"relations":[{"name":1,"fields":{"fields":[],"relations":[]}}]}', 'A relation name is not a string'];
        yield 'relation name refused' => ['{"v":1,"fields":[],"relations":[{"name":"R","fields":{"fields":[],"relations":[]}}]}', 'The definition is refused: A relation name is'];
        yield 'relations too deep' => ['{"v":1,"fields":[],"relations":[{"name":"a","fields":{"fields":[],"relations":[{"name":"b","fields":{"fields":[],"relations":[{"name":"c","fields":{"fields":[],"relations":[{"name":"d","fields":{"fields":[],"relations":[]}}]}}]}}]}}]}', 'Relations nest at most 3 levels'];
        yield 'JSON too deep' => [str_repeat('[', 17).str_repeat(']', 17), 'Maximum stack depth exceeded'];
    }

    #[DataProvider('provideInvalidFieldSets')]
    public function testItRefusesAFieldSet(string $json, string $message): void
    {
        try {
            new JsonCodec()->decodeFieldSet($json);
            self::fail('The field set was decoded.');
        } catch (InvalidEncoding $invalidEncoding) {
            self::assertStringContainsString($message, $invalidEncoding->getMessage());
        }
    }

    public function testARefusedDefinitionKeepsItsCause(): void
    {
        try {
            new JsonCodec()->decodeFieldSet('{"v":1,"fields":['.str_replace('"key":"a"', '"key":"A"', self::FIELD).'],"relations":[]}');
            self::fail('The field set was decoded.');
        } catch (InvalidEncoding $invalidEncoding) {
            self::assertInstanceOf(InvalidDefinition::class, $invalidEncoding->getPrevious());
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideInvalidKits(): iterable
    {
        $field = self::FIELD;

        yield 'missing kits' => ['{"v":1}', 'The kit list has the members v, kits'];
        yield 'other version' => ['{"v":0,"kits":[]}', 'reads version 1'];
        yield 'kit not an object' => ['{"v":1,"kits":[1]}', 'A kit is not an object'];
        yield 'kit missing a member' => ['{"v":1,"kits":[{"name":"a"}]}', 'A kit has the members name, label, categories, fields'];
        yield 'categories not a list' => ['{"v":1,"kits":[{"name":"a","label":"A","categories":"c","fields":[]}]}', '"categories" is not a list'];
        yield 'category not a string' => ['{"v":1,"kits":[{"name":"a","label":"A","categories":[1],"fields":[]}]}', 'A category is not a string'];
        yield 'name not a string' => ['{"v":1,"kits":[{"name":1,"label":"A","categories":[],"fields":['.$field.']}]}', 'A kit name is not a string'];
        yield 'label not a string' => ['{"v":1,"kits":[{"name":"a","label":1,"categories":[],"fields":['.$field.']}]}', 'A kit label is not a string'];
        yield 'fields not a list' => ['{"v":1,"kits":[{"name":"a","label":"A","categories":[],"fields":1}]}', '"fields" is not a list'];
        yield 'kit refused' => ['{"v":1,"kits":[{"name":"a","label":"A","categories":[],"fields":[]}]}', 'The definition is refused: A kit brings'];
        yield 'kits refused' => ['{"v":1,"kits":[{"name":"a","label":"A","categories":[],"fields":['.$field.']},{"name":"a","label":"A","categories":[],"fields":['.$field.']}]}', 'The definition is refused: The kit "a" is given twice'];
        yield 'kits not a list' => ['{"v":1,"kits":{"a":1}}', '"kits" is not a list'];
    }

    #[DataProvider('provideInvalidKits')]
    public function testItRefusesKits(string $json, string $message): void
    {
        try {
            new JsonCodec()->decodeKits($json);
            self::fail('The kits were decoded.');
        } catch (InvalidEncoding $invalidEncoding) {
            self::assertStringContainsString($message, $invalidEncoding->getMessage());
        }
    }

    public function testTheSizeIsBounded(): void
    {
        $json = '{"v":1,"fields":[],"relations":[]}'.str_repeat(' ', 30);

        self::assertEquals(new FieldSet(), new JsonCodec(64)->decodeFieldSet($json));

        try {
            new JsonCodec(64)->decodeFieldSet($json.' ');
            self::fail('The JSON was read.');
        } catch (InvalidEncoding $invalidEncoding) {
            self::assertSame('The codec reads at most 64 bytes.', $invalidEncoding->getMessage());
        }

        self::assertInstanceOf(JsonCodec::class, new JsonCodec(64_000_000));

        foreach ([63, 64_000_001] as $bound) {
            try {
                new JsonCodec($bound);
                self::fail('The bound was accepted.');
            } catch (InvalidInput $invalidInput) {
                self::assertSame('The codec reads from 64 bytes to 64,000,000 bytes.', $invalidInput->getMessage());
            }
        }
    }

    public function testTheDeepestRelationsAreRead(): void
    {
        $nested = '{"v":1,"fields":[],"relations":[{"name":"r","fields":{"fields":[],"relations":[{"name":"s","fields":{"fields":[],"relations":[{"name":"t","fields":{"fields":['.str_replace('"choices":[]', '"choices":["x"]', str_replace('"text"', '"choice"', self::FIELD)).'],"relations":[]}}]}}]}}]}';
        $decoded = new JsonCodec()->decodeFieldSet($nested);

        self::assertSame(['x'], $decoded->relations['r']->target->relations['s']->target->relations['t']->target->field('a')->choices);
    }

    public function testTheCodeOfARefusalIsZero(): void
    {
        self::assertSame(0, InvalidEncoding::because('x')->getCode());
    }

    public function testTheDepthOfTheJsonIsBoundedAtSixteen(): void
    {
        try {
            new JsonCodec()->decodeFieldSet(str_repeat('[', 15).str_repeat(']', 15));
            self::fail('The JSON was decoded.');
        } catch (InvalidEncoding $invalidEncoding) {
            self::assertSame('The field set is not an object.', $invalidEncoding->getMessage());
        }

        try {
            new JsonCodec()->decodeFieldSet(str_repeat('[', 16).str_repeat(']', 16));
            self::fail('The JSON was decoded.');
        } catch (InvalidEncoding $invalidEncoding) {
            // PHP 8.6 adds where the parser stopped after the reason.
            self::assertStringStartsWith('The definition is not JSON: Maximum stack depth exceeded', $invalidEncoding->getMessage());
        }
    }

    public function testAnInvalidJsonSaysWhy(): void
    {
        try {
            new JsonCodec()->decodeFieldSet('{');
            self::fail('The JSON was decoded.');
        } catch (InvalidEncoding $invalidEncoding) {
            self::assertStringStartsWith('The definition is not JSON: ', $invalidEncoding->getMessage());
        }
    }

    public function testADeprecationAndAConditionAreWrittenOnlyWhenSet(): void
    {
        $codec = new JsonCodec();
        $set = new FieldSet([
            new Field('b', FieldType::Boolean, 'B'),
            new Field('a', FieldType::Text, 'A', removedIn: '3.0', shownWhen: new Condition('b', true)),
        ]);
        $json = $codec->encodeFieldSet($set);

        self::assertStringEndsWith('"section":null,"removedIn":"3.0","shownWhen":{"field":"b","values":[true]}}],"relations":[]}', $json);
        self::assertSame(1, substr_count($json, 'removedIn'));
        self::assertEquals($set, $codec->decodeFieldSet($json));

        $null = str_replace('"section":null}', '"section":null,"removedIn":null,"shownWhen":null}', '{"v":1,"fields":['.self::FIELD.'],"relations":[]}');
        self::assertEquals(new FieldSet([new Field('a', FieldType::Text, 'A')]), $codec->decodeFieldSet($null));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedOptions(): iterable
    {
        yield 'version not a string' => ['"removedIn":3', 'A version is not a string'];
        yield 'condition not an object' => ['"shownWhen":"b"', 'A condition is not an object'];
        yield 'condition without values' => ['"shownWhen":{"field":"b"}', 'A condition has the members field, values'];
        yield 'field not a string' => ['"shownWhen":{"field":1,"values":[1]}', 'The field of a condition is not a string'];
        yield 'values not a list' => ['"shownWhen":{"field":"b","values":1}', '"values" is not a list'];
        yield 'value null' => ['"shownWhen":{"field":"b","values":[null]}', 'A value of a condition is a string, a number or a boolean'];
        yield 'no value' => ['"shownWhen":{"field":"b","values":[]}', 'The definition is refused: A condition names from 1'];
        yield 'loop' => ['"shownWhen":{"field":"a","values":["x"]}', 'The definition is refused: The condition depends on itself'];
        yield 'unknown member' => ['"other":1', 'A field has the members'];
    }

    #[DataProvider('refusedOptions')]
    public function testRefusesABadDeprecationOrCondition(string $member, string $message): void
    {
        $this->expectException(InvalidEncoding::class);
        $this->expectExceptionMessageIsOrContains($message);

        new JsonCodec()->decodeFieldSet('{"v":1,"fields":['.substr(self::FIELD, 0, -1).','.$member.'}],"relations":[]}');
    }
}
