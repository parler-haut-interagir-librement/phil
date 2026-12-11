<?php

declare(strict_types=1);

namespace Phil\MindMap\Tests\Unit;

use Phil\MindMap\Html\OutlineHtml;
use Phil\MindMap\MindMap;
use Phil\MindMap\Topic;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OutlineHtml::class)]
final class OutlineHtmlTest extends TestCase
{
    public function testAMapIsANestedListWhoseParentsFoldInDetails(): void
    {
        $map = new MindMap(new Topic('plot', 'The plot & "more"', [
            new Topic('act1', 'Act <1>', [new Topic('heist', 'The heist')], true),
            new Topic('act2', 'Act 2', [new Topic('end', 'The end')]),
            new Topic('act3', 'Act 3', folded: true),
        ]));

        self::assertSame(
            '<ul class="mind-map">'
            .'<li data-topic-id="plot"><details open><summary>The plot &amp; &quot;more&quot;</summary><ul>'
            .'<li data-topic-id="act1"><details><summary>Act &lt;1&gt;</summary><ul><li data-topic-id="heist">The heist</li></ul></details></li>'
            .'<li data-topic-id="act2"><details open><summary>Act 2</summary><ul><li data-topic-id="end">The end</li></ul></details></li>'
            .'<li data-topic-id="act3">Act 3</li>'
            .'</ul></details></li></ul>',
            OutlineHtml::render($map),
        );
    }

    public function testTheListMayBeNamed(): void
    {
        self::assertSame(
            '<ul class="mind-map" aria-label="Plot &apos;A&apos; &amp; &quot;B&quot;"><li data-topic-id="r">Root</li></ul>',
            OutlineHtml::render(new MindMap(new Topic('r', 'Root')), 'Plot \'A\' & "B"'),
        );
    }

    public function testInvalidUtf8InTheLabelIsReplaced(): void
    {
        self::assertSame("<ul class=\"mind-map\" aria-label=\"a\u{FFFD}b\"><li data-topic-id=\"r\">Root</li></ul>", OutlineHtml::render(new MindMap(new Topic('r', 'Root')), "a\xC3b"));
    }
}
