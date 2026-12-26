<?php

declare(strict_types=1);

namespace Phil\ThemeBuilder\Tests\Unit\Format;

use Phil\ThemeBuilder\Exception\UnreadableThemeFile;
use Phil\ThemeBuilder\Format\DtcgFormat;
use Phil\ThemeBuilder\Format\DtcgValue;
use Phil\ThemeBuilder\Format\ImportedTheme;
use Phil\ThemeBuilder\Format\SkipReason;
use Phil\ThemeBuilder\Tests\Unit\PhilUx;
use Phil\ThemeBuilder\Tests\Unit\Refusal;
use Phil\ThemeBuilder\ThemeBuilder;
use Phil\UxCss\Token\DesignTokens;
use Phil\UxCss\Token\Scheme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DtcgFormat::class)]
#[CoversClass(DtcgValue::class)]
#[CoversClass(ImportedTheme::class)]
#[CoversClass(SkipReason::class)]
#[CoversClass(UnreadableThemeFile::class)]
final class DtcgFormatTest extends TestCase
{
    /** A sheet of every type of the format, so that a token of each is an override. */
    private const string SITE = '
        --phil-space: 1rem; --phil-lead: 2; --phil-ease-out: cubic-bezier(0, 0, 1, 1); --phil-motion-fast: 1ms;
        --phil-05: 3; --phil-weight-bold: 700; --phil-font-body: serif; --phil-x: oklch(0 0 0);
    ';

    public function testAPaletteReadsBackAsItWasWritten(): void
    {
        $format = new DtcgFormat(PhilUx::builder());
        $theme = PhilUx::builder()->palette('#1a5fb4', '#7a3e9d')->theme;

        foreach ([false, true] as $everyToken) {
            $imported = $format->read($format->write($theme, $everyToken));

            self::assertSame([], $imported->skipped);
            self::assertTrue($imported->theme->isAccessible());

            foreach (array_keys($theme->declarations) as $property) {
                foreach (Scheme::cases() as $scheme) {
                    self::assertEquals($theme->sheet->resolve($property, $scheme), $imported->theme->sheet->resolve($property, $scheme), $property);
                }
            }

            // What phil-ux says already is not an override.
            self::assertArrayHasKey('--phil-brand-40', $imported->theme->declarations);
            self::assertArrayNotHasKey('--phil-color-brand-fill-quiet', $imported->theme->declarations);
            self::assertArrayHasKey('--phil-color-accent-fill-quiet', $imported->theme->declarations);
        }
    }

    public function testWritesTheOverridesAlone(): void
    {
        $theme = PhilUx::builder()->theme(['--phil-brand-10' => 'oklch(0.1 0.02 250)', '--phil-color-brand-fill-loud' => 'light-dark(var(--phil-brand-40), oklch(0.7 0.1 250))', '--phil-measure' => '65ch']);

        self::assertSame(<<<'JSON'
            {
                "$description": "The overrides of a theme on the tokens of phil-ux.",
                "brand": {
                    "10": {
                        "$type": "color",
                        "$value": {
                            "colorSpace": "oklch",
                            "components": [
                                0.1,
                                0.02,
                                250
                            ]
                        },
                        "$extensions": {
                            "ca.ph-il.phil-ux": {
                                "property": "--phil-brand-10",
                                "css": "oklch(0.1 0.02 250)"
                            }
                        }
                    }
                },
                "color": {
                    "brand-fill-loud": {
                        "$type": "color",
                        "$value": "{brand.40}",
                        "$extensions": {
                            "ca.ph-il.phil-ux": {
                                "property": "--phil-color-brand-fill-loud",
                                "css": "light-dark(var(--phil-brand-40), oklch(0.7 0.1 250))",
                                "dark": {
                                    "colorSpace": "oklch",
                                    "components": [
                                        0.7,
                                        0.1,
                                        250
                                    ]
                                }
                            }
                        }
                    }
                }
            }

            JSON, new DtcgFormat(PhilUx::builder())->write($theme));
    }

