<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Application;

use DateTimeImmutable;
use DateTimeInterface;
use Phil\HttpCacheTagsBundle\Domain\Exception\InvalidVaryHeader;
use Phil\HttpCacheTagsBundle\Domain\ValueObject\CacheTag;

/**
 * What the fragments of the response being rendered say about its caching — its tags, the shortest lifetime, the
 * moments its content changes, the request headers it varies by —, gathered by the controller, its attribute, the
 * templates and the sub-requests, written into the main response when it leaves; reset between requests.
 */
final class ResponseTags
{
    /** @var array<string, CacheTag> */
    private array $tags = [];

    private ?int $maxAge = null;

    private bool $private = false;

    /** @var list<DateTimeImmutable> */
    private array $changes = [];

    /** @var array<string, string> */
    private array $vary = [];

    public function add(string ...$tags): void
    {
        foreach (CacheTag::list($tags) as $tag) {
            $this->tags[$tag->value] = $tag;
        }
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        return array_keys($this->tags);
    }

    /**
     * A fragment is fresh for this long at most: the response is shared for the shortest lifetime of its fragments.
     */
    public function maxAge(int $seconds): void
    {
        $seconds = max(0, $seconds);
        $this->maxAge = min($this->maxAge ?? $seconds, $seconds);
    }

    public function shortestMaxAge(): ?int
    {
        return $this->maxAge;
    }

    /**
     * A fragment is the visitor's own: no shared cache may keep the response that shows it.
     */
    public function makePrivate(): void
    {
        $this->private = true;
    }

    public function isPrivate(): bool
    {
        return $this->private;
    }

    /**
     * A fragment's content changes at this moment — a scheduled publication or withdrawal —: the response expires then.
     * A moment already past when the response leaves has happened, and shortens nothing.
     */
    public function changesAt(?DateTimeInterface $moment): void
    {
        if ($moment instanceof DateTimeInterface) {
            $this->changes[] = DateTimeImmutable::createFromInterface($moment);
        }
    }

    /**
     * @return list<DateTimeImmutable>
     */
    public function changes(): array
    {
        return $this->changes;
    }

    /**
     * A fragment depends on these request headers — `Accept-Language`, `Cookie`, `Sec-GPC` —: the response varies by them.
     */
    public function varyBy(string ...$headers): void
    {
        foreach ($headers as $header) {
            // A header name, the token of RFC 9110 as header names use it, or `*`, which matches no later request.
            if (1 !== preg_match('/^(?:\*|[A-Za-z0-9-]{1,64})$/D', $header)) {
                throw InvalidVaryHeader::named($header);
            }

            $this->vary[strtolower($header)] ??= $header;
        }
    }

    /**
     * @return list<string> each header once, in the spelling it first came in
     */
    public function vary(): array
    {
        return array_values($this->vary);
    }

    public function reset(): void
    {
        $this->tags = [];
        $this->maxAge = null;
        $this->private = false;
        $this->changes = [];
        $this->vary = [];
    }
}
