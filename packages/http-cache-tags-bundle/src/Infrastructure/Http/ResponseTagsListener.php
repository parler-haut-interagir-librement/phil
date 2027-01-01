<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Infrastructure\Http;

use DateTimeImmutable;
use Phil\HttpCacheTagsBundle\Application\ResponseTags;
use Phil\HttpCacheTagsBundle\Domain\ValueObject\CacheTag as TagValue;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Adds the tags of a controller's `#[CacheTag]`, and writes what the fragments gathered into the main response: the
 * tags into the header the cache in front reads — `xkey` for Varnish, `Cache-Tag` for Cloudflare, `Surrogate-Key` for
 * Fastly —, the shortest lifetimes into its `Cache-Control`, the headers they vary by into its `Vary`. A sub-request's
 * response — a fragment rendered inline — gives its own lifetimes, less its `Age`, and its `Vary` to the main one, and
 * keeps it `private` or `no-store` when it is.
 *
 * A placeholder takes the value of a request attribute, which comes from the URL: a tag whose attribute is missing, or
 * whose value makes it no tag — an accent, a space —, is left out, so that a visitor's URL never turns into an error.
 */
final readonly class ResponseTagsListener
{
    /** What Symfony writes for a response that says nothing of its caching, with a validator or without. */
    private const array UNSAID = ['no-cache, private', 'private, must-revalidate'];

    public function __construct(
        private ResponseTags $tags,
        private string $header = 'xkey',
        private string $separator = ' ',
    ) {
    }

    public function onController(ControllerEvent $event): void
    {
        $attributes = $event->getRequest()->attributes;

        foreach ($event->getAttributes(CacheTag::class) as $attribute) {
            foreach ($attribute->tags as $tag) {
                if (1 !== preg_match('/\{\w+\}/', $tag)) {
                    // No placeholder: a tag the developer wrote, checked as such.
                    $this->tags->add($tag);

                    continue;
                }

                $missing = false;
                $resolved = preg_replace_callback('/\{(\w+)\}/', static function (array $match) use ($attributes, &$missing): string {
                    $value = $attributes->get($match[1]);
                    $missing = $missing || !\is_scalar($value);

                    return \is_scalar($value) ? (string) $value : '';
                }, $tag);

                if (!$missing && null !== $resolved && TagValue::tryOf($resolved) instanceof TagValue) {
                    $this->tags->add($resolved);
                }
            }
        }
    }

    public function onResponse(ResponseEvent $event): void
    {
        $response = $event->getResponse();

        if (!$event->isMainRequest()) {
            $this->gatherFragment($response);

            return;
        }

        $tags = $this->tags->all();

        if ([] !== $tags) {
            $response->headers->set($this->header, implode($this->separator, $tags));
        }

        $this->limit($response);
        $this->vary($response);
        $this->tags->reset();
    }

    private function gatherFragment(Response $fragment): void
    {
        $this->tags->varyBy(...$this->varyOf($fragment));
        $headers = $fragment->headers;

        if ($headers->hasCacheControlDirective('no-store')) {
            $this->tags->neverStore();
        }

        // The first a cache reads, for each kind of cache (RFC 9111, 4.2.1); a browser ignores s-maxage, but nothing
        // else then says how long the fragment lasts.
        $browser = $this->seconds($fragment, 'max-age') ?? $this->untilExpiry($fragment) ?? $this->seconds($fragment, 's-maxage');
        $shared = $this->seconds($fragment, 's-maxage') ?? $browser;

        if (null === $browser && \in_array($headers->get('Cache-Control'), self::UNSAID, true)) {
            return;
        }

        if ($headers->hasCacheControlDirective('private')) {
            $this->tags->makePrivate();
        }

        if ($headers->hasCacheControlDirective('no-cache')) {
            $this->tags->lifetimes(0, 0);
        }

        // The time a cache already kept the fragment, by its header alone: Response::getAge() makes one up without it.
        $age = $this->number($headers->get('Age'));
        $this->tags->lifetimes(null === $browser ? null : $browser - $age, null === $shared ? null : $shared - $age);
    }

    /**
     * The seconds a directive gives, 0 when it is no number: invalid freshness is stale (RFC 9111, 4.2.1).
     */
    private function seconds(Response $response, string $directive): ?int
    {
        return $response->headers->hasCacheControlDirective($directive) ? $this->number($response->headers->getCacheControlDirective($directive)) : null;
    }

    private function number(bool|string|null $value): int
    {
        return \is_string($value) && ctype_digit($value) ? (int) $value : 0;
    }

    private function untilExpiry(Response $response): ?int
    {
        $expires = $response->getExpires();

        return $expires instanceof DateTimeImmutable ? $expires->getTimestamp() - ($response->getDate() ?? $expires)->getTimestamp() : null;
    }

    /**
     * Keeps the response no longer, and in no more caches, than its fragments and the next change of its content allow.
     * A response that declares no lifetime is not cached, and stays so.
     */
    private function limit(Response $response): void
    {
        $headers = $response->headers;

        if ($this->tags->isNeverStored()) {
            $headers->remove('Expires');
            $headers->set('Cache-Control', 'no-store, private');
        }

        if ($this->tags->isPrivate()) {
            $response->setPrivate();
            $headers->removeCacheControlDirective('s-maxage');
        }

        $change = $this->untilNextChange($response);
        $browser = $this->shortest($this->tags->shortestBrowserMaxAge(), $change);
        $shared = $this->shortest($this->tags->shortestSharedMaxAge(), $change);

        // A shared cache reads the max-age of a public response that gives no s-maxage.
        if (!$headers->hasCacheControlDirective('private') && !$headers->hasCacheControlDirective('s-maxage')) {
            $browser = $this->shortest($browser, $shared);
        }

        $declared = array_filter(['s-maxage' => $headers->getCacheControlDirective('s-maxage'), 'max-age' => $headers->getCacheControlDirective('max-age')], \is_string(...));

        // A response fresh by its `Expires` only gets a max-age, which takes precedence over it (RFC 9111, 5.3).
        if ([] === $declared && null !== $browser && $response->getMaxAge() > $browser) {
            $response->setMaxAge($browser);
        }

        foreach ($declared as $directive => $seconds) {
            $longest = 's-maxage' === $directive ? $shared : $browser;

            if (null !== $longest) {
                $headers->addCacheControlDirective($directive, (string) min($this->number($seconds), $longest));
            }
        }
    }

    private function shortest(?int ...$lifetimes): ?int
    {
        $known = array_filter($lifetimes, \is_int(...));

        return [] === $known ? null : min($known);
    }

    private function untilNextChange(Response $response): ?int
    {
        $lifetime = null;
        $date = $response->getDate();

        foreach ($this->tags->changes() as $change) {
            // Without a date, a change to come cannot be told from one past: the response is not kept at all.
            $until = $date instanceof DateTimeImmutable ? $change->getTimestamp() - $date->getTimestamp() : 0;

            if (!$date instanceof DateTimeImmutable || $until > 0) {
                $lifetime = $this->shortest($lifetime, $until);
            }
        }

        return $lifetime;
    }

    private function vary(Response $response): void
    {
        $vary = $this->varyOf($response);
        $known = array_map(strtolower(...), $vary);

        foreach ($this->tags->vary() as $header) {
            if (!\in_array(strtolower($header), $known, true)) {
                $vary[] = $header;
            }
        }

        if (\count($vary) !== \count($known)) {
            $response->setVary($vary);
        }
    }

    /**
     * The header names of the response's `Vary`.
     *
     * @return list<non-empty-string>
     */
    private function varyOf(Response $response): array
    {
        $headers = [];

        foreach ($response->headers->all('Vary') as $line) {
            // A comma-separated list (RFC 9110, 12.5.5), whose empty items a stray comma leaves are not names.
            foreach (array_map(trim(...), explode(',', $line ?? '')) as $name) {
                if ('' !== $name) {
                    $headers[] = $name;
                }
            }
        }

        return $headers;
    }
}
