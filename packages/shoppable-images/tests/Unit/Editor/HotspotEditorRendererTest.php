<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Tests\Unit\Editor;

use Phil\ShoppableImages\Editor\EditedImage;
use Phil\ShoppableImages\Editor\EditorLabels;
use Phil\ShoppableImages\Editor\HotspotDraft;
use Phil\ShoppableImages\Editor\HotspotEditorRenderer;
use Phil\ShoppableImages\Editor\HotspotProblem;
use Phil\ShoppableImages\Exception\InvalidShoppableImage;
use Phil\ShoppableImages\Html;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(HotspotEditorRenderer::class)]
#[CoversClass(Html::class)]
final class HotspotEditorRendererTest extends TestCase
{
    public function testTheWholeEditorOfAnImageWithItsProducts(): void
    {
        $html = new HotspotEditorRenderer($this->labels())->render($this->image([new HotspotDraft('LAMP', '12.5', '40')]), 'salon', 'image[spots]', ['LAMP' => 'Lamp']);

        $c = 'phil--shoppable-images--editor';
        $row = static fn (string $index, string $number, string $sku, string $left, string $top): string => '<li class="shoppable-editor__row" data-'.$c.'-target="row"><fieldset>'
            .'<legend data-field="legend">H'.$number.'</legend>'
            .'<label>Sku <input type="text" maxlength="64" autocomplete="off" list="salon-products" name="image[spots]['.$index.'][sku]" value="'.$sku.'" data-field="sku" data-action="input->'.$c.'#refresh"></label>'
            .'<label>Left <input type="number" min="0" max="100" step="0.01" inputmode="decimal" name="image[spots]['.$index.'][left]" value="'.$left.'" data-field="left" data-action="input->'.$c.'#refresh"></label>'
            .'<label>Top <input type="number" min="0" max="100" step="0.01" inputmode="decimal" name="image[spots]['.$index.'][top]" value="'.$top.'" data-field="top" data-action="input->'.$c.'#refresh"></label>'
            .'<label><input type="checkbox" name="image[spots]['.$index.'][remove]" value="1" data-field="remove" data-action="'.$c.'#refresh"> Remove</label>'
            .'<button type="button" data-'.$c.'-target="scripted" data-action="'.$c.'#move" data-'.$c.'-by-param="-1" hidden>Earlier</button>'
            .'<button type="button" data-'.$c.'-target="scripted" data-action="'.$c.'#move" data-'.$c.'-by-param="1" hidden>Later</button>'
            .'</fieldset></li>';

        self::assertSame(implode("\n", [
            '<fieldset class="shoppable-editor" id="salon" data-controller="'.$c.'" data-'.$c.'-max-value="50" data-'.$c.'-next-value="4" data-'.$c.'-hotspot-value="H{number}" data-'.$c.'-added-value="Added {number}" data-'.$c.'-moved-value="Moved {number}" data-'.$c.'-full-value="At most 50">',
            '<legend>Hotspots</legend>',
            '<p class="shoppable-editor__hint" data-'.$c.'-target="scripted" hidden>Hint</p>',
            '<div class="shoppable-editor__frame" data-'.$c.'-target="frame"><img src="/salon.jpg" alt="A living room" width="1200" height="800" data-'.$c.'-target="image" data-action="click->'.$c.'#place"></div>',
            '<ol class="shoppable-editor__rows" data-'.$c.'-target="rows">',
            $row('0', '1', 'LAMP', '12.5', '40'),
            $row('1', '2', '', '', ''),
            $row('2', '3', '', '', ''),
            $row('3', '4', '', '', ''),
            '</ol>',
            '<template data-'.$c.'-target="template">'.$row('__index__', '0', '', '', '').'</template>',
            '<button type="button" class="shoppable-editor__add" data-'.$c.'-target="scripted" data-action="'.$c.'#add" hidden>Add</button>',
            '<p class="shoppable-editor__status" role="status" data-'.$c.'-target="status"></p>',
            '<datalist id="salon-products">',
            '<option value="LAMP">Lamp</option>',
            '</datalist>',
            '</fieldset>',
        ]), $html);
    }

    public function testWithoutProductsNoFieldNamesAList(): void
    {
        $html = new HotspotEditorRenderer()->render($this->image(), 'salon');

        self::assertStringNotContainsString('list', $html);
        self::assertStringContainsString('name="hotspots[0][sku]"', $html);
        self::assertStringContainsString('<legend>Hotspots</legend>', $html);
        self::assertStringContainsString('Choose a place on the image', $html);
    }

    #[TestWith([0, 3])]
    #[TestWith([46, 49])]
    #[TestWith([48, 50])]
    #[TestWith([50, 50])]
    #[TestWith([60, 60])]
    public function testThreeBlankRowsAreAddedWithoutGoingOverTheFifty(int $drafts, int $rows): void
    {
        $html = new HotspotEditorRenderer()->render($this->image(array_fill(0, $drafts, new HotspotDraft('LAMP', '1', '1'))), 'salon');

        self::assertSame($rows + 1, substr_count($html, '<li '), 'one more is in the template');
        self::assertStringContainsString('-next-value="'.$rows.'"', $html);
    }

