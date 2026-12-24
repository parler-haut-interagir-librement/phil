<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit\Showcase;

use Phil\UxKitBundle\Application\RecipeNames;
use Phil\UxKitBundle\Application\Showcase\ShowcaseControl;
use Phil\UxKitBundle\Application\Showcase\ShowcaseProp;
use Phil\UxKitBundle\Application\Showcase\ShowcaseRecipe;
use Phil\UxKitBundle\Infrastructure\Showcase\ExampleRenderer;
use Phil\UxKitBundle\Tests\Functional\App\RecordingLogger;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFilter;

/**
 * On a Twig without the components, which leaves their tags as the renderer wrote them.
 */
#[CoversClass(ExampleRenderer::class)]
final class ExampleRendererTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function identifiers(): iterable
    {
        yield 'an identifier and its label' => ['<label for="a">A</label><input id="a" name="n">', '<label for="a-s">A</label><input id="a-s" name="n-s">'];
        yield 'on lines of their own' => ["<input\n    id=\"a\"\n    name=\"n\"\n>", "<input\n    id=\"a-s\"\n    name=\"n-s\"\n>"];
        yield 'a component' => ['<twig:Box:Title id="a" label="x > y"/>', '<twig:Box:Title id="a-s" label="x > y"/>'];
        yield 'after a value with a sign' => ['<a title=\'x > "y\' id="a">', '<a title=\'x > "y\' id="a-s">'];
        yield 'a block of a component' => ['<twig:block name="footer">x</twig:block>', '<twig:block name="footer">x</twig:block>'];
        yield 'references' => [
            '<p id="a"><i aria-labelledby="a b" aria-describedby="a" aria-controls="a"></i><b commandfor="a" popovertarget="a" list="a" form="a"></b>',
            '<p id="a-s"><i aria-labelledby="a-s b" aria-describedby="a-s" aria-controls="a-s"></i><b commandfor="a-s" popovertarget="a-s" list="a-s" form="a-s"></b>',
        ];
        yield 'links' => ['<p id="a"><a href="#a">x</a><a href="#b">x</a><a href="/a">x</a><twig:Copy source="#a" />', '<p id="a-s"><a href="#a-s">x</a><a href="#b">x</a><a href="/a">x</a><twig:Copy source="#a-s" />'];
        yield 'an identifier Twig computes' => ['<p id="{{ theme }}" data-id="a">', '<p id="light" data-id="a">'];
        yield 'a text' => ['<p>an id="a" of a page</p>', '<p>an id="a" of a page</p>'];
    }

    #[DataProvider('identifiers')]
    public function testTheIdentifiersAreThoseOfTheExample(string $code, string $html): void
    {
        self::assertSame($html, (string) $this->renderer()->render($this->recipe(), $code, 's'));
    }

    public function testAnIdentifierLeftToItsDefaultIsWritten(): void
    {
        $text = $this->recipe(new ShowcaseProp('id', 'string', '', 'box'), new ShowcaseProp('label', 'string', '', 'x'));

        self::assertSame('<twig:Box id="box-s"/>', (string) $this->renderer()->render($text, '<twig:Box/>', 's'));
        self::assertSame('<twig:Box id="own-s"/>', (string) $this->renderer()->render($text, '<twig:Box id="own"/>', 's'));
        self::assertSame('<twig:Box/>', (string) $this->renderer()->render($this->recipe(new ShowcaseProp('id', 'string|null', '')), '<twig:Box/>', 's'));
    }

    public function testTheControlsAreGivenInVariables(): void
    {
        $size = new ShowcaseProp('size', 'string', '', 'sm', values: ['sm', '{{ 6 * 7 }}']);
        $renderer = $this->renderer();

        self::assertSame(
            '<twig:Box :size="showcase_props.size"/>',
            (string) $renderer->render($this->recipe($size), '<twig:Box size="sm"/>', 's', [new ShowcaseControl($size, '{{ 6 * 7 }}')]),
        );
        self::assertSame('{{ 6 * 7 }}', html_entity_decode((string) $renderer->render($this->recipe($size), '{{ showcase_props.size }}', 's', [new ShowcaseControl($size, '{{ 6 * 7 }}')])));
    }

    public function testTheLinesToLeaveOutAreNotRendered(): void
    {
        $recipe = new ShowcaseRecipe('box', 'Box', 'component', '', leftOutLines: ['{{ missing }}']);

        self::assertSame("a\nb", (string) $this->renderer()->render($recipe, "a\n    {{ missing }}\nb", 's'));
    }

    public function testTheNamesAreThoseOfTheApplication(): void
    {
        self::assertSame(
            '<twig:ui:Box><twig:ui:Box:Title/><twig:block name="a"></twig:block></twig:ui:Box>',
            (string) $this->renderer(new RecipeNames('ui'))->render($this->recipe(), '<twig:Box><twig:Box:Title/><twig:block name="a"></twig:block></twig:Box>', 's'),
        );
    }

    public function testTheTextsWithoutADomainAreInThatOfTheShowcase(): void
    {
        $code = "{{ 'a'|trans }} {{ 'b' | trans }} {{ 'c'|trans({}, 'own') }} {{ 'd'|trans ({}) }} {{ 'e'|translate }}";

        self::assertSame('a@demo b@demo c@own d@ e', (string) $this->renderer(domain: 'demo')->render($this->recipe(), $code, 's'));
        self::assertSame('a@ b@ c@own d@ e', (string) $this->renderer()->render($this->recipe(), $code, 's'));
    }

    public function testWhatDoesNotRenderIsLoggedAndGivesNothing(): void
    {
        $logger = new RecordingLogger();

        self::assertNull($this->renderer(logger: $logger)->render($this->recipe(), '{{ missing }}', 's'));
        self::assertCount(1, $logger->records);
        self::assertSame('info', $logger->records[0][0]);
        self::assertSame(['recipe', 'reason'], array_keys($logger->records[0][2]));
        self::assertSame('box', $logger->records[0][2]['recipe']);
        self::assertNull($this->renderer()->render($this->recipe(), '{{ missing }}', 's'));
        self::assertNull($this->renderer(logger: $logger)->render($this->recipe(), '', 's'));
        self::assertCount(1, $logger->records);
    }

    private function recipe(ShowcaseProp ...$props): ShowcaseRecipe
    {
        return new ShowcaseRecipe('box', 'Box', 'component', '', props: array_values($props));
    }

    private function renderer(RecipeNames $names = new RecipeNames(), ?string $domain = null, ?RecordingLogger $logger = null): ExampleRenderer
    {
        $twig = new Environment(new ArrayLoader(), ['strict_variables' => true]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $id, array $parameters = [], ?string $domain = null): string => $id.'@'.$domain));
        $twig->addFilter(new TwigFilter('translate', static fn (string $id): string => $id));

        return new ExampleRenderer($twig, $names, $domain, $logger);
    }
}
