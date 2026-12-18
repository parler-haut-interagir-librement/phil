<?php

declare(strict_types=1);

namespace Phil\UrlBundle\Application\Link;

use InvalidArgumentException;

/**
 * The kinds of link an application offers, by name, in the order they are declared: the bundle's own — `url`,
 * `email`, `phone`, `sms` — then the application's.
 */
final readonly class LinkKinds
{
    /** The relations an editor may add to a link, as HTML and the search engines define them. */
    public const array RELATIONS = ['nofollow', 'sponsored', 'ugc', 'external', 'me', 'noopener', 'noreferrer'];

    /** @var array<string, LinkKind> */
    private array $kinds;

    /**
     * @param iterable<LinkKind> $kinds
     */
    public function __construct(iterable $kinds)
    {
        $byName = [];

        foreach ($kinds as $kind) {
            if (1 !== preg_match('/^[a-z0-9_-]{1,40}$/D', $kind->name()) || isset($byName[$kind->name()])) {
                throw new InvalidArgumentException(\sprintf('"%s" is no name for a kind of link: one per kind, of lowercase letters, digits, "-" and "_".', $kind->name()));
            }

            $byName[$kind->name()] = $kind;
        }

        $this->kinds = $byName;
    }

    /**
     * The kinds by name, those named only when names are given, in the order of declaration.
     *
     * @param list<string>|null $names
     *
     * @return array<string, LinkKind>
     */
    public function offered(?array $names = null): array
    {
        return null === $names ? $this->kinds : array_intersect_key($this->kinds, array_flip($names));
    }

    /**
     * The link a kind makes of a value, or `null` when there is no such kind or the value is none of it.
     *
     * @param list<string> $rel
     */
    public function link(string $kind, string $value, ?string $text = null, bool $newWindow = false, ?string $title = null, ?string $ariaLabel = null, bool $download = false, ?string $anchor = null, array $rel = []): ?Link
    {
        $value = trim($value);
        $href = isset($this->kinds[$kind]) && '' !== $value ? $this->kinds[$kind]->href($value) : null;
        $anchor = $this->blankToNull($anchor);

        if (null === $href || (null !== $anchor && 1 !== preg_match('/^[\w-]{1,100}$/u', ltrim($anchor, '#'))) || [] !== array_diff($rel, self::RELATIONS)) {
            return null;
        }

        $anchor = null === $anchor ? null : ltrim($anchor, '#');

        return new Link(
            $kind,
            $value,
            null === $anchor ? $href : explode('#', $href)[0].'#'.rawurlencode($anchor),
            $this->blankToNull($text) ?? $this->kinds[$kind]->text($value),
            $newWindow,
            $this->blankToNull($title),
            $this->blankToNull($ariaLabel),
            $download,
            $anchor,
            array_values(array_unique($rel)),
        );
    }

    private function blankToNull(?string $text): ?string
    {
        $text = null === $text ? '' : trim($text);

        return '' === $text ? null : $text;
    }
}