    public function testAFieldToCorrectIsDescribedByItsOwnMessage(): void
    {
        $html = new HotspotEditorRenderer($this->labels())->render($this->image([
            new HotspotDraft('LAMP', '1', '1'),
            new HotspotDraft('<x>', '101', '1', [HotspotProblem::Sku, HotspotProblem::Left]),
        ]), 'salon');

        self::assertSame(2, substr_count($html, 'aria-invalid="true"'));
        self::assertStringContainsString('value="&lt;x&gt;" data-field="sku" data-action="input->phil--shoppable-images--editor#refresh" aria-invalid="true" aria-describedby="salon-1-sku"></label><p class="shoppable-editor__problem" id="salon-1-sku">Bad &lt;sku&gt;</p>', $html);
        self::assertStringContainsString('<label>Left <input type="number"', $html);
        self::assertStringContainsString('aria-describedby="salon-1-left"></label><p class="shoppable-editor__problem" id="salon-1-left">Bad left</p>', $html);
        self::assertStringNotContainsString('role="alert"', $html);
    }

    public function testWhatIsWrongWithTheWholeIsSaidBeforeTheImage(): void
    {
        $html = new HotspotEditorRenderer($this->labels())->render($this->image([], HotspotProblem::TooMany), 'salon');

        self::assertStringContainsString("</legend>\n<p class=\"shoppable-editor__problem\" role=\"alert\">At most 50</p>\n<p class=\"shoppable-editor__hint\"", $html);
    }

    public function testEveryTextIsEscapedAndNoStyleAttributeWritten(): void
    {
        $t = static fn (string $text): string => '<'.$text.'>"{number}';
        $labels = new EditorLabels($t('hotspots'), $t('hint'), $t('hotspot'), $t('sku'), $t('left'), $t('top'), $t('remove'), $t('earlier'), $t('later'), $t('add'), $t('added'), $t('moved'), [
            'sku' => '<e1>', 'left' => '<e2>', 'top' => '<e3>', 'too_many' => '<e4>"', 'malformed' => '<e5>',
        ]);
        $image = new EditedImage('/a.jpg?a=1&b="2"', '<room>', 10, 10, [new HotspotDraft('"><b>', '"', '"', HotspotProblem::cases())], HotspotProblem::Malformed);

        $html = new HotspotEditorRenderer()->render($image, 'salon', 'hotspots', ['"<sku>' => '<lamp>', 123 => 'Digits'], $labels);

        foreach (['hotspots', 'hint', 'hotspot', 'sku', 'left', 'top', 'remove', 'earlier', 'later', 'add', 'added', 'moved', 'e1', 'e2', 'e3', 'e4', 'e5', 'room', 'b', 'lamp'] as $tag) {
            self::assertStringNotContainsString('<'.$tag.'>', $html);
            self::assertStringContainsString('&lt;'.$tag.'&gt;', $html);
        }
        self::assertStringContainsString('src="/a.jpg?a=1&amp;b=&quot;2&quot;"', $html);
        self::assertStringContainsString('<option value="&quot;&lt;sku&gt;">&lt;lamp&gt;</option>', $html);
        self::assertStringContainsString('<option value="123">Digits</option>', $html);
        self::assertStringContainsString('-full-value="&lt;e4&gt;&quot;"', $html);
        self::assertStringNotContainsString('style=', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function names(): iterable
    {
        yield 'list without a key' => ['a[]'];
        yield 'quote' => ['a"b'];
        yield 'dot, which PHP changes' => ['a.b'];
        yield 'space' => ['a b'];
        yield 'digit first' => ['1a'];
        yield 'text after a key' => ['a[b]c'];
        yield 'nothing' => [''];
        yield 'ending with a line break' => ["a\n"];
    }

    #[DataProvider('names')]
    public function testANamePhpWouldReadOtherwiseIsRefused(string $name): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('got "%s"', $name));

        new HotspotEditorRenderer()->render($this->image(), 'salon', $name);
    }

    public function testNamesWithSeveralKeysAreAccepted(): void
    {
        self::assertStringContainsString('name="Form_1[a][0][2][sku]"', new HotspotEditorRenderer()->render($this->image(), 'salon', 'Form_1[a][0]'));
    }

    public function testABadIdIsRefused(): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains('got "a b"');

        new HotspotEditorRenderer()->render($this->image(), 'a b');
    }

    /**
     * @param list<HotspotDraft> $drafts
     */
    private function image(array $drafts = [], ?HotspotProblem $problem = null): EditedImage
    {
        return new EditedImage('/salon.jpg', 'A living room', 1200, 800, $drafts, $problem);
    }

    private function labels(): EditorLabels
    {
        return new EditorLabels('Hotspots', 'Hint', 'H{number}', 'Sku', 'Left', 'Top', 'Remove', 'Earlier', 'Later', 'Add', 'Added {number}', 'Moved {number}', [
            'sku' => 'Bad <sku>', 'left' => 'Bad left', 'top' => 'Bad top', 'too_many' => 'At most {max}', 'malformed' => 'Unreadable',
        ]);
    }
}
