# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the keys, their file and the addresses they
vouch for, the hosts of the sites, the body of a submission and its limits, the reading of each status code, the
request `HttpSubmissionSender` sends to Symfony's `MockHttpClient` and an endpoint out of reach, and the service —
what is queued and what is not, each address once, a request per host and per 10 000 addresses, what is queued again
and what is dropped, the ceiling of the queue, the log and the key file. In the monorepo, Infection holds the package
at 100 % of covered mutants.

The fuzz target `indexnow-submission`, under `tests/Fuzz`, reads a key, a host and addresses from any JSON: each part is
read or refused with the package's exception or that of `phil/url`, and a submission read holds 1 to 10 000 addresses,
each once, all on its host. The benchmark `IndexNowBench` queues a burst of a thousand edits to fifty pages, and
flushes twenty thousand addresses on two hosts with a sender that sends nothing.

## Testing code that submits

Build `IndexNow` on a sender of the test's own, which keeps the submissions and answers what the test needs:

```php
$sender = new class implements SubmissionSender {
    public array $sent = [];

    public function send(Submission $submission): SubmissionResult
    {
        $this->sent[] = $submission;

        return new SubmissionResult($submission->site->host, \count($submission->urls), Outcome::Accepted, 200);
    }
};
$indexNow = new IndexNow([new Site('example.org', new Key('testkey01'))], $sender);

$indexNow->queue(new PagePublished(Url::fromString('https://example.org/a'), 'en', true, 'page:1'));
$indexNow->flush();

self::assertSame(['https://example.org/a'], $sender->sent[0]->urls);
```

To test the requests themselves, give `HttpSubmissionSender` Symfony's `MockHttpClient` and read the `MockResponse`.
