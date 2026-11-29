<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar;

use Countable;

/**
 * The announcements one visitor closed, as the keys `<id>.<fingerprint>` of the versions they read, one per
 * announcement. The application keeps them where it keeps the visitor's preferences — a functional cookie, the
 * browser's storage, the member's settings — as the short text `toString()` gives, and reads them back with
 * `fromString()`.
 *
 * The stored text comes from the browser: `fromString()` reads it within a size limit, keeps the keys it recognises
 * and drops the others, and never fails, so a damaged cookie only shows an announcement again.
 */
final readonly class Dismissals implements Countable
{
    /** The most keys kept; the oldest is dropped when one more is added. */
    public const int MAX_KEYS = 50;

    /** The longest stored text read: fifty keys of the longest identifier, with their separators. */
    public const int MAX_STORED_LENGTH = self::MAX_KEYS * 82;

    /** The separator of the keys in the stored text, safe in a cookie, a URL and the browser's storage. */
    public const string SEPARATOR = '~';

    /**
     * @param array<int|string, string> $fingerprints the fingerprint closed, by announcement identifier, oldest first;
     *                                                PHP turns an identifier of digits into an integer key
     */
    private function __construct(
        private array $fingerprints = [],
    ) {
    }

    public static function none(): self
    {
        return new self();
    }

    /**
     * Reads the stored text; a text longer than the limit gives no dismissal, and an unrecognised key is dropped.
     * When an identifier appears twice, the later key wins.
     */
    public static function fromString(string $stored): self
    {
        if (\strlen($stored) > self::MAX_STORED_LENGTH) {
            return new self();
        }

        $fingerprints = [];

        foreach (explode(self::SEPARATOR, $stored) as $key) {
            $dot = strrpos($key, '.');

            if (false === $dot) {
                continue;
            }

            $id = substr($key, 0, $dot);
            $fingerprint = substr($key, $dot + 1);

            if (1 === preg_match(Announcement::ID_PATTERN, $id) && 1 === preg_match('/^[0-9a-f]{16}$/D', $fingerprint)) {
                unset($fingerprints[$id]);
                $fingerprints[$id] = $fingerprint;
            }
        }

        return new self(\array_slice($fingerprints, -self::MAX_KEYS, preserve_keys: true));
    }

    /**
     * Whether the visitor closed this version of the announcement.
     */
    public function has(Announcement $announcement): bool
    {
        return ($this->fingerprints[$announcement->id] ?? null) === $announcement->fingerprint();
    }

    /**
     * The dismissals with this version of the announcement closed, replacing an earlier version of it; past the
     * limit, the oldest dismissal is dropped.
     */
    public function with(Announcement $announcement): self
    {
        $fingerprints = $this->fingerprints;
        unset($fingerprints[$announcement->id]);
        $fingerprints[$announcement->id] = $announcement->fingerprint();

        return new self(\array_slice($fingerprints, -self::MAX_KEYS, preserve_keys: true));
    }

    /**
     * The dismissals without any version of the announcement `$id`.
     */
    public function without(string $id): self
    {
        $fingerprints = $this->fingerprints;
        unset($fingerprints[$id]);

        return new self($fingerprints);
    }

    /**
     * The dismissals of the versions still published among `$announcements`: the keys of removed or changed
     * announcements are dropped, which keeps the stored text short.
     *
     * @param iterable<Announcement> $announcements
     */
    public function prunedTo(iterable $announcements): self
    {
        $kept = [];

        foreach ($announcements as $announcement) {
            if ($this->has($announcement)) {
                $kept[$announcement->id] = $announcement;
            }
        }

        return new self(array_intersect_key($this->fingerprints, $kept));
    }

    /**
     * @return list<string> the keys `<id>.<fingerprint>`, oldest first
     */
    public function keys(): array
    {
        $keys = [];

        foreach ($this->fingerprints as $id => $fingerprint) {
            $keys[] = $id.'.'.$fingerprint;
        }

        return $keys;
    }

    public function count(): int
    {
        return \count($this->fingerprints);
    }

    /**
     * The text to store: the keys joined by `~`, empty when nothing was closed.
     */
    public function toString(): string
    {
        return implode(self::SEPARATOR, $this->keys());
    }
}
