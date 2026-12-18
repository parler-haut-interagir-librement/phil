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
 * Fastly —, the shortest lifetime into its `Cache-Control`, the headers they vary by into its `Vary`. A sub-request's
 * response — a fragment rendered inline — gives its own lifetime and `Vary` to the main one.
 *
 * A placeholder takes the value of a request attribute, which comes from the URL: a tag whose attribute is missing, or
 * whose value makes it no tag — an accent, a space —, is left out, so that a visitor's URL never turns into an error.
 */
final readonly class ResponseTagsListener
{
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

        $this->shorten($response);
        $this->vary($response);

        if ($this->tags->isPrivate()) {
            $response->setPrivate();
            $response->headers->removeCacheControlDirective('s-maxage');
        }

        $this->tags->reset();
    }

    private function gatherFragment(Response $fragment): void
    {
        $lifetime = $fragment->getMaxAge();

        // A fragment without a lifetime says nothing; Symfony marks it private by default all the same. With one, a
        // private fragment — Symfony's default for a max-age alone — is the visitor's own.
        if (null !== $lifetime && $fragment->headers->hasCacheControlDirective('private')) {
            $this->tags->makePrivate();
        } elseif (null !== $lifetime) {
            $this->tags->maxAge($lifetime);
        }

        $this->tags->varyBy(...$this->varyOf($fragment));
    }

    /**
     * Lowers each lifetime the response declares to the shortest of its fragments' and to the next change of its
     * content; a response that declares none is not cached, and keeps it so. Only the lifetime changes: a `private`
     * response stays private.
     */
    private function shorten(Response $response): void
    {
        $lifetime = $this->lifetime($response);

        if (null === $lifetime) {
            return;
        }

        $declared = array_filter(['s-maxage' => $response->headers->getCacheControlDirective('s-maxage'), 'max-age' => $response->headers->getCacheControlDirective('max-age')], \is_string(...));

        // A response fresh by its `Expires` only gets a max-age, which takes precedence over it (RFC 9111, 5.3).
        if ([] === $declared && $response->getMaxAge() > $lifetime) {
            $response->setMaxAge($lifetime);
        }

        foreach ($declared as $directive => $seconds) {
            // A value that is no number reads as 0: invalid freshness is stale (RFC 9111, 4.2.1).
            $response->headers->addCacheControlDirective($directive, (string) min((int) $seconds, $lifetime));
        }
    }

    private function lifetime(Response $response): ?int
    {
        $lifetime = $this->tags->shortestMaxAge();
        $date = $response->getDate();

        foreach ($this->tags->changes() as $change) {
            // Without a date, a change to come cannot be told from one past: the response is not kept at all.
            $until = $date instanceof DateTimeImmutable ? $change->getTimestamp() - $date->getTimestamp() : 0;

            if (!$date instanceof DateTimeImmutable || $until > 0) {
                $lifetime = min($lifetime ?? $until, $until);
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
