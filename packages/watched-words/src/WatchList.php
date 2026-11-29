<?php

declare(strict_types=1);

namespace Phil\WatchedWords;

use Countable;
use Phil\WatchedWords\Exception\InvalidInput;

/**
 * The watched words of a site, the words it allows even when an entry matches inside them, and the tricks to see
 * through. A value: every method gives a new list.
 *
 * Allowed words are words patterns too: a hit that lies inside an allowed word or phrase is dropped, so `scunthorpe`
 * allowed keeps a `*cunt*` entry from touching the town's name.
 */
final readonly class WatchList implements Countable
{
    public const int MAX_ENTRIES = 10_000;

    public const int MAX_ALLOWED = 10_000;

    /** @var list<WatchedWord> */
    public array $entries;

    /** @var list<string> */
    public array $allowed;

    /**
     * @param iterable<WatchedWord> $entries
     * @param iterable<string>      $allowed
     *
     * @throws InvalidInput when two entries share an identifier, an allowed pattern is invalid, or a list is too long
     */
    public function __construct(
        iterable $entries = [],
        iterable $allowed = [],
        public Evasion $evasion = new Evasion(),
    ) {
        $list = [];
        $ids = [];

        foreach ($entries as $entry) {
            if (isset($ids[$entry->id])) {
                throw InvalidInput::because('Two entries share the identifier "'.$entry->id.'".', $entry->id);
            }

            $ids[$entry->id] = $entry;
            $list[] = $entry;

            if (\count($list) > self::MAX_ENTRIES) {
                throw InvalidInput::because(\sprintf('A watch list holds at most %d entries.', self::MAX_ENTRIES));
            }
        }

        $words = [];

        foreach ($allowed as $pattern) {
            try {
                $words[] = new WatchedWord('allowed', $pattern, Action::Flag)->pattern;
            } catch (InvalidInput $invalid) {
                throw InvalidInput::because('Allowed words: '.$invalid->getMessage());
            }

            if (\count($words) > self::MAX_ALLOWED) {
                throw InvalidInput::because(\sprintf('A watch list allows at most %d words.', self::MAX_ALLOWED));
            }
        }

        $this->entries = $list;
        $this->allowed = array_values(array_unique($words));
    }

    /**
     * The same list with an entry added, or replacing the entry of the same identifier in place.
     */
    public function with(WatchedWord $entry): self
    {
        $entries = $this->entries;
        $replaced = false;

        foreach ($entries as $index => $existing) {
            if ($existing->id === $entry->id) {
                $entries[$index] = $entry;
                $replaced = true;
            }
        }

        if (!$replaced) {
            $entries[] = $entry;
        }

        return new self($entries, $this->allowed, $this->evasion);
    }

    /**
     * The same list without the entry of that identifier.
     */
    public function without(string $id): self
    {
        return new self(
            array_filter($this->entries, static fn (WatchedWord $entry): bool => $entry->id !== $id),
            $this->allowed,
            $this->evasion,
        );
    }

    /**
     * The same list with more allowed words or phrases.
     */
    public function allowing(string ...$patterns): self
    {
        return new self($this->entries, [...$this->allowed, ...$patterns], $this->evasion);
    }

    /**
     * The same list seeing through other tricks.
     */
    public function withEvasion(Evasion $evasion): self
    {
        return new self($this->entries, $this->allowed, $evasion);
    }

    /**
     * The entry of that identifier, or null.
     */
    public function get(string $id): ?WatchedWord
    {
        foreach ($this->entries as $entry) {
            if ($entry->id === $id) {
                return $entry;
            }
        }

        return null;
    }

    public function count(): int
    {
        return \count($this->entries);
    }
}