    public function testWritesEveryTokenAsPhilUxDoes(): void
    {
        $theme = PhilUx::builder()->palette('#1a5fb4')->theme;

        self::assertSame(DesignTokens::fromSheet($theme->sheet)->toJson(), new DtcgFormat(PhilUx::builder())->write($theme, true));
    }

    public function testAGroupOfNumbersIsAnObject(): void
    {
        $builder = PhilUx::builder('--phil-size-0: 1px; --phil-size-1: 2px;');
        $written = new DtcgFormat($builder)->write($builder->theme(['--phil-size-0' => '3px', '--phil-size-1' => '4px']));

        self::assertMatchesRegularExpression('/"size": \{\s+"0": \{/', $written);
        self::assertSame([], new DtcgFormat($builder)->read($written)->skipped);
    }

    public function testATextIsWrittenAsItIs(): void
    {
        $theme = PhilUx::builder()->theme(['--phil-font-body' => '"Émile/Ж", serif']);

        self::assertStringContainsString('"Émile/Ж"', new DtcgFormat(PhilUx::builder())->write($theme));
        self::assertSame("{\n    \"\$description\": \"The overrides of a theme on the tokens of phil-ux.\"\n}\n", new DtcgFormat(PhilUx::builder())->write(PhilUx::builder()->theme([])));
    }

    public function testTheTokensOfPhilUxOverrideNothing(): void
    {
        $tokens = \dirname(PhilUx::paths()[0], 3).'/dist/tokens.json';
        self::assertFileExists($tokens);
        $imported = new DtcgFormat(PhilUx::builder())->read((string) file_get_contents($tokens));

        self::assertSame([], $imported->theme->declarations);
        self::assertSame([], $imported->skipped);
    }

