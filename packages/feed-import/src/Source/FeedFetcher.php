<?php

declare(strict_types=1);

namespace Phil\FeedImport\Source;

use Phil\FeedImport\Exception\SourceUnavailable;

/**
 * Where the text of a feed comes from: a fetcher gives it, or says that nothing changed since the validators of its
 * last answer. `HttpFeedFetcher` reads a feed by its address; a test, a cache or another protocol is another
 * implementation.
 */
interface FeedFetcher
{
    /**
     * @param ?FetchValidators $validators what the source answered last, for a conditional read
     *
     * @throws SourceUnavailable when the source gives no feed this time
     */
    public function fetch(FeedSource $source, ?FetchValidators $validators = null): Fetched;
}
