<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Export;

use DateTimeInterface;
use Phil\CuratedLists\Contract\ItemPresenterInterface;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\ItemView;

/**
 * A list as an OPML 2.0 document, for an outline editor or a reader of feeds: its title and the moment it last changed
 * in the head, then one outline per entry, of type `link` when the item has a page, its note in the `_note` attribute
 * that outline editors read.
 *
 * Every value is escaped for XML; a note is written on one line. An item the presenter does not show is left out.
 */
final readonly class OpmlExport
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
        $outlines = '';

        foreach ($entries as $entry) {
            $view = $this->presenter->present($entry->item);

            if (!$view instanceof ItemView) {
                continue;
            }

            $attributes = ['text' => '' === $view->label ? $entry->item->key() : $view->label];

            if (null !== $view->url) {
                $attributes += ['type' => 'link', 'url' => $view->url];
            }

            if ('' !== $entry->note) {
                $attributes['_note'] = $entry->note;
            }

            $outlines .= '    <outline'.$this->attributes($attributes)."/>\n";
        }

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<opml version="2.0">'."\n"
            ."  <head>\n"
            .'    <title>'.$this->escape($list->definition->title)."</title>\n"
            .'    <dateModified>'.$list->updatedAt->format(DateTimeInterface::RFC822)."</dateModified>\n"
            ."  </head>\n"
            ."  <body>\n"
            .$outlines
            ."  </body>\n"
            ."</opml>\n";
    }

    /**
     * @param array<string, string> $attributes
     */
    private function attributes(array $attributes): string
    {
        $written = '';

        foreach ($attributes as $name => $value) {
            $written .= ' '.$name.'="'.$this->escape($value).'"';
        }

        return $written;
    }

    private function escape(string $text): string
    {
        // The texts hold no control character but the line break of a note, made a space.
        return htmlspecialchars(str_replace("\n", ' ', $text), \ENT_XML1 | \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
    }
}