    /**
     * @return iterable<string, array{string, string, string|SkipReason}>
     */
    public static function values(): iterable
    {
        $color = 'color.text';
        yield 'oklch' => [$color, '{"$type":"color","$value":{"colorSpace":"oklch","components":[0.5,0.1,250]}}', 'oklch(0.5000 0.1000 250.00)'];
        yield 'a missing component' => [$color, '{"$type":"color","$value":{"colorSpace":"oklch","components":[0.5,0,"none"]}}', 'oklch(0.5000 0.0000 0.00)'];
        yield 'srgb' => [$color, '{"$type":"color","$value":{"colorSpace":"srgb","components":[1,0,0],"alpha":1}}', 'oklch(0.6280 0.2577 29.23)'];
        yield 'a colour as a text' => [$color, '{"$type":"color","$value":"#ff0000"}', 'oklch(0.6280 0.2577 29.23)'];
        yield 'srgb, each channel in its place' => [$color, '{"$type":"color","$value":{"colorSpace":"srgb","components":[0.1,0.5,0.9]}}', 'oklch(0.5987 0.1773 253.70)'];
        yield 'a missing lightness' => [$color, '{"$type":"color","$value":{"colorSpace":"oklch","components":["none",0,0]}}', 'oklch(0.0000 0.0000 0.00)'];
        yield 'a translucent colour as a text' => [$color, '{"$type":"color","$value":"oklch(0 0 0 / 50%)"}', SkipReason::Translucent];
        yield 'a text that is no colour' => [$color, '{"$type":"color","$value":"red"}', SkipReason::Unsupported];
        yield 'srgb above its bounds' => [$color, '{"$type":"color","$value":{"colorSpace":"srgb","components":[1.01,0,0]}}', SkipReason::OutsideSrgb];
        yield 'srgb below its bounds' => [$color, '{"$type":"color","$value":{"colorSpace":"srgb","components":[0,-0.01,0]}}', SkipReason::OutsideSrgb];
        yield 'oklch outside sRGB' => [$color, '{"$type":"color","$value":{"colorSpace":"oklch","components":[0.5,0.4,250]}}', SkipReason::OutsideSrgb];
        yield 'display-p3' => [$color, '{"$type":"color","$value":{"colorSpace":"display-p3","components":[0,0,0]}}', SkipReason::Unsupported];
        yield 'no colour space' => [$color, '{"$type":"color","$value":{"components":[0,0,0]}}', SkipReason::Unsupported];
        yield 'two components' => [$color, '{"$type":"color","$value":{"colorSpace":"srgb","components":[0,0]}}', SkipReason::Unsupported];
        yield 'components in a text' => [$color, '{"$type":"color","$value":{"colorSpace":"srgb","components":"000"}}', SkipReason::Unsupported];
        yield 'components by name' => [$color, '{"$type":"color","$value":{"colorSpace":"srgb","components":{"r":0,"g":0,"b":0}}}', 'oklch(0.0000 0.0000 0.00)'];
        yield 'the first component a text' => [$color, '{"$type":"color","$value":{"colorSpace":"srgb","components":["0",0,0]}}', SkipReason::Unsupported];
        yield 'the second component a text' => [$color, '{"$type":"color","$value":{"colorSpace":"srgb","components":[0,"0",0]}}', SkipReason::Unsupported];
        yield 'the third component a text' => [$color, '{"$type":"color","$value":{"colorSpace":"srgb","components":[0,0,true]}}', SkipReason::Unsupported];
        yield 'a number for a colour' => [$color, '{"$type":"color","$value":5}', SkipReason::Unsupported];
        yield 'half transparent' => [$color, '{"$type":"color","$value":{"colorSpace":"oklch","components":[0.5,0,0],"alpha":0.5}}', SkipReason::Translucent];
        yield 'transparent' => [$color, '{"$type":"color","$value":{"colorSpace":"oklch","components":[0.5,0,0],"alpha":0}}', SkipReason::Translucent];
        yield 'an alpha below 0' => ['color.backdrop', '{"$type":"color","$value":{"colorSpace":"oklch","components":[0.5,0,0],"alpha":-0.1}}', SkipReason::Unsupported];
        yield 'an alpha above 1' => [$color, '{"$type":"color","$value":{"colorSpace":"oklch","components":[0.5,0,0],"alpha":1.1}}', SkipReason::Unsupported];
        yield 'an alpha in a text' => [$color, '{"$type":"color","$value":{"colorSpace":"oklch","components":[0.5,0,0],"alpha":"1"}}', SkipReason::Unsupported];
        yield 'translucent where phil-ux is' => ['color.backdrop', '{"$type":"color","$value":{"colorSpace":"oklch","components":[0.5,0,0],"alpha":0.5}}', 'oklch(0.5000 0.0000 0.00 / 0.5000)'];
        yield 'transparent where phil-ux is translucent' => ['color.backdrop', '{"$type":"color","$value":{"colorSpace":"srgb","components":[0,0,0],"alpha":0}}', 'oklch(0.0000 0.0000 0.00 / 0.0000)'];
        yield 'opaque where phil-ux is translucent' => ['color.backdrop', '{"$type":"color","$value":{"colorSpace":"oklch","components":[0.5,0,0],"alpha":1}}', 'oklch(0.5000 0.0000 0.00)'];
        yield 'a huge hue' => [$color, '{"$type":"color","$value":{"colorSpace":"oklch","components":[0.5,0,1e300]}}', SkipReason::Unsupported];
        yield 'an infinite number' => [$color, '{"$type":"color","$value":{"colorSpace":"oklch","components":[1e999,0,0]}}', SkipReason::Unsupported];

        yield 'an alias' => [$color, '{"$type":"color","$value":"{brand.40}"}', 'var(--phil-brand-40)'];
        yield 'an alias without a type' => [$color, '{"$value":"{brand.40}"}', 'var(--phil-brand-40)'];
        yield 'an alias of the root of a group' => [$color, '{"$value":"{color.border.$root}"}', 'var(--phil-color-border)'];
        yield 'an alias of nothing' => [$color, '{"$value":"{brand.41}"}', SkipReason::Unknown];
        yield 'an alias of a tone of the second colour' => [$color, '{"$value":"{accent.40}"}', 'var(--phil-accent-40)'];
        yield 'an alias left open' => [$color, '{"$value":"{brand.40"}', SkipReason::Unsupported];
        yield 'an alias opened twice' => [$color, '{"$value":"{{brand.40}"}', SkipReason::Unsupported];
        yield 'an alias and something else' => [$color, '{"$value":"{brand.40}\n"}', SkipReason::Unsupported];
        yield 'an alias of CSS' => [$color, '{"$value":"{brand.40);}"}', SkipReason::Unsupported];
        yield 'an alias of a translucent colour' => [$color, '{"$value":"{color.veil}"}', SkipReason::Translucent];
        yield 'an alias of a colour translucent in a shadow' => ['color.backdrop', '{"$value":"{color.shadow}"}', 'var(--phil-color-shadow)'];

        yield 'a dark value' => [$color, '{"$type":"color","$value":"{neutral.10}","$extensions":{"ca.ph-il.phil-ux":{"dark":"{neutral.99}"}}}', 'light-dark(var(--phil-neutral-10), var(--phil-neutral-99))'];
        yield 'a dark value without a type' => [$color, '{"$value":"{neutral.10}","$extensions":{"ca.ph-il.phil-ux":{"dark":"{neutral.99}"}}}', 'light-dark(var(--phil-neutral-10), var(--phil-neutral-99))'];
        yield 'the same dark value' => [$color, '{"$value":"{neutral.10}","$extensions":{"ca.ph-il.phil-ux":{"dark":"{neutral.10}"}}}', 'var(--phil-neutral-10)'];
        yield 'a dark value that is refused' => [$color, '{"$value":"{neutral.10}","$extensions":{"ca.ph-il.phil-ux":{"dark":"{neutral.98}"}}}', SkipReason::Unknown];
        yield 'a dark value on a length' => ['space', '{"$type":"dimension","$value":{"value":1,"unit":"px"},"$extensions":{"ca.ph-il.phil-ux":{"dark":{"value":2,"unit":"px"}}}}', SkipReason::Unsupported];
        yield 'a dark value on an alias that is no colour' => ['space', '{"$value":"{lead}","$extensions":{"ca.ph-il.phil-ux":{"dark":"{05}"}}}', SkipReason::Unsupported];
        yield 'extensions of others' => [$color, '{"$value":"{neutral.10}","$extensions":{"com.example":{"dark":"{neutral.99}"}}}', 'var(--phil-neutral-10)'];
        yield 'extensions that are no object' => [$color, '{"$value":"{neutral.10}","$extensions":5}', 'var(--phil-neutral-10)'];

        yield 'pixels' => ['space', '{"$type":"dimension","$value":{"value":12.50,"unit":"px"}}', '12.5px'];
        yield 'rem, negative' => ['space', '{"$type":"dimension","$value":{"value":-0.25,"unit":"rem"}}', '-0.25rem'];
        yield 'a ten kept whole' => ['space', '{"$type":"dimension","$value":{"value":10,"unit":"rem"}}', '10rem'];
        yield 'a length that is nearly nothing' => ['space', '{"$type":"dimension","$value":{"value":-0.0000001,"unit":"rem"}}', '0rem'];
        yield 'another unit' => ['space', '{"$type":"dimension","$value":{"value":1,"unit":"em"}}', SkipReason::Unsupported];
        yield 'no unit' => ['space', '{"$type":"dimension","$value":{"value":1}}', SkipReason::Unsupported];
        yield 'a length in a text' => ['space', '{"$type":"dimension","$value":"1rem"}', SkipReason::Unsupported];
        yield 'no value' => ['space', '{"$type":"dimension","$value":{"unit":"rem"}}', SkipReason::Unsupported];
        yield 'milliseconds' => ['motion.fast', '{"$type":"duration","$value":{"value":150,"unit":"ms"}}', '150ms'];
        yield 'seconds' => ['motion.fast', '{"$type":"duration","$value":{"value":0.2,"unit":"s"}}', '0.2s'];
        yield 'a duration in pixels' => ['motion.fast', '{"$type":"duration","$value":{"value":1,"unit":"px"}}', SkipReason::Unsupported];
        yield 'a length in seconds' => ['space', '{"$type":"dimension","$value":{"value":1,"unit":"s"}}', SkipReason::Unsupported];
        yield 'a number' => ['lead', '{"$type":"number","$value":1.125}', '1.125'];
        yield 'the largest number' => ['lead', '{"$type":"number","$value":1000000}', '1000000'];
        yield 'too large a number' => ['lead', '{"$type":"number","$value":1000001}', SkipReason::Unsupported];
        yield 'too low a number' => ['lead', '{"$type":"number","$value":-1e30}', SkipReason::Unsupported];
        yield 'a number in a text' => ['lead', '{"$type":"number","$value":"1"}', SkipReason::Unsupported];

        yield 'the lightest weight' => ['weight.bold', '{"$type":"fontWeight","$value":1}', '1'];
        yield 'the heaviest weight' => ['weight.bold', '{"$type":"fontWeight","$value":1000}', '1000'];
        yield 'a weight of 0' => ['weight.bold', '{"$type":"fontWeight","$value":0}', SkipReason::Unsupported];
        yield 'a weight above 1000' => ['weight.bold', '{"$type":"fontWeight","$value":1001}', SkipReason::Unsupported];
        yield 'a weight by name' => ['weight.bold', '{"$type":"fontWeight","$value":"bold"}', SkipReason::Unsupported];

        yield 'one family' => ['font.body', '{"$type":"fontFamily","$value":"Atkinson Hyperlegible"}', '"Atkinson Hyperlegible"'];
        yield 'families' => ['font.body', '{"$type":"fontFamily","$value":["Émile 2.0","-apple-system","sans-serif"]}', '"Émile 2.0", -apple-system, sans-serif'];
        yield 'the longest family' => ['font.body', '{"$type":"fontFamily","$value":"'.str_repeat('a', 80).'"}', '"'.str_repeat('a', 80).'"'];
        yield 'too long a family' => ['font.body', '{"$type":"fontFamily","$value":"'.str_repeat('a', 81).'"}', SkipReason::Unsupported];
        yield 'a family with a quote' => ['font.body', '{"$type":"fontFamily","$value":"a\"b"}', SkipReason::Unsupported];
        yield 'a family with a semicolon' => ['font.body', '{"$type":"fontFamily","$value":"a;b"}', SkipReason::Unsupported];
        yield 'a family with a line' => ['font.body', '{"$type":"fontFamily","$value":"a\n"}', SkipReason::Unsupported];
        yield 'Apple, and a line' => ['font.body', '{"$type":"fontFamily","$value":"-apple-system\n"}', SkipReason::Unsupported];
        yield 'Apple, after something' => ['font.body', '{"$type":"fontFamily","$value":"\"-apple-system"}', SkipReason::Unsupported];
        yield 'no family' => ['font.body', '{"$type":"fontFamily","$value":[]}', SkipReason::Unsupported];
        yield 'a family that is a number' => ['font.body', '{"$type":"fontFamily","$value":[5]}', SkipReason::Unsupported];
        yield '32 families' => ['font.body', '{"$type":"fontFamily","$value":['.implode(',', array_fill(0, 32, '"a"')).']}', implode(', ', array_fill(0, 32, '"a"'))];
        yield '33 families' => ['font.body', '{"$type":"fontFamily","$value":['.implode(',', array_fill(0, 33, '"a"')).']}', SkipReason::Unsupported];
        yield '32 long families' => ['font.body', '{"$type":"fontFamily","$value":['.implode(',', array_fill(0, 32, '"'.str_repeat('a', 40).'"')).']}', SkipReason::Unsupported];
        // 27 families of 34 bytes with their quotes and separators, and one of 24: 1024 bytes exactly.
        yield 'the longest value' => ['font.body', '{"$type":"fontFamily","$value":['.implode(',', [...array_fill(0, 27, '"'.str_repeat('a', 33).'"'), '"'.str_repeat('b', 23).'"']).']}', implode(', ', [...array_fill(0, 27, '"'.str_repeat('a', 33).'"'), '"'.str_repeat('b', 23).'"'])];
        yield 'one byte too long a value' => ['font.body', '{"$type":"fontFamily","$value":['.implode(',', [...array_fill(0, 27, '"'.str_repeat('a', 33).'"'), '"'.str_repeat('b', 24).'"']).']}', SkipReason::Unsupported];

        yield 'a curve' => ['ease.out', '{"$type":"cubicBezier","$value":[0.2,-0.5,1,1.5]}', 'cubic-bezier(0.2, -0.5, 1, 1.5)'];
        yield 'a curve that starts before' => ['ease.out', '{"$type":"cubicBezier","$value":[-0.1,0,1,1]}', SkipReason::Unsupported];
        yield 'a curve that starts after' => ['ease.out', '{"$type":"cubicBezier","$value":[1.1,0,1,1]}', SkipReason::Unsupported];
        yield 'a curve that ends before' => ['ease.out', '{"$type":"cubicBezier","$value":[0,0,-0.1,1]}', SkipReason::Unsupported];
        yield 'a curve that ends after' => ['ease.out', '{"$type":"cubicBezier","$value":[0,0,1.1,1]}', SkipReason::Unsupported];
        yield 'a curve of the bounds' => ['ease.out', '{"$type":"cubicBezier","$value":[1,0,0,1]}', 'cubic-bezier(1, 0, 0, 1)'];
        yield 'a curve from the lower bound' => ['ease.out', '{"$type":"cubicBezier","$value":[0,0.5,1,1]}', 'cubic-bezier(0, 0.5, 1, 1)'];
        yield 'a curve by name' => ['ease.out', '{"$type":"cubicBezier","$value":{"a":0,"b":0.5,"c":1,"d":1}}', SkipReason::Unsupported];
        yield 'a curve of three' => ['ease.out', '{"$type":"cubicBezier","$value":[0,0,1]}', SkipReason::Unsupported];
        yield 'a curve with a text' => ['ease.out', '{"$type":"cubicBezier","$value":[0,"0",1,1]}', SkipReason::Unsupported];
        yield 'a curve that is a text' => ['ease.out', '{"$type":"cubicBezier","$value":"ease"}', SkipReason::Unsupported];

        yield 'a shadow' => ['shadow.md', '{"$type":"shadow","$value":{"offsetX":{"value":1,"unit":"px"},"offsetY":{"value":2,"unit":"px"},"blur":{"value":3,"unit":"rem"},"spread":{"value":4,"unit":"px"},"color":"{color.shadow}"}}', '1px 2px 3rem 4px var(--phil-color-shadow)'];
        yield 'two shadows' => ['shadow.md', '{"$type":"shadow","$value":[{"inset":true,"color":"#000"},{"inset":"yes","blur":{"value":3,"unit":"px"},"color":{"colorSpace":"oklch","components":[0,0,0],"alpha":0.25}}]}', 'inset 0px 0px 0px 0px oklch(0.0000 0.0000 0.00), 0px 0px 3px 0px oklch(0.0000 0.0000 0.00 / 0.2500)'];
        yield 'no shadow' => ['shadow.md', '{"$type":"shadow","$value":[]}', SkipReason::Unsupported];
        yield 'a shadow that is a text' => ['shadow.md', '{"$type":"shadow","$value":"none"}', SkipReason::Unsupported];
        yield 'a shadow without a colour' => ['shadow.md', '{"$type":"shadow","$value":{"blur":{"value":3,"unit":"px"}}}', SkipReason::Unsupported];
        yield 'a shadow of an unknown colour' => ['shadow.md', '{"$type":"shadow","$value":{"color":"{color.nope}"}}', SkipReason::Unknown];
        yield 'a shadow in seconds' => ['shadow.md', '{"$type":"shadow","$value":{"blur":{"value":3,"unit":"s"},"color":"#000"}}', SkipReason::Unsupported];
        yield '32 shadows, too long a value' => ['shadow.md', '{"$type":"shadow","$value":['.implode(',', array_fill(0, 32, '{"color":"#000"}')).']}', SkipReason::Unsupported];
        // A name of one letter keeps 32 of them under the longest value.
        yield '32 shadows' => ['shadow.md', '{"$type":"shadow","$value":['.implode(',', array_fill(0, 32, '{"color":"{x}"}')).']}', implode(', ', array_fill(0, 32, '0px 0px 0px 0px var(--phil-x)'))];
        yield 'a shadow that is a number' => ['shadow.md', '{"$type":"shadow","$value":[5]}', SkipReason::Unsupported];
        yield '33 shadows' => ['shadow.md', '{"$type":"shadow","$value":['.implode(',', array_fill(0, 33, '{"color":"{x}"}')).']}', SkipReason::Unsupported];

        yield 'another type' => ['lead', '{"$type":"gradient","$value":[]}', SkipReason::Unsupported];
        yield 'no type' => ['lead', '{"$value":2}', SkipReason::Unsupported];
        yield 'a type that is no text' => ['lead', '{"$type":5,"$value":2}', SkipReason::Unsupported];
        yield 'nothing' => ['lead', '{"$type":"number","$value":null}', SkipReason::Unsupported];
        yield 'a token no sheet declares' => ['nope', '{"$type":"number","$value":2}', SkipReason::Unknown];
        yield 'a tone of the second colour' => ['accent.40', '{"$type":"color","$value":"#1a5fb4"}', 'oklch(0.4923 0.1506 256.36)'];
        yield 'a member of the role accent' => ['color.accent-on-quiet', '{"$type":"color","$value":"#1a5fb4"}', 'oklch(0.4923 0.1506 256.36)'];
        yield 'a tone of three digits' => ['accent.400', '{"$type":"color","$value":"#1a5fb4"}', SkipReason::Unknown];
        yield 'something before the role accent' => ['x--phil-accent.40', '{"$type":"color","$value":"#1a5fb4"}', SkipReason::Unknown];
    }

