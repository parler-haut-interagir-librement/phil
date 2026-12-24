<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\TwigFilter;

/**
 * `Preview`: the scene of an example in a scheme of its own, its code escaped or coloured, or a page in a frame.
 */
#[CoversNothing]
final class PreviewTest extends KitTestCase
{
    public function testAnExampleIsNamedByItsTitleAndItsSceneHasASchemeOfItsOwn(): void
    {
        $html = $this->render('<twig:Preview id="a" :title="title" theme="dark" :level="2" class="extra"><b>Scene</b></twig:Preview>', ['title' => 'Save & <go>']);

        self::assertStringStartsWith('<section id="a" data-slot="preview" aria-labelledby="a-title" class="extra">', $html);
        self::assertStringContainsString('<h2 id="a-title" data-slot="preview-title">Save &amp; &lt;go&gt;</h2>', $html);
        self::assertStringContainsString('data-theme-switcher-scope-value="a-stage"', $html);
        self::assertStringContainsString('name="a-theme" value="dark" checked', $html);
        self::assertStringContainsString('<div id="a-stage" data-slot="preview-stage" data-theme="dark"><b>Scene</b></div></section>', $html);
        self::assertStringNotContainsString('<details', $html);
        self::assertStringNotContainsString('data-controller="preview"', $html);
    }

    public function testTheSceneIsSaidInItsLanguage(): void
    {
        self::assertStringContainsString('<div id="a-stage" data-slot="preview-stage" data-theme="light" lang="en">x</div>', $this->render('<twig:Preview id="a" title="A" lang="en">x</twig:Preview>'));
        self::assertStringContainsString('<div id="a-stage" data-slot="preview-stage" data-theme="light">x</div>', $this->render('<twig:Preview id="a" title="A">x</twig:Preview>'));
    }

    public function testTheCodeIsTextFoldedAndCopied(): void
    {
        $html = $this->render('<twig:Preview id="a" title="A" :code="code">x</twig:Preview>', ['code' => '<script>alert("1")</script>']);

        self::assertStringContainsString('<details data-slot="collapsible"><summary data-slot="collapsible-trigger" id="a-label">Code</summary>', $html);
        self::assertStringContainsString('<pre tabindex="0" role="region" aria-labelledby="a-label a-title"><code id="a-code">&lt;script&gt;alert(&quot;1&quot;)&lt;/script&gt;</code></pre>', $html);
        self::assertStringContainsString('data-copy-button-source-value="#a-code"', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringContainsString('<details data-slot="collapsible" open>', $this->render('<twig:Preview id="a" title="A" code="x" :isOpen="true">x</twig:Preview>'));
    }

    public function testTheCodeIsColouredInItsLanguageWhereTheFilterIsThere(): void
    {
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);
        $twig->setCache(false);
        $twig->addFilter(new TwigFilter('highlight', static fn (string $code, string $language): string => '<i class="'.$language.'">'.htmlspecialchars($code, \ENT_QUOTES).'</i>', ['is_safe' => ['html']]));

        self::assertStringContainsString('<code id="a-code"><i class="php">&lt;?php</i></code>', $this->render('<twig:Preview id="a" title="A" code="<?php" language="php">x</twig:Preview>'));
    }

    public function testAPageInAFrameHasItsHandleAndItsButtonsHiddenUntilTheControllerRuns(): void
    {
        $html = $this->render('<twig:Preview id="a" title="A" :src="src">ignored</twig:Preview>', ['src' => '/frame?a=1&b="2"']);

        self::assertStringContainsString('data-preview-width-label-value="{width} pixels"', $html);
        self::assertStringContainsString('data-controller="preview"', $html);
        self::assertStringContainsString('data-action="theme-switcher:change-&gt;preview#paint"', $html);
        self::assertStringContainsString('<div data-slot="button-group" role="group" aria-label="Width of the example" hidden data-preview-target="sizes">', $html);
        self::assertStringContainsString('data-preview-size-param="320" data-action="preview#size">320 pixels</button>', $html);
        self::assertStringContainsString('data-preview-size-param="768" data-action="preview#size">768 pixels</button>', $html);
        self::assertStringContainsString('data-preview-size-param="0" data-action="preview#size">Full width</button>', $html);
        self::assertStringContainsString('<iframe id="a-frame" src="/frame?a=1&amp;b=&quot;2&quot;" title="A"', $html);
        self::assertStringContainsString('role="separator" tabindex="0" aria-orientation="vertical" aria-label="Resize the example" aria-controls="a-frame" hidden', $html);
        self::assertStringNotContainsString('ignored', $html);
    }

    public function testTwoExamplesOnOnePageShareNoIdentifierNorName(): void
    {
        $html = $this->render('<twig:Preview id="a" title="A" code="x" src="/a" /><twig:Preview id="b" title="B" code="x" src="/b" />');
        preg_match_all('/\sid="([^"]+)"/', $html, $ids);
        preg_match_all('/\sname="([^"]+)"/', $html, $names);

        self::assertCount(12, $ids[1]);
        self::assertSame($ids[1], array_values(array_unique($ids[1])));
        self::assertSame(['a-theme', 'a-theme', 'b-theme', 'b-theme'], $names[1]);
    }

    #[DataProvider('broken')]
    public function testAnExampleThatIsWrongFailsTheRendering(string $props): void
    {
        $this->expectException(RuntimeError::class);

        $this->render('<twig:Preview '.$props.'>x</twig:Preview>');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function broken(): iterable
    {
        yield 'without an identifier' => ['title="A"'];
        yield 'without a title' => ['id="a"'];
        yield 'in an unknown scheme' => ['id="a" title="A" theme="sepia"'];
    }
}
