<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit\Showcase;

use Phil\UxKitBundle\Application\Showcase\RecipeReadme;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecipeReadme::class)]
final class RecipeReadmeTest extends TestCase
{
    private const string README = <<<'MD'
        # Box

        `Box`, on
        two lines.

        ```twig {"preview":true,"height":"200px"}
        <twig:Box>
            First
        </twig:Box>
        ```

        ## Installation

        ::: installation

        ## Usage

        In a page:

        ```php
        $box;
        ```

        ```twig
        <twig:Box>Used</twig:Box>
        ```

        ```twig
        <twig:Box>Used again</twig:Box>
        ```

        ## Examples

        See [the images](../doc/images.md), [the site](https://example.com/a), [below](#examples) and ![one](one.png).

        ```twig
        <twig:Box>Shown</twig:Box>
        ```

        ```twig {"preview": true}
        <twig:Box>Rendered</twig:Box>
        ```

        ```twig {"preview":true}
        <twig:Box>Too</twig:Box>
        ```

        ## Accessibility

        Named.

        MD;

    public function testItsDescriptionIsItsFirstParagraphOnOneLine(): void
    {
        self::assertSame('`Box`, on two lines.', new RecipeReadme(self::README)->description());
        self::assertSame('', new RecipeReadme("# Box\n\n```twig\nx\n```\n")->description());
        self::assertSame('A box.', new RecipeReadme("# Box\n\nA box.\n")->description());
    }

    public function testItsExamples(): void
    {
        $readme = new RecipeReadme(self::README);

        self::assertSame("<twig:Box>\n    First\n</twig:Box>", $readme->preview());
        self::assertSame('<twig:Box>Used</twig:Box>', $readme->usage());
    }

    public function testTheUsageIsReadInItsSectionAlone(): void
    {
        self::assertSame('', new RecipeReadme("# Box\n\n```twig\na\n```\n\n## Usage\n\nNone.\n\n## Examples\n\n```twig\nb\n```\n")->usage());
        self::assertSame('', new RecipeReadme("# Box\n\n## Examples\n\n```twig\nb\n```\n")->usage());
        self::assertSame('', new RecipeReadme("# Box\n\n## Examples\n\n```twig\nb\n```\n")->preview());
        self::assertSame('', new RecipeReadme("# Box\n\n## Examples\n\n### Usage\n\n```twig\nb\n```\n\n## Usage elsewhere\n\n```twig\nb\n```\n")->usage());
        self::assertSame('c', new RecipeReadme("# Boîte\n\n## Utilisation\n\n```twig\nc\n```\n")->usage());
    }

    public function testTheOtherSectionsAreCutAtTheExamplesToRender(): void
    {
        self::assertSame([
            [
                'markdown' => "## Examples\n\nSee the images, [the site](https://example.com/a), [below](#examples) and ![one](one.png).\n\n```twig\n<twig:Box>Shown</twig:Box>\n```",
                'preview' => '<twig:Box>Rendered</twig:Box>',
            ],
            ['markdown' => '', 'preview' => '<twig:Box>Too</twig:Box>'],
            ['markdown' => "## Accessibility\n\nNamed.", 'preview' => ''],
        ], new RecipeReadme(self::README)->notes());
    }

    public function testNothingButWhatThePageShowsByItselfLeavesNoNote(): void
    {
        self::assertSame([], new RecipeReadme("# Boîte\n\nUne boîte.\n\n## Installation\n\nx\n\n## Utilisation\n\ny\n")->notes());
        self::assertSame([], new RecipeReadme('')->notes());
    }
}
