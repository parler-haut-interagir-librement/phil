<?php

declare(strict_types=1);

namespace Phil\Migration;

/**
 * What the migrations of one run announce, in the order they ran: release notes and news, each in its locales.
 *
 * A note or a piece of news that several migrations bring is told once in a locale, where it first comes: two notes
 * are the same when they only differ by the spaces around them, two pieces of news when their title, their lines so
 * compared and their address are.
 */
final readonly class Release
{
    /**
     * @param list<array<string, string>> $notes each note in its locales
     * @param list<array<string, News>>   $news  each piece of news in its locales
     */
    public function __construct(
        public array $notes = [],
        public array $news = [],
    ) {
    }

    /**
     * One release of several, in their order.
     *
     * @param array<array-key, self> $releases
     */
    public static function joining(array $releases): self
    {
        $notes = [];
        $news = [];

        foreach ($releases as $release) {
            array_push($notes, ...$release->notes);
            array_push($news, ...$release->news);
        }

        return new self($notes, $news);
    }

    public function isEmpty(): bool
    {
        return [] === $this->notes && [] === $this->news;
    }

    /**
     * The notes written in a locale, else in its language, each once; a note written in neither is left out.
     *
     * @return list<string>
     */
    public function notesIn(string $locale): array
    {
        $notes = [];

        foreach ($this->written($this->notes, $locale) as $note) {
            $notes[trim($note)] ??= $note;
        }

        return array_values($notes);
    }

    /**
     * The news written in a locale, else in its language, each piece once; a piece written in neither is left out.
     *
     * @return list<News>
     */
    public function newsIn(string $locale): array
    {
        $news = [];
        $seen = [];

        foreach ($this->written($this->news, $locale) as $piece) {
            $compared = [$piece->title, array_map(trim(...), $piece->lines), $piece->url];

            if (!\in_array($compared, $seen, true)) {
                $seen[] = $compared;
                $news[] = $piece;
            }
        }

        return $news;
    }

    /**
     * What each announcement says to the readers of a locale. A region reads its language; never another region, nor
     * another language.
     *
     * @template T of string|News
     *
     * @param list<array<string, T>> $announcements
     *
     * @return list<T>
     */
    private function written(array $announcements, string $locale): array
    {
        $written = [];

        foreach ($announcements as $locales) {
            $text = $locales[$locale] ?? $locales[Locale::language($locale)] ?? null;

            if (null !== $text) {
                $written[] = $text;
            }
        }

        return $written;
    }
}
