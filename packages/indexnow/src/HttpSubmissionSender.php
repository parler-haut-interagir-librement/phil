<?php

declare(strict_types=1);

namespace Phil\Indexnow;

use Override;
use Phil\Indexnow\Contract\SubmissionSender;
use Phil\Indexnow\Exception\InvalidIndexNow;
use Phil\Url\Url;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Sends a submission as the protocol asks: a POST of its JSON body, in UTF-8, to one endpoint, which shares it with
 * every search engine that takes part. A redirect is not followed and the wait is bounded, so a slow endpoint does not
 * hold a worker.
 */
final readonly class HttpSubmissionSender implements SubmissionSender
{
    /** The shared endpoint, which passes the addresses on to every engine that takes part. */
    public const string DEFAULT_ENDPOINT = 'https://api.indexnow.org/indexnow';

    public const float DEFAULT_TIMEOUT = 10.0;

    private string $endpoint;

    /**
     * @throws InvalidIndexNow when the endpoint is not an `https` address or the timeout is not positive
     */
    public function __construct(
        private HttpClientInterface $client,
        string $endpoint = self::DEFAULT_ENDPOINT,
        private float $timeout = self::DEFAULT_TIMEOUT,
    ) {
        $url = Url::fromString($endpoint);

        if ('https' !== $url->scheme) {
            throw InvalidIndexNow::because(\sprintf('An IndexNow endpoint is an https address; "%s" is not.', $endpoint));
        }

        if ($timeout <= 0.0) {
            throw InvalidIndexNow::because('The wait for an IndexNow endpoint is positive.');
        }

        $this->endpoint = $url->toString();
    }

    #[Override]
    public function send(Submission $submission): SubmissionResult
    {
        $count = \count($submission->urls);

        try {
            $status = $this->client->request('POST', $this->endpoint, [
                'headers' => ['Content-Type' => 'application/json; charset=utf-8'],
                'body' => json_encode($submission->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE),
                'max_redirects' => 0,
                'timeout' => $this->timeout,
            ])->getStatusCode();
        } catch (TransportExceptionInterface) {
            return new SubmissionResult($submission->site->host, $count, Outcome::Unreachable);
        }

        return new SubmissionResult($submission->site->host, $count, Outcome::fromStatus($status), $status);
    }
}