    #[DataProvider('values')]
    public function testReadsAValueOrSaysWhyNot(string $path, string $token, string|SkipReason $expected): void
    {
        $document = $token;

        foreach (array_reverse(explode('.', $path)) as $name) {
            $document = '{"'.$name.'":'.$document.'}';
        }

        $imported = new DtcgFormat(PhilUx::builder(self::SITE))->read($document);
        $property = '--phil-'.str_replace('.', '-', $path);

        self::assertSame($expected instanceof SkipReason ? [] : [$property => $expected], $imported->theme->declarations);
        self::assertSame($expected instanceof SkipReason ? [$path => $expected] : [], $imported->skipped);
    }

    public function testATypeIsInheritedFromTheNearestGroup(): void
    {
        $imported = new DtcgFormat(PhilUx::builder(self::SITE))->read('{"$type":"color","$description":"A theme","space":{"$type":"dimension","$root":{"$value":{"value":2,"unit":"rem"}},"$extensions":{"$value":5}},"color":{"text":{"$value":"#000000"},"border":{"$root":{"$value":"#000"}},"lead":5}}');

        self::assertSame(
            ['--phil-space' => '2rem', '--phil-color-text' => 'oklch(0.0000 0.0000 0.00)', '--phil-color-border' => 'oklch(0.0000 0.0000 0.00)'],
            $imported->theme->declarations,
        );
        self::assertSame([], $imported->skipped);
    }

