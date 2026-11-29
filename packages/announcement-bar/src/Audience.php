<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar;

use Phil\AnnouncementBar\Exception\InvalidAnnouncement;

/**
 * Who sees an announcement: signed-in visitors or guests, the holders of some roles, the pages under some paths and
 * not under others, the visitors reading in some languages. Every condition must hold; an empty list sets no
 * condition.
 *
 * It decides what a page shows, not what a visitor may read: the roles and paths are those the application gives in
 * the `Visitor`, compared as they are given.
 */
final readonly class Audience
{
    /** The most entries in each list. */
    public const int MAX_ENTRIES = 50;

    /** The longest path, in bytes. */
    public const int MAX_PATH_LENGTH = 512;

    /** The longest role, in bytes. */
    public const int MAX_ROLE_LENGTH = 100;

    /** @var list<string> */
    public array $roles;

    /** @var list<string> */
    public array $paths;

    /** @var list<string> */
    public array $excludedPaths;

    /** @var list<string> language tags, lowercase, with hyphens */
    public array $locales;

    /**
     * @param list<string> $roles         any one of them is enough; a visitor who holds one must be signed in
     * @param list<string> $paths         the page is at one of these paths or under it, `/events` taking `/events` and
     *                                    `/events/2027` but not `/eventsx`
     * @param list<string> $excludedPaths the page is at none of these paths, nor under them
     * @param list<string> $locales       language tags such as `fr` or `fr-CA`; `fr` takes every French variant
     *
     * @throws InvalidAnnouncement when a list is too long or holds an entry outside its bounds
     */
    public function __construct(
        public Visitors $visitors = Visitors::Everyone,
        array $roles = [],
        array $paths = [],
        array $excludedPaths = [],
        array $locales = [],
    ) {
        $this->roles = $this->checked($roles, 'role', static fn (string $role): string => Text::token($role, self::MAX_ROLE_LENGTH, 'role'));
        $this->paths = $this->checked($paths, 'path', self::path(...));
        $this->excludedPaths = $this->checked($excludedPaths, 'excluded path', self::path(...));
        $this->locales = $this->checked($locales, 'locale', self::locale(...));
    }

    public function matches(Visitor $visitor): bool
    {
        if (!$this->visitors->accepts($visitor->signedIn)) {
            return false;
        }

        if ([] !== $this->roles && (!$visitor->signedIn || [] === array_intersect($this->roles, $visitor->roles))) {
            return false;
        }

        if ([] !== $this->paths && !$this->under($visitor->path, $this->paths)) {
            return false;
        }

        if ($this->under($visitor->path, $this->excludedPaths)) {
            return false;
        }

        return [] === $this->locales || (null !== $visitor->locale && $this->speaks($visitor->locale, $this->locales));
    }

    /**
     * A path as an audience and a visitor hold it: from `/`, without its query or fragment.
     *
     * @internal
     *
     * @throws InvalidAnnouncement when it does not start with `/`, is longer than the limit or holds a space or a
     *                             character outside visible ASCII
     */
    public static function path(string $path): string
    {
        $path = Text::token($path, self::MAX_PATH_LENGTH, 'path');
        $path = substr($path, 0, strcspn($path, '?#'));

        if (!str_starts_with($path, '/')) {
            throw InvalidAnnouncement::because(\sprintf('The path "%s" starts with "/".', $path));
        }

        return $path;
    }

    /**
     * A language tag in lowercase with hyphens: `fr_CA` and `FR-ca` are `fr-ca`.
     *
     * @internal
     *
     * @throws InvalidAnnouncement when it is not a language of two or three letters followed by subtags
     */
    public static function locale(string $locale): string
    {
        $tag = strtolower(str_replace('_', '-', $locale));

        if (1 !== preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{1,8}){0,4}$/D', $tag)) {
            throw InvalidAnnouncement::because(\sprintf('The locale "%s" is a language tag such as "fr" or "fr-CA".', $locale));
        }

        return $tag;
    }

    /**
     * @param list<string> $prefixes
     */
    private function under(string $path, array $prefixes): bool
    {
        return array_any($prefixes, static fn (string $prefix): bool => $path === $prefix || str_starts_with($path, rtrim($prefix, '/').'/'));
    }

    /**
     * @param list<string> $locales
     */
    private function speaks(string $locale, array $locales): bool
    {
        return array_any($locales, static fn (string $wanted): bool => $locale === $wanted || str_starts_with($locale, $wanted.'-'));
    }

    /**
     * @param list<string>             $entries
     * @param callable(string): string $check
     *
     * @return list<string> without duplicates, in the order given
     */
    private function checked(array $entries, string $what, callable $check): array
    {
        if (\count($entries) > self::MAX_ENTRIES) {
            throw InvalidAnnouncement::because(\sprintf('An audience has at most %d entries of each kind; %d %ss were given.', self::MAX_ENTRIES, \count($entries), $what));
        }

        return array_values(array_unique(array_map($check, $entries)));
    }
}
