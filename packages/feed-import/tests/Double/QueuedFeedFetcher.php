<?php

declare(strict_types=1);

namespace Phil\FeedImport\Tests\Double;

use Override;
use Phil\FeedImport\Exception\SourceUnavailable;
use Phil\FeedImport\Source\FeedFetcher;
use Phil\FeedImport\Source\FeedSource;
use Phil\FeedImport\Source\Fetched;
use Phil\FeedImport\Source\FetchValidators;
use RuntimeException;

/**
 * A fetcher that answers each read with the next answer queued — a fetched text or a failure — and records the
 * validators each read was given.
 */
final class QueuedFeedFetcher implements FeedFetcher
{
    /** @var list<?FetchValidators> */
    public array $validators = [];

    /**
     * @param list<Fetched|SourceUnavailable> $answers
     */
    public function __construct(
        private array $answers,
    ) {
    }

    #[Override]
    public function fetch(FeedSource $source, ?FetchValidators $validators = null): Fetched
    {
        $this->validators[] = $validators;
        $answer = array_shift($this->answers) ?? throw new RuntimeException('No answer is queued.');

        if ($answer instanceof SourceUnavailable) {
            throw $answer;
        }

        return $answer;
    }
}
