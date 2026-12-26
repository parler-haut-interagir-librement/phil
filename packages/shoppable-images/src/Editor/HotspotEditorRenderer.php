<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Editor;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;
use Phil\ShoppableImages\Hotspot;
use Phil\ShoppableImages\Html;
use Phil\ShoppableImages\ShoppableImage;

/**
 * The fields that place the hotspots of an image, for the administration: a `fieldset` the application puts in its own
 * form, with its CSRF token and its submit button. `SubmittedHotspots` reads what it sends.
 *
 * Without JavaScript, each hotspot is a row of plain fields, with blank rows to add some. The `editor` Stimulus
 * controller adds the markers on the image, which a pointer drags and the arrow keys move, and the buttons that add
 * and reorder rows; the fields stay the way that needs no dragging.
 */
final readonly class HotspotEditorRenderer
{
    private const string CONTROLLER = 'phil--shoppable-images--editor';

    private const int BLANK_ROWS = 3;

    private EditorLabels $labels;

    /**
     * @param EditorLabels|null $labels the words of the administration's language, English by default
     */
    public function __construct(?EditorLabels $labels = null)
    {
        $this->labels = $labels ?? EditorLabels::english();
    }

    /**
     * @param string                    $id       unique in the page
     * @param string                    $name     the name of the field, such as `hotspots` or `image[hotspots]`
     * @param array<int|string, string> $products the products suggested as the user types a SKU: their names by SKU,
     *                                            which PHP makes an integer when it is of digits
     * @param EditorLabels|null         $labels   the words of this editor, when its language is not the renderer's
     *
     * @throws InvalidShoppableImage with an id or a name that HTML or PHP would read otherwise
     */
    public function render(EditedImage $image, string $id, string $name = 'hotspots', array $products = [], ?EditorLabels $labels = null): string
    {
        Html::checkId($id);
        if (1 !== preg_match('/^[A-Za-z][A-Za-z0-9_]*(?:\[[A-Za-z0-9_]+\])*$/D', $name)) {
            throw InvalidShoppableImage::because(\sprintf('The name of the editor\'s field is letters, digits and "_", then keys in brackets; got "%s".', $name));
        }

        $labels ??= $this->labels;
        $list = [] === $products ? null : $id.'-products';
        $rows = min(\count($image->drafts) + self::BLANK_ROWS, ShoppableImage::MAX_HOTSPOTS);
        $drafts = array_pad($image->drafts, $rows, new HotspotDraft());

        $html = [
            \sprintf(
                '<fieldset class="shoppable-editor" id="%s" data-controller="%s" data-%2$s-max-value="%d" data-%2$s-next-value="%d" data-%2$s-hotspot-value="%s" data-%2$s-added-value="%s" data-%2$s-moved-value="%s" data-%2$s-full-value="%s">',
                $id,
                self::CONTROLLER,
                ShoppableImage::MAX_HOTSPOTS,
                \count($drafts),
                Html::escape($labels->hotspot),
                Html::escape($labels->added),
                Html::escape($labels->moved),
                Html::escape($labels->problem(HotspotProblem::TooMany)),
            ),
            '<legend>'.Html::escape($labels->hotspots).'</legend>',
        ];
        if ($image->problem instanceof HotspotProblem) {
            $html[] = '<p class="shoppable-editor__problem" role="alert">'.Html::escape($labels->problem($image->problem)).'</p>';
        }
        // It speaks of the markers: shown by the controller, like the buttons that need it.
        $html[] = \sprintf('<p class="shoppable-editor__hint" data-%s-target="scripted" hidden>%s</p>', self::CONTROLLER, Html::escape($labels->hint));
        $html[] = \sprintf(
            '<div class="shoppable-editor__frame" data-%s-target="frame"><img src="%s" alt="%s" width="%d" height="%d" data-%1$s-target="image" data-action="click->%1$s#place"></div>',
            self::CONTROLLER,
            Html::escape($image->source),
            Html::escape($image->alternative),
            $image->width,
            $image->height,
        );
        $html[] = '<ol class="shoppable-editor__rows" data-'.self::CONTROLLER.'-target="rows">';
        foreach ($drafts as $index => $draft) {
            $html[] = $this->row($draft, $id, $name, (string) $index, $index + 1, $list, $labels);
        }
        $html[] = '</ol>';
        $html[] = '<template data-'.self::CONTROLLER.'-target="template">'.$this->row(new HotspotDraft(), $id, $name, '__index__', 0, $list, $labels).'</template>';
        $html[] = \sprintf('<button type="button" class="shoppable-editor__add" data-%s-target="scripted" data-action="%1$s#add" hidden>%s</button>', self::CONTROLLER, Html::escape($labels->add));
        $html[] = '<p class="shoppable-editor__status" role="status" data-'.self::CONTROLLER.'-target="status"></p>';
        if (null !== $list) {
            $html[] = '<datalist id="'.$list.'">';
            foreach ($products as $sku => $product) {
                $html[] = '<option value="'.Html::escape((string) $sku).'">'.Html::escape($product).'</option>';
            }
            $html[] = '</datalist>';
        }
        $html[] = '</fieldset>';

        return implode("\n", $html);
    }

    private function row(HotspotDraft $draft, string $id, string $name, string $index, int $number, ?string $list, EditorLabels $labels): string
    {
        $field = $name.'['.$index.']';
        $errors = $id.'-'.$index;
        $position = 'type="number" min="0" max="100" step="0.01" inputmode="decimal"';
        $sku = \sprintf('type="text" maxlength="%d" autocomplete="off"', Hotspot::MAX_SKU_LENGTH).(null === $list ? '' : ' list="'.$list.'"');

        return \sprintf('<li class="shoppable-editor__row" data-%s-target="row"><fieldset>', self::CONTROLLER)
            .\sprintf('<legend data-field="legend">%s</legend>', Html::escape($labels->hotspot($number)))
            .$this->input($draft, HotspotProblem::Sku, $labels->sku, $draft->sku, $field, $errors, $sku, $labels)
            .$this->input($draft, HotspotProblem::Left, $labels->left, $draft->left, $field, $errors, $position, $labels)
            .$this->input($draft, HotspotProblem::Top, $labels->top, $draft->top, $field, $errors, $position, $labels)
            .\sprintf('<label><input type="checkbox" name="%s[remove]" value="1" data-field="remove" data-action="%s#refresh"> %s</label>', $field, self::CONTROLLER, Html::escape($labels->remove))
            .$this->move('-1', $labels->earlier)
            .$this->move('1', $labels->later)
            .'</fieldset></li>';
    }

    /**
     * A field named and described by the problem it may have: `sku`, `left` or `top`.
     */
    private function input(HotspotDraft $draft, HotspotProblem $problem, string $label, string $value, string $field, string $errors, string $attributes, EditorLabels $labels): string
    {
        $input = \sprintf('<input %s name="%s[%s]" value="%s" data-field="%3$s" data-action="input->%s#refresh"', $attributes, $field, $problem->value, Html::escape($value), self::CONTROLLER);
        if (!$draft->has($problem)) {
            return '<label>'.Html::escape($label).' '.$input.'></label>';
        }
        $error = $errors.'-'.$problem->value;

        return \sprintf(
            '<label>%s %s aria-invalid="true" aria-describedby="%s"></label><p class="shoppable-editor__problem" id="%3$s">%s</p>',
            Html::escape($label),
            $input,
            $error,
            Html::escape($labels->problem($problem)),
        );
    }

    private function move(string $by, string $label): string
    {
        return \sprintf(
            '<button type="button" data-%s-target="scripted" data-action="%1$s#move" data-%1$s-by-param="%s" hidden>%s</button>',
            self::CONTROLLER,
            $by,
            Html::escape($label),
        );
    }
}
