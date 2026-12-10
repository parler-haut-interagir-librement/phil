<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application\Netscape;

use DateTimeImmutable;
use Phil\BookmarksBundle\Domain\Exception\InvalidBookmark;

/**
 * One reading of a file by `NetscapeReader`, tag after tag. The latest link is held back until nothing more can be
 * added to it — its note ends at the next tag other than `<BR>`, and a folder, a `<DT>` or an `<HR>` closes it — so
 * that a note never goes to another link.
 *
 * @internal
 */
final class NetscapeParse
{
    /** The latest `ADD_DATE` taken as seconds, at the end of 9999. */
    private const int LATEST_DATE = 253_402_300_799;

    private const string ATTRIBUTE = '~([A-Za-z_][A-Za-z0-9_-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))~';

    /** @var list<NetscapeEntry> */
    private array $entries = [];

    /** @var list<string|null> the folders open, null for a `<DL>` no `<H3>` named */
    private array $folders = [];

    private ?string $pendingFolder = null;

    /** The element whose text is being read: `a`, `h3`, `dd`, or null when no text is kept. */
    private ?string $mode = null;

    private string $text = '';

    /** @var array<string, string> */
    private array $link = [];

    private ?NetscapeEntry $latest = null;

    public function reads(): bool
    {
        return null !== $this->mode;
    }

    public function text(string $html): void
    {
        $this->text .= $html;
    }

    /**
     * @throws InvalidBookmark when the file holds more links than `NetscapeReader::MAX_ENTRIES`
     */
    public function tag(string $name, bool $closing, string $attributes): void
    {
        if ('dd' === $this->mode) {
            if ('BR' === $name) {
                $this->text .= "\n";

                return;
            }

            $this->endNote();
        }

        match (true) {
            'A' === $name && !$closing => $this->start('a', $this->attributes($attributes)),
            'A' === $name && 'a' === $this->mode => $this->endLink(),
            'H3' === $name && !$closing => $this->start('h3'),
            'H3' === $name && 'h3' === $this->mode => $this->endFolderName(),
            'DD' === $name && !$closing && $this->latest instanceof NetscapeEntry => $this->startNote(),
            'DL' === $name && !$closing => $this->openFolder(),
            'DL' === $name => $this->closeFolder(),
            'DT' === $name, 'HR' === $name => $this->flush(),
            default => null,
        };
    }

    /**
     * @return list<NetscapeEntry>
     */
    public function finish(): array
    {
        if ('dd' === $this->mode) {
            $this->endNote();
        }

        $this->flush();

        return $this->entries;
    }

    /**
     * @param array<string, string> $link
     */
    private function start(string $mode, array $link = []): void
    {
        $this->flush();
        $this->mode = $mode;
        $this->text = '';
        $this->link = $link;
    }

    private function endLink(): void
    {
        $this->mode = null;
        $entry = $this->entry();

        if (!$entry instanceof NetscapeEntry) {
            return;
        }

        if (\count($this->entries) >= NetscapeReader::MAX_ENTRIES) {
            throw InvalidBookmark::because(\sprintf('A bookmark file holds %d links at most.', NetscapeReader::MAX_ENTRIES));
        }

        $this->latest = $entry;
    }

    private function endFolderName(): void
    {
        $this->mode = null;
        $this->pendingFolder = $this->line($this->text);
    }

    private function startNote(): void
    {
        $this->mode = 'dd';
        $this->text = '';
    }

    private function endNote(): void
    {
        $this->mode = null;

        if ($this->latest instanceof NetscapeEntry) {
            $this->latest = $this->withNote($this->latest, $this->text);
        }

        $this->flush();
    }

    private function openFolder(): void
    {
        $this->flush();
        $this->folders[] = $this->pendingFolder;
        $this->pendingFolder = null;
    }

    private function closeFolder(): void
    {
        $this->flush();
        array_pop($this->folders);
    }

    /** Keeps the latest link, which takes no more note. */
    private function flush(): void
    {
        if ($this->latest instanceof NetscapeEntry) {
            $this->entries[] = $this->latest;
            $this->latest = null;
        }
    }

    private function entry(): ?NetscapeEntry
    {
        $url = trim(preg_replace('/[\p{C}\p{Z}\s]+/u', ' ', $this->link['HREF'] ?? '') ?? '');

        if ('' === $url) {
            return null;
        }

        $date = $this->link['ADD_DATE'] ?? '';
        $private = $this->link['PRIVATE'] ?? null;
        $tags = array_values(array_filter(array_map($this->line(...), explode(',', $this->link['TAGS'] ?? '')), static fn (string $tag): bool => '' !== $tag));

        return new NetscapeEntry(
            $url,
            $this->line($this->text),
            '',
            array_values(array_filter($this->folders, static fn (?string $folder): bool => null !== $folder && '' !== $folder)),
            1 === preg_match('/^\d{1,12}$/D', $date) && (int) $date <= self::LATEST_DATE ? new DateTimeImmutable('@'.$date) : null,
            null === $private ? null : '0' !== trim($private),
            $tags,
        );
    }

    private function withNote(NetscapeEntry $entry, string $html): NetscapeEntry
    {
        $note = str_replace(["\r\n", "\r", "\t"], ["\n", "\n", ' '], $this->decode($html));
        $note = preg_replace('/(?!\n)\p{C}/u', '', $note) ?? '';
        $note = implode("\n", array_map(rtrim(...), explode("\n", $note)));

        return new NetscapeEntry($entry->url, $entry->title, trim($note), $entry->folders, $entry->addedAt, $entry->private, $entry->tags);
    }

    /**
     * @return array<string, string> each attribute by its name in uppercase, its value decoded
     */
    private function attributes(string $html): array
    {
        preg_match_all(self::ATTRIBUTE, $html, $matches, \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL);
        $attributes = [];

        foreach ($matches as $match) {
            $attributes[strtoupper($match[1])] = html_entity_decode($match[2] ?? $match[3] ?? (string) $match[4], \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
        }

        return $attributes;
    }

    /** Text on one line: tags dropped, entities decoded, every run of spaces and control characters made one space. */
    private function line(string $html): string
    {
        return trim(preg_replace('/[\p{C}\p{Z}\s]+/u', ' ', $this->decode($html)) ?? '');
    }

    private function decode(string $html): string
    {
        return html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
    }
}
