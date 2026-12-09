<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Export;

use Phil\CuratedLists\Contract\ItemPresenterInterface;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\ItemView;

/**
 * A list as a CommonMark document, as an "awesome" list on a forge reads: its title, its description, then one item per
 * entry — numbered on a ranked list, bulleted otherwise —, a link to the item's page when it has one, and its note.
 *
 * Every text is escaped, so that nothing a member or a content wrote becomes a link, an image, an HTML tag or a
 * heading. A note is written on its entry's line, its line breaks made spaces. An item the presenter does not show is
 * left out.
 */
final readonly class MarkdownExport
{
    public function __construct(
        private ItemPresenterInterface $presenter,
    ) {
    }

    /**
     * @param list<Entry> $entries the list's entries, in their order
     */
    public function render(CuratedList $list, array $entries): string
    {
        $lines = ['# '.$this->inline($list->definition->title)];

        if ('' !== $list->definition->description) {
            $lines[] = '';

            // A blank line of the description stays blank, to keep its paragraphs.
            foreach (explode("\n", $list->definition->description) as $line) {
                $lines[] = $this->inline(trim($line));
            }
        }

        $lines[] = '';
        $rank = 0;

        foreach ($entries as $entry) {
            $view = $this->presenter->present($entry->item);

            if (!$view instanceof ItemView) {
                continue;
            }

            ++$rank;
            $marker = $list->definition->ranked ? $rank.'.' : '-';
            $label = $this->inline('' === $view->label ? $entry->item->key() : $view->label);
            $item = null === $view->url ? $label : '['.$label.'](<'.$view->url.'>)';
            $note = '' === $entry->note ? '' : ' — '.$this->inline($entry->note);
            $lines[] = $marker.' '.$item.$note;
        }

        return rtrim(implode("\n", $lines))."\n";
    }

    /**
     * A text on one line, every character that could start a construct escaped. The texts hold no control character but
     * the line break of a note, made a space.
     */
    private function inline(string $text): string
    {
        return (string) preg_replace('/[\\\\`*_{}\[\]()<>#+\-.!|~&]/', '\\\\$0', str_replace("\n", ' ', $text));
    }
}
