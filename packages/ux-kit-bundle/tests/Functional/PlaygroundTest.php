<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Functional;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * `Playground`: a form sent by GET, a control for each prop, over the `Preview` of the example as chosen.
 */
#[CoversNothing]
final class PlaygroundTest extends KitTestCase
{
    public function testEachPropHasItsControlWithItsCurrentValue(): void
    {
        $html = $this->render('<twig:Playground id="p" title="T" action="/try" :controls="controls">x</twig:Playground>', ['controls' => [
            ['name' => 'variant', 'type' => 'choice', 'values' => ['', 'a<b'], 'value' => 'a<b'],
            ['name' => 'loading', 'type' => 'bool', 'value' => true],
            ['name' => 'disabled', 'type' => 'bool', 'value' => false],
        ]]);

        self::assertStringContainsString('<form method="get" action="/try" autocomplete="off" aria-label="Settings of the example"', $html);
        self::assertMatchesRegularExpression('/<label[^>]* for="p-variant"[^>]*>variant<\/label><select [^>]*name="props\[variant\]"[^>]*id="p-variant"|<label[^>]* for="p-variant"[^>]*>variant<\/label><select [^>]*id="p-variant"[^>]*name="props\[variant\]"/', $html);
        self::assertStringContainsString('<option data-slot="select-option" value="">Not set</option><option data-slot="select-option" value="a&lt;b" selected="">a&lt;b</option>', $html);
        self::assertMatchesRegularExpression('/<input type="hidden" name="props\[loading\]" value="0"><input type="checkbox" [^>]*name="props\[loading\]"[^>]* checked/', $html);
        self::assertMatchesRegularExpression('/<input type="hidden" name="props\[disabled\]" value="0"><input type="checkbox" (?![^>]*checked)[^>]*name="props\[disabled\]"/', $html);
        self::assertMatchesRegularExpression('/<noscript><button [^>]*type="submit"[^>]*>Apply<\/button><\/noscript>/', $html);
        self::assertStringContainsString('<p data-slot="playground-status" role="status" data-playground-target="status"></p>', $html);
    }

    public function testTheExampleIsAPreviewWithItsCodeUnfolded(): void
    {
        $html = $this->render('<twig:Playground id="p" title="T" action="/try" code="<b>" theme="dark" :level="2" class="extra"><twig:Button>Save</twig:Button></twig:Playground>');

        self::assertStringContainsString('data-controller="playground"', $html);
        self::assertStringContainsString('<h2 id="p-example-title" data-slot="preview-title">T</h2>', $html);
        self::assertMatchesRegularExpression('/<div id="p-example-stage" data-slot="preview-stage" data-theme="dark"><button [^>]*>Save<\/button><\/div>/', $html);
        self::assertStringContainsString('<code id="p-example-code">&lt;b&gt;</code>', $html);
        self::assertMatchesRegularExpression('/<div id="p-example-stage" [^>]*lang="en">/', $this->render('<twig:Playground id="p" title="T" action="/try" lang="en">x</twig:Playground>'));
        self::assertStringNotContainsString('<form', $html);
        self::assertStringNotContainsString('role="status" data-playground', $html);
    }
}
