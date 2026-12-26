<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Domain\ValueObject;

use JsonException;
use Phil\MenuBuilderUi\Domain\Enum\Move;
use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;

/**
 * The entries of a menu from top to bottom, each with its depth: an entry is under the closest one above it that is
 * less deep. A flat menu and a tree are the same outline, and moving an entry takes everything under it along.
 *
 * Immutable: each change gives a new outline, or the same one when nothing moves.
 */
final readonly class MenuOutline
{
    public const int MAX_ENTRIES = 200;

    public const int MAX_LEVELS = 5;

    /** The version of the JSON. */
    private const int FORMAT = 1;

    /** Above the longest outline the limits allow, escaped. */
    private const int MAX_JSON = 16_000_000;

    /**
     * @param list<OutlineEntry> $entries
     */
    private function __construct(
        public array $entries,
    ) {
    }

    public static function of(OutlineEntry ...$entries): self
    {
        $entries = array_values($entries);

        if (\count($entries) > self::MAX_ENTRIES) {
            throw InvalidOutline::because(\sprintf('A menu has up to %d entries.', self::MAX_ENTRIES), 'error.too_many', ['%limit%' => (string) self::MAX_ENTRIES]);
        }

        $keys = [];
        $deepest = 0;

        foreach ($entries as $entry) {
            if (isset($keys[$entry->key])) {
                throw InvalidOutline::because(\sprintf('Two entries have the key "%s".', $entry->key));
            }

            if ($entry->depth > $deepest) {
                throw InvalidOutline::because(\sprintf('The entry "%s" is under no entry.', $entry->key));
            }

            $keys[$entry->key] = $entry;
            $deepest = $entry->depth + 1;
        }

        return new self($entries);
    }

    /**
     * The entries with each depth brought back to what the one above and the number of levels allow.
     *
     * @param list<OutlineEntry> $entries
     */
    public static function arranged(array $entries, int $maxLevels): self
    {
        $arranged = [];
        $deepest = 0;

        foreach ($entries as $entry) {
            $depth = min($entry->depth, $deepest, max(1, $maxLevels) - 1);
            $arranged[] = $depth === $entry->depth ? $entry : $entry->atDepth($depth);
            $deepest = $depth + 1;
        }

        return self::of(...$arranged);
    }

    public static function fromJson(string $json): self
    {
        if (\strlen($json) > self::MAX_JSON) {
            throw InvalidOutline::because('The outline is too long.', 'error.unreadable');
        }

        try {
            $data = json_decode($json, true, 5, \JSON_THROW_ON_ERROR);
        } catch (JsonException $jsonException) {
            throw InvalidOutline::because('The outline is not JSON.', 'error.unreadable', previous: $jsonException);
        }

        if (!\is_array($data) || self::FORMAT !== ($data['version'] ?? null) || !\is_array($data['entries'] ?? null)) {
            throw InvalidOutline::because('The outline is of another version.', 'error.unreadable');
        }

        return self::of(...array_map(self::entry(...), $data['entries']));
    }

    public function toJson(): string
    {
        $entries = array_map(static fn (OutlineEntry $entry): array => [
            'key' => $entry->key,
            'depth' => $entry->depth,
            'labels' => (object) $entry->labels,
            'destination' => $entry->destination,
        ], $this->entries);

        return json_encode(['version' => self::FORMAT, 'entries' => $entries], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /**
     * How many levels the entries use, 0 for none.
     */
    public function levels(): int
    {
        return [] === $this->entries ? 0 : max(array_map(static fn (OutlineEntry $entry): int => $entry->depth, $this->entries)) + 1;
    }

    public function find(string $key): ?OutlineEntry
    {
        return array_find($this->entries, static fn (OutlineEntry $entry): bool => $entry->key === $key);
    }

    /**
     * The identifiers of the destinations, each once.
     *
     * @return list<string>
     */
    public function destinations(): array
    {
        $ids = array_map(static fn (OutlineEntry $entry): ?string => $entry->destination, $this->entries);

        return array_values(array_unique(array_filter($ids, static fn (?string $id): bool => null !== $id)));
    }

    public function place(string $key): ?EntryPlace
    {
        $at = $this->indexOf($key);

        if (null === $at) {
            return null;
        }

        $depth = $this->entries[$at]->depth;
        $parent = $this->parentOf($at);
        $end = null === $parent ? \count($this->entries) : $this->endOf($parent);
        $position = 0;
        $count = 0;

        for ($index = $parent ?? 0; $index < $end; ++$index) {
            if ($this->entries[$index]->depth === $depth) {
                ++$count;
                $position += $index <= $at ? 1 : 0;
            }
        }

        return new EntryPlace($position, $count, $depth + 1, null === $parent ? null : $this->entries[$parent]);
    }

    /**
     * An entry at the end, at the top level.
     */
    public function with(OutlineEntry $entry): self
    {
        return self::of(...$this->entries, ...[$entry->atDepth(0)]);
    }

    /**
     * Without an entry: those under it go up one level.
     */
    public function without(string $key): self
    {
        $at = $this->indexOf($key);

        if (null === $at) {
            return $this;
        }

        $end = $this->endOf($at);

        return self::of(
            ...\array_slice($this->entries, 0, $at),
            ...$this->shifted($at + 1, $end, -1),
            ...\array_slice($this->entries, $end),
        );
    }

    /**
     * The outline itself when the entry cannot go there: first or last already, or too deep.
     */
    public function move(string $key, Move $move, int $maxLevels): self
    {
        $at = $this->indexOf($key);

        if (null === $at) {
            return $this;
        }

        return match ($move) {
            Move::Up => $this->up($at),
            Move::Down => $this->down($at),
            Move::In => $this->in($at, $maxLevels),
            Move::Out => $this->out($at),
        };
    }

    private function up(int $at): self
    {
        $previous = $this->previousSiblingOf($at);

        return null === $previous ? $this : $this->swapped($previous, $at, $this->endOf($at));
    }

    private function down(int $at): self
    {
        $next = $this->endOf($at);

        return $next < \count($this->entries) && $this->entries[$next]->depth === $this->entries[$at]->depth ? $this->swapped($at, $next, $this->endOf($next)) : $this;
    }

    private function in(int $at, int $maxLevels): self
    {
        $end = $this->endOf($at);
        // The deepest level of the entry and of what is under it, once they are one level down.
        $levels = new self(\array_slice($this->entries, $at, $end - $at))->levels() + 1;

        if (null === $this->previousSiblingOf($at) || $levels > min($maxLevels, self::MAX_LEVELS)) {
            return $this;
        }

        return self::of(...\array_slice($this->entries, 0, $at), ...$this->shifted($at, $end, 1), ...\array_slice($this->entries, $end));
    }

    private function out(int $at): self
    {
        $parent = $this->parentOf($at);

        if (null === $parent) {
            return $this;
        }

        $end = $this->endOf($at);
        $after = $this->endOf($parent);

        return self::of(
            ...\array_slice($this->entries, 0, $at),
            ...\array_slice($this->entries, $end, $after - $end),
            ...$this->shifted($at, $end, -1),
            ...\array_slice($this->entries, $after),
        );
    }

    /**
     * The entries from `$first` to `$second` and those from there to `$end`, the ones in place of the others.
     */
    private function swapped(int $first, int $second, int $end): self
    {
        return self::of(
            ...\array_slice($this->entries, 0, $first),
            ...\array_slice($this->entries, $second, $end - $second),
            ...\array_slice($this->entries, $first, $second - $first),
            ...\array_slice($this->entries, $end),
        );
    }

    /**
     * @return list<OutlineEntry>
     */
    private function shifted(int $from, int $end, int $by): array
    {
        return array_map(static fn (OutlineEntry $entry): OutlineEntry => $entry->atDepth($entry->depth + $by), \array_slice($this->entries, $from, $end - $from));
    }

    private function indexOf(string $key): ?int
    {
        return array_find_key($this->entries, static fn (OutlineEntry $entry): bool => $entry->key === $key);
    }

    /**
     * Where what is under an entry stops: the next one that is no deeper.
     */
    private function endOf(int $at): int
    {
        $end = $at + 1;

        while ($end < \count($this->entries) && $this->entries[$end]->depth > $this->entries[$at]->depth) {
            ++$end;
        }

        return $end;
    }

    private function parentOf(int $at): ?int
    {
        for ($index = $at; $index >= 0; --$index) {
            if ($this->entries[$index]->depth < $this->entries[$at]->depth) {
                return $index;
            }
        }

        return null;
    }

    private function previousSiblingOf(int $at): ?int
    {
        for ($index = $at - 1; $index >= 0 && $this->entries[$index]->depth >= $this->entries[$at]->depth; --$index) {
            if ($this->entries[$index]->depth === $this->entries[$at]->depth) {
                return $index;
            }
        }

        return null;
    }

    private static function entry(mixed $data): OutlineEntry
    {
        $key = \is_array($data) ? $data['key'] ?? null : null;
        $depth = \is_array($data) ? $data['depth'] ?? null : null;
        $labels = \is_array($data) ? $data['labels'] ?? null : null;
        $destination = \is_array($data) ? $data['destination'] ?? null : null;

        if (!\is_string($key) || !\is_int($depth) || !\is_array($labels) || (null !== $destination && !\is_string($destination))) {
            throw InvalidOutline::because('An entry of the outline is incomplete.', 'error.unreadable');
        }

        $texts = [];

        foreach ($labels as $locale => $label) {
            if (!\is_string($locale) || !\is_string($label)) {
                throw InvalidOutline::because('A label of the outline is no text, or is in no language.', 'error.unreadable');
            }

            $texts[$locale] = $label;
        }

        return OutlineEntry::of($key, $texts, $destination, $depth);
    }
}
