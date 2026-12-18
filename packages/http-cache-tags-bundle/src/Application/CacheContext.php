<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Application;

/**
 * Something other than the URL that changes a page for every visitor who shares it — the currency, the tax display,
 * a customer group whose prices are public —, so that anonymous visitors in the same context share one cached page.
 * The application writes one per context; the bundle finds them by autoconfiguration and folds their values into the
 * context fingerprint.
 */
interface CacheContext
{
    /**
     * @return non-empty-string a name of its own among the contexts
     */
    public function name(): string;

    /**
     * Every value the context may take, the default first: a visitor in every default context gets no fingerprint.
     * Their number bounds the variants of a page.
     *
     * @return non-empty-list<string>
     */
    public function values(): array;

    /**
     * The value for the request being handled.
     */
    public function current(): string;
}