    public function testATokenNamedByANumberIsNamedSo(): void
    {
        $imported = new DtcgFormat(PhilUx::builder())->read('{"5":{"$type":"number","$value":1},"$root":{"$value":1}}');

        self::assertSame([5 => SkipReason::Unknown, '$root' => SkipReason::Unknown], $imported->skipped);
    }

    public function testANameThatEndsWithALineIsNoTone(): void
    {
        self::assertSame(["accent.40\n" => SkipReason::Unknown], new DtcgFormat(PhilUx::builder())->read('{"accent":{"40\\n":{"$type":"color","$value":"#1a5fb4"}}}')->skipped);
    }

    public function testAliasesInALoopAreReportedNotFollowed(): void
    {
        $theme = new DtcgFormat(PhilUx::builder())->read('{"color":{"text":{"$value":"{color.link}"},"link":{"$value":"{color.text}"}}}')->theme;

        self::assertCount(2, $theme->declarations);
        self::assertFalse($theme->isAccessible());
        self::assertNull($theme->violations[0]->ratio);
    }

    public function testATokenDeepInItsGroupsIsNamed(): void
    {
        $deep = static fn (int $levels): string => str_repeat('{"a":', $levels).'{"$value":1}'.str_repeat('}', $levels);
        $format = new DtcgFormat(PhilUx::builder());

        self::assertSame([substr(str_repeat('a.', 17), 0, -1) => SkipReason::Unknown], $format->read($deep(17))->skipped);
        self::assertSame([substr(str_repeat('a.', 62), 0, -1) => SkipReason::Unknown], $format->read($deep(62))->skipped);

        $this->expectException(UnreadableThemeFile::class);
        $format->read($deep(63));
    }

