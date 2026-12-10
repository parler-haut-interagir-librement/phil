<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application\Netscape;

use DateTimeImmutable;

/**
 * Writes links in the Netscape bookmark format that browsers import: in the order given, each in its folders, opened
 * and closed as the path changes from one link to the next, with its note under it on as many lines as it has. Every
 * value is escaped, so that neither a title nor a note closes its tag.
 */
final class NetscapeWriter
{
    private const string HEADER = <<<'HTML'
        <!DOCTYPE NETSCAPE-Bookmark-file-1>
        <!-- This is an automatically generated file.
             It will be read and overwritten.
             DO NOT EDIT! -->
        <META HTTP-EQUIV="Content-Type" CONTENT="text/html; charset=UTF-8">

        HTML;

    /**
     * @param list<NetscapeEntry> $entries
     */
    public function write(array $entries, string $title = 'Bookmarks'): string
    {
        $title = $this->escape($title);
        $html = self::HEADER.'<TITLE>'.$title."</TITLE>\n<H1>".$title."</H1>\n<DL><p>\n";
        $open = [];

        foreach ($entries as $entry) {
            $shared = 0;

            while ($shared < \count($open) && $shared < \count($entry->folders) && $open[$shared] === $entry->folders[$shared]) {
                ++$shared;
            }

            while (\count($open) > $shared) {
                array_pop($open);
                $html .= $this->indent(\count($open))."</DL><p>\n";
            }

            foreach (\array_slice($entry->folders, $shared) as $folder) {
                $html .= $this->indent(\count($open)).'<DT><H3>'.$this->escape($folder)."</H3>\n";
                $html .= $this->indent(\count($open))."<DL><p>\n";
                $open[] = $folder;
            }

            $html .= $this->link($entry, $this->indent(\count($open)));
        }

        while ([] !== $open) {
            array_pop($open);
            $html .= $this->indent(\count($open))."</DL><p>\n";
        }

        return $html."</DL><p>\n";
    }

    private function link(NetscapeEntry $entry, string $indent): string
    {
        $attributes = ' HREF="'.$this->escape($entry->url).'"';

        if ($entry->addedAt instanceof DateTimeImmutable) {
            $attributes .= ' ADD_DATE="'.$entry->addedAt->getTimestamp().'"';
        }

        if (null !== $entry->private) {
            $attributes .= ' PRIVATE="'.($entry->private ? '1' : '0').'"';
        }

        if ([] !== $entry->tags) {
            $attributes .= ' TAGS="'.$this->escape(implode(',', $entry->tags)).'"';
        }

        $html = $indent.'<DT><A'.$attributes.'>'.$this->escape($entry->title)."</A>\n";

        return '' === $entry->note ? $html : $html.$indent.'<DD>'.$this->escape($entry->note)."\n";
    }

    private function indent(int $depth): string
    {
        return str_repeat('    ', $depth + 1);
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}
