<?php

declare(strict_types=1);

namespace Phil\UxCss\Tests\Unit\Stylesheet;

use Phil\UxCss\Color\Oklch;
use Phil\UxCss\Contrast\ContrastRule;
use Phil\UxCss\Token\Scheme;
use Phil\UxCss\Token\TokenSheet;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The colours of the brands, css/social.css: one per kind of address of phil/url, an icon painted by `data-url-type`,
 * and a halo where the brand alone would vanish on the surface.
 */
#[CoversNothing]
final class SocialTest extends TestCase
{
    private const string CSS = __DIR__.'/../../../css/';

    /**
     * The values of `Phil\Url\KnownUrlType`, less `website`, which is no brand; phil/ux-css does not require phil/url.
     */
    private const array KINDS = [
        'facebook', 'instagram', 'x', 'threads', 'bluesky', 'linkedin', 'tiktok', 'youtube', 'vimeo', 'twitch', 'pinterest',
        'reddit', 'tumblr', 'flickr', 'discord', 'github', 'spotify', 'soundcloud', 'bandcamp', 'patreon', 'kickstarter',
        'etsy', 'linktree', 'wikipedia', 'mastodon',
    ];

    /**
     * The brands Open Props names, whose colour is its own; the others follow each platform's guidelines.
     */
    private const array OPEN_PROPS = [
        'facebook' => '#0866FF', 'youtube' => '#FF0000', 'twitch' => '#9146FF', 'pinterest' => '#E60023',
        'reddit' => '#FF4500', 'discord' => '#5865F2', 'spotify' => '#1ED760', 'tiktok' => '#FE2C55',
    ];

    public function testEachKindOfAddressHasTheColourOfItsBrandInOklchInSrgb(): void
    {
        $sheet = $this->sheet();

        foreach (self::KINDS as $kind) {
            $colour = $sheet->resolve('--phil-social-'.$kind, Scheme::Light);

            self::assertInstanceOf(Oklch::class, $colour, $kind);
            self::assertTrue($colour->isInSrgbGamut(), $kind);
            self::assertSame(1.0, $colour->alpha, $kind);
        }

        self::assertFalse($sheet->has('--phil-social-website'));
    }

    public function testTheColoursOfOpenPropsAreKept(): void
    {
        $css = $this->read();

        foreach (self::OPEN_PROPS as $kind => $hex) {
            self::assertMatchesRegularExpression('/--phil-social-'.$kind.': oklch\([^)]+\); \/\* '.$hex.', Open Props/', $css, $kind);
        }

        self::assertStringContainsString('Open Props (MIT License', $css);
    }

    public function testInstagramTakesTheColourMetaGivesItAfterSimpleIcons(): void
    {
        $css = $this->read();

        self::assertMatchesRegularExpression('/--phil-social-instagram: oklch\([^)]+\); \/\* #FF0069, [^*]*Simple Icons/', $css);
        self::assertStringContainsString('Simple Icons (CC0-1.0', $css);
    }

    public function testEachColourIsTheHexadecimalValueWrittenBesideIt(): void
    {
        preg_match_all('/--phil-social-([a-z]+): (oklch\([^)]+\)); \/\* #([0-9A-F]{6}),/', $this->read(), $colours, \PREG_SET_ORDER);

        self::assertSame(self::KINDS, array_column($colours, 1));

        foreach ($colours as [, $kind, $value, $hex]) {
            $linear = Oklch::fromCss($value)->toLinearSrgb();

            foreach (sscanf($hex, '%2x%2x%2x') ?? [] as $index => $channel) {
                self::assertIsInt($channel);
                // Three decimals of OKLCH move a channel by up to four steps of 255.
                self::assertEqualsWithDelta($channel, $this->encoded($linear[$index]), 4.0, $kind.' #'.$hex);
            }
        }
    }

    public function testAnIconStaysVisibleOnTheSurfaceOfEachScheme(): void
    {
        $sheet = $this->sheet();

        foreach (self::KINDS as $kind) {
            foreach (Scheme::cases() as $scheme) {
                $surface = $sheet->resolve('--phil-color-surface', $scheme);
                $brand = $sheet->resolve('--phil-social-'.$kind, $scheme);
                $halo = $sheet->resolve('--phil-social-'.$kind.'-halo', $scheme);

                self::assertInstanceOf(Oklch::class, $surface);
                self::assertInstanceOf(Oklch::class, $brand);

                if ($brand->contrastWith($surface) >= ContrastRule::NON_TEXT) {
                    self::assertTrue(!$halo instanceof Oklch || 0.0 === $halo->alpha, \sprintf('%s needs no halo in %s', $kind, $scheme->name));

                    continue;
                }

                self::assertInstanceOf(Oklch::class, $halo, \sprintf('%s vanishes in %s without a halo', $kind, $scheme->name));
                self::assertGreaterThanOrEqual(ContrastRule::NON_TEXT, $halo->contrastWith($surface), $kind);
                self::assertStringContainsString(
                    \sprintf("[data-url-type=\"%s\"] {\n        --phil-social: var(--phil-social-%s);\n        --phil-social-halo: var(--phil-social-%s-halo);", $kind, $kind, $kind),
                    $this->read(),
                );
            }
        }
    }

    public function testTheKindDressesTheIconOnlyNeverTheText(): void
    {
        $css = $this->read();

        foreach (self::KINDS as $kind) {
            self::assertStringContainsString(\sprintf("[data-url-type=\"%s\"] {\n        --phil-social: var(--phil-social-%s);", $kind, $kind), $css);
        }

        $rules = (string) preg_replace('#/\*.*?\*/#s', '', $css);
        preg_match_all('/^\s*color:\s*([^;]+);/m', $rules, $colours);

        self::assertSame(['var(--phil-social)', 'CanvasText'], $colours[1], 'only the svg of the icon takes a colour');
        self::assertStringContainsString(":where([data-url-type]) svg {\n        color: var(--phil-social);", $css);
        self::assertStringNotContainsString('background', $rules, 'a brand is never a fill under text');
    }

    public function testTheSheetComesAfterPhilUxInItsLayers(): void
    {
        $css = (string) preg_replace('#/\*.*?\*/#s', '', $this->read());

        self::assertStringStartsWith('@layer phil.palette {', ltrim($css));
        self::assertStringContainsString("\n@layer phil.components {", $css);
        self::assertStringContainsString('--phil-social: currentcolor;', $css);
        self::assertStringContainsString('@media (forced-colors: active)', $css);
        self::assertStringNotContainsString('--phil-brand-', $css, 'the brand of the site is another token');
    }

    public function testTheDistributedSheetIsTheSource(): void
    {
        self::assertFileEquals(self::CSS.'social.css', __DIR__.'/../../../dist/social.css', 'dist/social.css is stale: run php bin/build.php in the package');
    }

    /**
     * A channel of linear sRGB on the scale of 0 to 255 of a hexadecimal colour.
     */
    private function encoded(float $linear): float
    {
        $clipped = max(0.0, min(1.0, $linear));

        return 255 * ($clipped <= 0.0031308 ? 12.92 * $clipped : 1.055 * $clipped ** (1 / 2.4) - 0.055);
    }

    private function sheet(): TokenSheet
    {
        return TokenSheet::fromFiles(self::CSS.'tokens/palette.css', self::CSS.'tokens/colors.css', self::CSS.'social.css');
    }

    private function read(): string
    {
        $css = file_get_contents(self::CSS.'social.css');
        self::assertIsString($css);

        return $css;
    }
}
