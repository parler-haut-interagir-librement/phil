<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application;

use Generator;
use Phil\Url\Url;
use Phil\WebmentionBundle\Domain\Contract\MentionStore;
use Phil\WebmentionBundle\Domain\Mention;

/**
 * The mentions of a person, known here by their address alone: those whose author or whose source is at one of their
 * addresses, or under it. `https://host.example/~ada` covers `/~ada/notes/1`, never `/~adam`, whatever the scheme; an
 * address with a query, as `/?author=3`, covers itself only.
 */
final readonly class AuthorMentions
{
    private const int PAGE = 500;

    public function __construct(
        private MentionStore $store,
        private Mentions $mentions,
    ) {
    }

    /**
     * @param list<Url> $addresses
     *
     * @return list<Mention> by identifier
     */
    public function of(array $addresses): array
    {
        return iterator_to_array($this->each($addresses), false);
    }

    /**
     * Erases them, whatever their status, and the comments their replies became.
     *
     * @param list<Url> $addresses
     */
    public function forget(array $addresses): void
    {
        foreach ($this->each($addresses) as $mention) {
            $this->mentions->forget($mention->id);
        }
    }

    /**
     * @param list<Url> $addresses
     *
     * @return Generator<int, Mention>
     */
    private function each(array $addresses): Generator
    {
        if ([] === $addresses) {
            return;
        }

        $last = null;

        while ([] !== $page = $this->store->after($last, self::PAGE)) {
            foreach ($page as $mention) {
                $last = $mention->id;

                if (array_any($addresses, fn (Url $address): bool => $this->isOf($mention, $address))) {
                    yield $mention;
                }
            }
        }
    }

    private function isOf(Mention $mention, Url $address): bool
    {
        return $this->covers($address, $mention->source)
            || ($mention->author?->url instanceof Url && $this->covers($address, $mention->author->url));
    }

    private function covers(Url $address, Url $page): bool
    {
        if ($address->host !== $page->host || $address->port !== $page->port) {
            return false;
        }

        $under = $this->segments($address);
        $segments = $this->segments($page);

        return null === $address->query
            ? $under === \array_slice($segments, 0, \count($under))
            : $under === $segments && $address->query === $page->query;
    }

    /**
     * @return list<string>
     */
    private function segments(Url $url): array
    {
        return array_map(rawurldecode(...), $url->segments());
    }
}