    /**
     * Each token under a group repeats its name: a long name and many tokens took gigabytes.
     */
    public function testAGroupWithALongNameIsNamedOnce(): void
    {
        $members = implode(',', array_map(static fn (int $number): string => '"'.$number.'":{"$value":1}', range(1, 1500)));
        $format = new DtcgFormat(PhilUx::builder());

        self::assertCount(1500, $format->read('{"'.str_repeat('a', 251).'":{'.$members.'}}')->skipped);
        self::assertSame([str_repeat('é', 128).'…' => SkipReason::Unknown], $format->read('{"'.str_repeat('é', 129).'":{'.$members.'}}')->skipped);
        self::assertSame(['a'.str_repeat('é', 127).'…' => SkipReason::Unknown], $format->read('{"a'.str_repeat('é', 128).'":{"$value":1}}')->skipped, 'Never cut inside a letter.');
        self::assertSame([str_repeat('a', 256) => SkipReason::Unknown], $format->read('{"'.str_repeat('a', 256).'":{"$value":1}}')->skipped);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherFiles(): iterable
    {
        yield 'empty' => [''];
        yield 'cut' => ['{"color":{'];
        yield 'a list' => ['[{"$value":1}]'];
        yield 'a text' => ['"color"'];
        yield 'null' => ['null'];
        yield 'not UTF-8' => ["{\"\xff\":{}}"];
    }

    #[DataProvider('otherFiles')]
    public function testRefusesAnotherFile(string $json): void
    {
        self::assertStringContainsString('one JSON object', Refusal::message(UnreadableThemeFile::class, static fn (): mixed => new DtcgFormat(PhilUx::builder())->read($json)));
    }

    public function testAnEmptyFileOverridesNothing(): void
    {
        self::assertSame([], new DtcgFormat(PhilUx::builder())->read('{}')->theme->declarations);
    }

    public function testReadsFilesUpToTheirLargestSize(): void
    {
        $format = new DtcgFormat(PhilUx::builder());

        self::assertSame([], $format->read(str_pad('{}', DtcgFormat::MAX_BYTES))->skipped);
        self::assertSame('A theme file has 524288 bytes at most.', Refusal::message(UnreadableThemeFile::class, static fn (): mixed => $format->read(str_pad('{}', DtcgFormat::MAX_BYTES + 1))));
    }

    public function testReadsTwoThousandTokensAndNoMore(): void
    {
        $file = static fn (int $tokens): string => '{'.implode(',', array_map(static fn (int $number): string => '"n'.$number.'":{"$value":1}', range(1, $tokens))).'}';
        $format = new DtcgFormat(new ThemeBuilder(['']));

        self::assertCount(2000, $format->read($file(2000))->skipped);
        self::assertSame('A theme file has 2000 tokens at most.', Refusal::message(UnreadableThemeFile::class, static fn (): mixed => $format->read($file(2001))));
    }
}
