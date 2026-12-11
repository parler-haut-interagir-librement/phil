<?php

declare(strict_types=1);

namespace Phil\MindMap\Html;

use Phil\MindMap\MindMap;
use Phil\MindMap\Topic;

/**
 * A mind map as HTML that reads as a list: nested `<ul>`, each topic with children in a `<details>` whose `<summary>`
 * folds and unfolds it, open unless the topic is folded. Keyboards and screen readers use it with no script; an
 * application that draws the map as a picture keeps this list beside it, or behind it, as its text.
 */
final class OutlineHtml
{
    /**
     * @param string|null $label the accessible name of the list, such as the map's title, when the page gives it none
     */
    public static function render(MindMap $map, ?string $label = null): string
    {
        $name = null === $label ? '' : ' aria-label="'.self::escape($label).'"';

        return '<ul class="mind-map"'.$name.'>'.self::item($map->root).'</ul>';
    }

    private static function item(Topic $topic): string
    {
        $item = '<li data-topic-id="'.$topic->id.'">';

        if ($topic->isLeaf()) {
            return $item.self::escape($topic->text).'</li>';
        }

        return $item.'<details'.($topic->folded ? '' : ' open').'><summary>'.self::escape($topic->text).'</summary><ul>'
            .implode('', array_map(self::item(...), $topic->children))
            .'</ul></details></li>';
    }

    private static function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}
